<?php

declare(strict_types=1);

namespace Tests\Unit;

use Symfony\Component\Process\Process;
use Tests\TestCase;

class CommitMessageValidatorTest extends TestCase
{
    /**
     * @param  list<string>  $extraArgs
     * @return array{exitCode: int|null, stdout: string, stderr: string}
     */
    private function runValidator(string $message, array $extraArgs = []): array
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'modulate-commit-msg-');
        $this->assertNotFalse($tmpFile);
        file_put_contents($tmpFile, $message);

        try {
            $script = dirname(__DIR__, 2).'/scripts/validate-commit-msg.php';
            $process = new Process(array_merge([PHP_BINARY, $script], $extraArgs, [$tmpFile]));
            $process->run();

            return [
                'exitCode' => $process->getExitCode(),
                'stdout' => $process->getOutput(),
                'stderr' => $process->getErrorOutput(),
            ];
        } finally {
            @unlink($tmpFile);
        }
    }

    public function test_accepts_valid_commit_with_unicode_bullets(): void
    {
        $message = <<<'MSG'
feat: add commit message validator hook

• Add scripts/validate-commit-msg.php checking prefixes, em dashes, and bullets
• Wire .githooks/commit-msg and CI commit-lint job
  wrapping onto a continuation line

Co-authored-by: Contributor <contributor@example.com>
MSG;

        $result = $this->runValidator($message);

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
    }

    public function test_accepts_valid_commit_with_hyphen_bullets(): void
    {
        $message = <<<'MSG'
fix: normalize stub path separators

- Convert backslashes to forward slashes on Windows
- Add regression test covering nested paths
MSG;

        $result = $this->runValidator($message);

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
    }

    public function test_strips_git_comments_and_scissors_section(): void
    {
        $message = <<<'MSG'
docs: document commit hook setup

• Add composer run hooks:install instructions
# Please enter the commit message for your changes.
# ------------------------ >8 ------------------------
# Everything below is ignored even with em dash — and bad text
MSG;

        $result = $this->runValidator($message);

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
    }

    public function test_exempts_merge_and_revert_commits(): void
    {
        $this->assertSame(0, $this->runValidator("Merge pull request #12 from user/fix\n")['exitCode']);
        $this->assertSame(0, $this->runValidator("Merge branch 'main' into feat/foo\n")['exitCode']);
        $this->assertSame(0, $this->runValidator("Merge remote-tracking branch 'origin/main'\n")['exitCode']);
        $this->assertSame(0, $this->runValidator("Revert \"feat: add experimental flag\"\n")['exitCode']);
    }

    public function test_dependabot_exemption_requires_flag(): void
    {
        $message = "chore(deps): bump actions/checkout from 6 to 7\n";

        $withoutFlag = $this->runValidator($message);
        $this->assertSame(1, $withoutFlag['exitCode']);

        $withFlag = $this->runValidator($message, ['--allow-dependabot']);
        $this->assertSame(0, $withFlag['exitCode'], $withFlag['stderr']);
    }

    public function test_rejects_release_prefix(): void
    {
        $message = <<<'MSG'
release: v2.0.1

• Publish patch release
MSG;

        $result = $this->runValidator($message);

        $this->assertSame(1, $result['exitCode']);
        $this->assertStringContainsString('release:', $result['stderr']);
    }

    public function test_rejects_scoped_prefix(): void
    {
        $message = <<<'MSG'
docs(site): update contributing page

• Mention local commit hook
MSG;

        $result = $this->runValidator($message);

        $this->assertSame(1, $result['exitCode']);
        $this->assertStringContainsString('scopes', $result['stderr']);
    }

    public function test_rejects_em_dash_in_subject_and_body(): void
    {
        $subjectMsg = "feat: add guard \u{2014} prevent bad commits\n\n\u{2022} Add validator script\n";
        $subjectResult = $this->runValidator($subjectMsg);
        $this->assertSame(1, $subjectResult['exitCode']);
        $this->assertStringContainsString('Em dashes', $subjectResult['stderr']);

        $bodyMsg = "feat: add guard\n\n\u{2022} Add validator \u{2014} blocks em dashes\n";
        $bodyResult = $this->runValidator($bodyMsg);
        $this->assertSame(1, $bodyResult['exitCode']);
        $this->assertStringContainsString('Em dashes', $bodyResult['stderr']);
    }

    public function test_rejects_trailing_period_in_subject(): void
    {
        $message = <<<'MSG'
fix: handle empty config path.

• Return default config path when env var is empty
MSG;

        $result = $this->runValidator($message);

        $this->assertSame(1, $result['exitCode']);
        $this->assertStringContainsString('trailing period', $result['stderr']);
    }

    public function test_rejects_missing_blank_line_or_missing_bullets(): void
    {
        $noBlank = "chore: tighten rules\n\u{2022} Add check\n";
        $this->assertSame(1, $this->runValidator($noBlank)['exitCode']);

        $subjectOnly = "chore: tighten rules\n";
        $this->assertSame(1, $this->runValidator($subjectOnly)['exitCode']);

        $proseBody = "chore: tighten rules\n\nThis paragraph has no bullet markers.\n";
        $result = $this->runValidator($proseBody);
        $this->assertSame(1, $result['exitCode']);
        $this->assertStringContainsString('bullet', $result['stderr']);
    }
}
