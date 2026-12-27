<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Process\Process;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

class GitHubActionTest extends TestCase
{
    public function test_modulate_lint_action_defines_expected_inputs_and_safe_env(): void
    {
        $path = dirname(__DIR__, 2).'/.github/actions/modulate-lint/action.yml';

        $this->assertFileExists($path);

        $content = file_get_contents($path);
        $this->assertIsString($content);

        $parsed = Yaml::parse($content);
        $this->assertSame('Modulate Lint', $parsed['name']);
        $this->assertSame('composite', $parsed['runs']['using']);
        $this->assertSame('./', $parsed['inputs']['working-directory']['default']);
        $this->assertSame('', $parsed['inputs']['config-path']['default']);
        $this->assertSame('true', $parsed['inputs']['fail-on-violations']['default']);

        $step = $parsed['runs']['steps'][0];
        $this->assertSame('${{ inputs.working-directory }}', $step['env']['MODULATE_WORKDIR']);
        $this->assertSame('${{ inputs.config-path }}', $step['env']['MODULATE_CONFIG_PATH']);
        $this->assertSame('${{ inputs.fail-on-violations }}', $step['env']['MODULATE_FAIL_ON_VIOLATIONS']);
        $this->assertStringNotContainsString('${{', $step['run']);
    }

    public function test_modulate_lint_action_executes_under_bash_errexit_semantics(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('Composite GitHub Action bash execution test runs on POSIX runners.');
        }

        $path = dirname(__DIR__, 2).'/.github/actions/modulate-lint/action.yml';
        $parsed = Yaml::parse((string) file_get_contents($path));
        $script = (string) $parsed['runs']['steps'][0]['run'];

        $files = new Filesystem;
        $tmpDir = sys_get_temp_dir().'/modulate-action-test-'.uniqid();
        $binDir = $tmpDir.'/bin';
        $files->ensureDirectoryExists($binDir);

        try {
            $files->put($tmpDir.'/artisan', "#!/usr/bin/env php\n");
            $files->put(
                $binDir.'/php',
                <<<'SH'
#!/usr/bin/env bash
if [ "${2:-}" = "list" ] && [ "${3:-}" = "--raw" ]; then
  if [ "${MOCK_MISSING_CMD:-0}" = "1" ]; then
    echo "cache:clear    Flush the application cache"
  else
    echo "modulate:lint    Alias of modulate:check for CI pipelines."
  fi
  exit 0
fi
if [ -n "${MODULATE_CONFIG+x}" ]; then
  echo "EXPORTED_CONFIG=$MODULATE_CONFIG"
else
  echo "EXPORTED_CONFIG=<unset>"
fi
exit "${MOCK_LINT_EXIT:-0}"
SH
            );
            chmod($binDir.'/php', 0755);

            $baseEnv = [
                'PATH' => $binDir.':'.(getenv('PATH') ?: '/usr/bin:/bin'),
                'MODULATE_WORKDIR' => $tmpDir,
                'MODULATE_CONFIG_PATH' => '',
                'MODULATE_FAIL_ON_VIOLATIONS' => 'true',
            ];

            // 1. Violations + fail-on-violations=false must exit 0 (set -e must not kill early).
            $softFail = new Process(['bash', '-eo', 'pipefail', '-c', $script], $tmpDir, array_merge($baseEnv, [
                'MODULATE_FAIL_ON_VIOLATIONS' => 'false',
                'MOCK_LINT_EXIT' => '1',
            ]));
            $softFail->run();
            $this->assertSame(0, $softFail->getExitCode(), $softFail->getOutput().$softFail->getErrorOutput());
            $this->assertStringContainsString('::warning::modulate:lint detected violations', $softFail->getOutput());
            $this->assertStringContainsString('EXPORTED_CONFIG=<unset>', $softFail->getOutput());

            // 2. Violations + fail-on-violations=true must exit 1 with error annotation.
            $hardFail = new Process(['bash', '-eo', 'pipefail', '-c', $script], $tmpDir, array_merge($baseEnv, [
                'MODULATE_FAIL_ON_VIOLATIONS' => 'true',
                'MODULATE_CONFIG_PATH' => 'config/custom.php',
                'MOCK_LINT_EXIT' => '1',
            ]));
            $hardFail->run();
            $this->assertSame(1, $hardFail->getExitCode());
            $this->assertStringContainsString('::error::modulate:lint detected violations.', $hardFail->getOutput());
            $this->assertStringContainsString('EXPORTED_CONFIG=config/custom.php', $hardFail->getOutput());

            // 3. Missing modulate:lint command must exit 3.
            $missing = new Process(['bash', '-eo', 'pipefail', '-c', $script], $tmpDir, array_merge($baseEnv, [
                'MOCK_MISSING_CMD' => '1',
            ]));
            $missing->run();
            $this->assertSame(3, $missing->getExitCode());
        } finally {
            $files->deleteDirectory($tmpDir);
        }
    }
}
