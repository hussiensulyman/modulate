<?php

declare(strict_types=1);

namespace Tests\Feature;

use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

class DocumentationYamlTest extends TestCase
{
    public function test_all_yaml_code_blocks_in_readme_and_docs_are_valid(): void
    {
        $root = dirname(__DIR__, 2);
        $files = array_merge(
            [$root.'/README.md'],
            glob($root.'/docs/*.md') ?: []
        );

        $blocksParsed = 0;

        foreach ($files as $file) {
            $content = (string) file_get_contents($file);
            if (! preg_match_all('/```(?:yaml|yml)\R(.*?)\R```/s', $content, $matches)) {
                continue;
            }

            foreach ($matches[1] as $index => $yaml) {
                $parsed = Yaml::parse($yaml);
                $this->assertNotNull(
                    $parsed,
                    sprintf('YAML block #%d in %s parsed to null.', $index + 1, basename($file))
                );
                $blocksParsed++;
            }
        }

        $this->assertGreaterThan(0, $blocksParsed, 'Expected at least one YAML block to validate.');
    }

    public function test_github_workflows_and_composite_action_are_valid_yaml(): void
    {
        $root = dirname(__DIR__, 2);
        $files = array_merge(
            [$root.'/.github/actions/modulate-lint/action.yml'],
            glob($root.'/.github/workflows/*.yml') ?: [],
            glob($root.'/.github/workflows/*.yaml') ?: []
        );

        foreach ($files as $file) {
            $this->assertFileExists($file);
            $parsed = Yaml::parseFile($file);
            $this->assertIsArray($parsed, sprintf('Expected %s to parse to a YAML mapping.', basename($file)));
        }
    }
}
