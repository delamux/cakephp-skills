<?php
declare(strict_types=1);

namespace CakeKit\Test\Kit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class KitStructureTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../template';

    public function testEverySkillHasFrontmatter(): void
    {
        $checked = 0;
        foreach (KitManifest::SKILLS as $name) {
            $fm = $this->frontmatter(self::ROOT . "/.claude/skills/$name/SKILL.md");
            $this->assertSame($name, $fm['name'] ?? null, "skill $name: name mismatch");
            $this->assertNotEmpty($fm['description'] ?? '', "skill $name: empty description");
            $checked++;
        }
        $this->assertSame(count(KitManifest::SKILLS), $checked);
    }

    public function testEveryGuidelineHasFrontmatterAndReferences(): void
    {
        $checked = 0;
        foreach (KitManifest::GUIDELINES as $name) {
            $dir = self::ROOT . "/.claude/skills/guidelines/$name";
            $fm = $this->frontmatter("$dir/SKILL.md");
            $this->assertSame($name, $fm['name'] ?? null, "guideline $name: name mismatch");
            foreach (KitManifest::GUIDELINE_REFERENCES[$name] ?? [] as $ref) {
                $this->assertFileExists("$dir/references/$ref", "guideline $name: missing reference $ref");
            }
            $checked++;
        }
        $this->assertSame(count(KitManifest::GUIDELINES), $checked);
    }

    public function testEveryAgentHasFrontmatter(): void
    {
        $checked = 0;
        foreach (KitManifest::AGENTS as $name) {
            $fm = $this->frontmatter(self::ROOT . "/.claude/agents/$name.md");
            // Claude Code skips project agent files without `name` (treated as documentation).
            $this->assertSame($name, $fm['name'] ?? null, "agent $name: frontmatter name must equal the file name");
            $this->assertNotEmpty($fm['description'] ?? '', "agent $name: empty description");
            $this->assertNotEmpty($fm['tools'] ?? '', "agent $name: empty tools");
            // Reviewers fix the branch under review, so they run in the caller's checkout (ruling R23).
            $this->assertNotSame('worktree', $fm['isolation'] ?? null, "agent $name: must not declare isolation: worktree");
            $checked++;
        }
        $this->assertSame(count(KitManifest::AGENTS), $checked);
    }

    public function testTaskSkillsForkIntoExistingAgents(): void
    {
        $agentNames = [];
        foreach (glob(self::ROOT . '/.claude/agents/*.md') ?: [] as $file) {
            $agentNames[] = $this->frontmatter($file)['name'] ?? null;
        }
        $dirs = glob(self::ROOT . '/.claude/skills/task-*', GLOB_ONLYDIR) ?: [];
        $this->assertNotEmpty($dirs, 'no task-* skills found');
        foreach ($dirs as $dir) {
            $name = basename($dir);
            $fm = $this->frontmatter("$dir/SKILL.md");
            $this->assertSame('fork', $fm['context'] ?? null, "$name: context must be fork");
            $agent = $fm['agent'] ?? null;
            $this->assertNotEmpty($agent, "$name: missing agent");
            $this->assertContains($agent, $agentNames, "$name: no agent declares name: $agent");
        }
    }

    public function testTaskSkillsAllowTheirAgentsTools(): void
    {
        foreach (glob(self::ROOT . '/.claude/skills/task-*', GLOB_ONLYDIR) ?: [] as $dir) {
            $skill = $this->frontmatter("$dir/SKILL.md");
            $agent = $this->frontmatter(self::ROOT . '/.claude/agents/' . $skill['agent'] . '.md');
            $this->assertSame(
                $this->toolList($agent['tools'] ?? ''),
                $this->toolList($skill['allowed-tools'] ?? ''),
                basename($dir) . ': allowed-tools must equal the tools of agent ' . $skill['agent'],
            );
        }
    }

    public function testBrowserAgentsCanHandleDialogs(): void
    {
        // The kit mandates postLink + confirm() for destructive actions: the browser agents meet dialogs.
        foreach (['qa-tester', 'ux-reviewer'] as $name) {
            $tools = $this->toolList($this->frontmatter(self::ROOT . "/.claude/agents/$name.md")['tools'] ?? '');
            $this->assertContains('mcp__playwright__browser_handle_dialog', $tools, "agent $name");
        }
    }

    public function testReferencedGuidelinePathsExist(): void
    {
        $checked = 0;
        foreach ($this->templateFiles() as $file) {
            if (!preg_match('/\.(md|yaml|json|dist)$/', $file)) {
                continue;
            }
            preg_match_all('#\.claude/skills/guidelines/[A-Za-z0-9_./-]*[A-Za-z0-9_]#', (string) file_get_contents($file), $m);
            foreach ($m[0] as $path) {
                $this->assertFileExists(self::ROOT . '/' . $path, "$file references missing $path");
                $checked++;
            }
        }
        $this->assertGreaterThan(0, $checked, 'no guideline path references found under template/');
    }

    public function testTemplateHasNoStackSpecificTerms(): void
    {
        $violations = [];
        foreach ($this->templateFiles() as $file) {
            foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $i => $line) {
                if (str_contains($line, 'docker compose exec')) {
                    continue;
                }
                foreach (self::forbiddenTermsIn($line) as $term) {
                    $violations[] = sprintf('%s:%d contains "%s"', $file, $i + 1, $term);
                }
            }
        }
        $this->assertSame([], $violations, implode("\n", $violations));
    }

    /**
     * Forbidden terms found on one line. The CakeDC term targets the CakeDC/Users stack
     * plugin, so the cakedc/cakephp-phpstan package name is exempt from that term only.
     *
     * @return list<string>
     */
    public static function forbiddenTermsIn(string $line): array
    {
        if (str_contains($line, 'docker compose exec')) {
            return [];
        }
        if (str_contains($line, 'cakedc/cakephp-phpstan')) {
            $line = str_replace('cakedc/cakephp-phpstan', '', $line);
        }
        $hits = [];
        foreach (KitManifest::FORBIDDEN_TERMS as $term) {
            $flags = $term === 'Maybe' ? '' : 'i';
            if (preg_match('/\b' . preg_quote($term, '/') . '\b/' . $flags, $line)) {
                $hits[] = $term;
            }
        }

        return $hits;
    }

    public function testForbiddenTermsScanner(): void
    {
        $this->assertSame([], self::forbiddenTermsIn('composer require --dev cakedc/cakephp-phpstan'));
        $this->assertSame(['CakeDC'], self::forbiddenTermsIn('CakeDC/Users plugin'));
        $this->assertSame([], self::forbiddenTermsIn('maybe later'));
        $this->assertSame(['Maybe'], self::forbiddenTermsIn('Maybe<int>'));
        $this->assertSame([], self::forbiddenTermsIn('docker compose exec app bin/cake'));
        $this->assertSame(['MySQL'], self::forbiddenTermsIn('cakedc/cakephp-phpstan on MySQL'));
    }

    public function testSettingsJsonWiresAllHooks(): void
    {
        $file = self::ROOT . '/.claude/settings.json';
        $this->assertFileExists($file);
        $json = (string)file_get_contents($file);
        $settings = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        foreach (['block-service.sh', 'php-style.sh', 'architecture-gate.sh'] as $script) {
            $this->assertStringContainsString('.claude/hooks/' . $script, $json, "settings.json must reference $script");
            $path = self::ROOT . '/.claude/hooks/' . $script;
            $this->assertFileExists($path);
            $this->assertTrue(is_executable($path), "$script must be executable");
        }
        $this->assertSame('Write|Edit|MultiEdit', $settings['hooks']['PreToolUse'][0]['matcher']);
        $this->assertArrayHasKey('Stop', $settings['hooks']);
        $this->assertContains('Bash(composer *)', $settings['permissions']['allow']);
    }

    public function testOpenspecConfigHasKitRules(): void
    {
        $file = self::ROOT . '/openspec/config.yaml';
        $this->assertFileExists($file);
        $config = Yaml::parseFile($file);
        $this->assertSame('spec-driven', $config['schema'] ?? null);
        $this->assertNotEmpty($config['context'] ?? '');
        $this->assertLessThan(51200, strlen((string)$config['context']));
        foreach (['proposal', 'specs', 'design', 'tasks'] as $artifact) {
            $this->assertNotEmpty($config['rules'][$artifact] ?? [], "rules.$artifact");
        }
        foreach (['apply', 'archive'] as $op) {
            $this->assertNotEmpty($config['operations'][$op]['guidance'] ?? [], "operations.$op.guidance");
        }
        $tasks = implode("\n", $config['rules']['tasks']);
        foreach (['task-validate', 'task-code-review', 'task-architecture-review', 'task-testing-review', 'task-template-review'] as $cmd) {
            $this->assertStringContainsString('/' . $cmd, $tasks);
        }
    }

    public function testClaudeMdDistHasAllSections(): void
    {
        $file = self::ROOT . '/CLAUDE.md.dist';
        $this->assertFileExists($file);
        $text = (string)file_get_contents($file);
        $expected = [
            '## Product', '## Stack', '## Library documentation', '## Commands', '## App URL', '## Git',
            '## Development Workflow', '## Architecture Layers', '## Available Skills', '## Non-Negotiable Rules',
        ];
        preg_match_all('/^## .+$/m', $text, $m);
        $this->assertSame($expected, $m[0]);
        $this->assertStringContainsString('default_branch:', $text);
        $this->assertStringContainsString('pr_flow: off', $text);
        $skills = substr($text, (int)strpos($text, '## Available Skills'));
        $skills = substr($skills, 0, (int)strpos($skills . '## Non-Negotiable Rules', '## Non-Negotiable Rules'));
        $names = [...KitManifest::SKILLS, ...array_map(fn($g) => "guidelines/$g", KitManifest::GUIDELINES), ...KitManifest::AGENTS];
        foreach ($names as $name) {
            $this->assertStringContainsString($name, $skills, "$name missing from Available Skills");
        }
    }

    public function testMcpJsonDistDeclaresPlaywrightAndContext7(): void
    {
        $file = self::ROOT . '/.mcp.json.dist';
        $this->assertFileExists($file);
        $json = json_decode((string)file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $this->assertArrayHasKey('playwright', $json['mcpServers']);
        $this->assertArrayHasKey('context7', $json['mcpServers']);
        $this->assertSame('${CONTEXT7_API_KEY:-}', $json['mcpServers']['context7']['headers']['CONTEXT7_API_KEY']);
    }

    public function testReadmeCoversEveryPiece(): void
    {
        $file = __DIR__ . '/../../README.md';
        $this->assertFileExists($file);
        $text = (string)file_get_contents($file);

        // Headings inside fenced code blocks (for example a delta spec sample) are not sections.
        $prose = (string)preg_replace('/^```.*?^```[^\n]*$/ms', '', $text);
        preg_match_all('/^## .+$/m', $prose, $m);
        $this->assertSame([
            '## What this is', '## Install', '## The pieces', '## Daily workflow',
            '## Architecture rules in 2 minutes', '## OpenSpec good practices', '## Adapting to your stack',
            '## Using Context7', '## Verifying the kit', '## Credits & license',
        ], $m[0]);

        $pieces = [
            ...KitManifest::SKILLS, ...KitManifest::GUIDELINES, ...KitManifest::AGENTS,
            'ArchitectureTest', 'block-service.sh', 'php-style.sh', 'architecture-gate.sh', 'install.sh', 'evals/run.sh',
        ];
        $missing = array_values(array_filter($pieces, static fn(string $p): bool => !str_contains($text, $p)));
        $this->assertSame([], $missing, 'README.md does not mention: ' . implode(', ', $missing));

        $this->assertDoesNotMatchRegularExpression('/superpowers/i', $text);
    }

    /** @return array<string, mixed> */
    private function frontmatter(string $file): array
    {
        $this->assertFileExists($file);
        $lines = file($file, FILE_IGNORE_NEW_LINES) ?: [];
        $this->assertSame('---', $lines[0] ?? null, "$file: must start with ---");
        $end = array_search('---', array_slice($lines, 1), true);
        $this->assertNotFalse($end, "$file: unterminated frontmatter");
        $parsed = Yaml::parse(implode("\n", array_slice($lines, 1, (int) $end)));
        $this->assertIsArray($parsed, "$file: frontmatter is not a mapping");

        return $parsed;
    }

    /** @return list<string> Sorted tool names of a comma-separated frontmatter list. */
    private function toolList(mixed $value): array
    {
        $tools = array_values(array_filter(array_map('trim', explode(',', (string)$value))));
        sort($tools);

        return $tools;
    }

    /** @return list<string> */
    private function templateFiles(): array
    {
        if (!is_dir(self::ROOT)) {
            return [];
        }
        $files = [];
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(self::ROOT, \FilesystemIterator::SKIP_DOTS),
        );
        foreach ($it as $f) {
            if ($f->isFile()) {
                $files[] = $f->getPathname();
            }
        }
        sort($files);

        return $files;
    }
}
