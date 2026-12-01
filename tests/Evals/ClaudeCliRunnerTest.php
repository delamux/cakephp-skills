<?php
declare(strict_types=1);

namespace CakeKit\Test\Evals;

use CakeKit\Evals\ClaudeCliRunner;
use CakeKit\Test\Support\TempProject;
use PHPUnit\Framework\TestCase;

final class ClaudeCliRunnerTest extends TestCase
{
    private string|false $oldPath = false;

    protected function setUp(): void
    {
        $this->oldPath = getenv('PATH');
        // Only system tools stay reachable: a runner built without the fake's absolute path
        // must fail here instead of starting the real (paid) claude from the developer's PATH.
        putenv('PATH=/usr/bin:/bin');
    }

    protected function tearDown(): void
    {
        putenv($this->oldPath === false ? 'PATH' : 'PATH=' . $this->oldPath);
        putenv('FAKE_CLAUDE_LOG');
        TempProject::cleanup();
    }

    /**
     * @return array{bin: string, log: string, worktree: string}
     */
    private function fake(string $stdout, string $stderr = ''): array
    {
        $root = TempProject::create([
            'bin/claude' => "#!/bin/sh\n"
                . "printf '%s\\n' \"\$@\" > \"\$FAKE_CLAUDE_LOG\"\n"
                . "echo \"\$@\" | grep -q -- '--mcp-config' && cat \"\$(printf '%s\\n' \"\$@\" | grep -A1 -- '--mcp-config' | tail -1)\" >> \"\$FAKE_CLAUDE_LOG\"\n"
                . "touch touched.txt\n"
                . ($stderr === '' ? '' : "echo '$stderr' >&2\n")
                . "cat <<'JSON'\n$stdout\nJSON\n",
            'wt/.keep' => '',
            'log/.keep' => '',
        ]);
        chmod($root . '/bin/claude', 0755);
        putenv('FAKE_CLAUDE_LOG=' . $root . '/log/argv.txt');

        return ['bin' => $root . '/bin/claude', 'log' => $root . '/log/argv.txt', 'worktree' => $root . '/wt'];
    }

    public function testParsesCostAndDurationAndRunsInWorktree(): void
    {
        $fake = $this->fake('{"is_error":false,"duration_ms":1200,"total_cost_usd":0.05}');

        $run = (new ClaudeCliRunner($fake['bin']))->run($fake['worktree'], 'Do the thing');

        $this->assertFalse($run->isError);
        $this->assertSame(1200, $run->durationMs);
        $this->assertSame(0.05, $run->costUsd);
        $this->assertFileExists($fake['worktree'] . '/touched.txt');
    }

    public function testPassesIsolationFlags(): void
    {
        $fake = $this->fake('{"is_error":false,"duration_ms":1,"total_cost_usd":0}');

        (new ClaudeCliRunner($fake['bin'], 'sonnet'))->run($fake['worktree'], 'Do the thing');

        $argv = (string)file_get_contents($fake['log']);
        foreach (['-p', 'Do the thing', '--output-format', 'json', '--permission-mode', 'acceptEdits',
            '--allowedTools', '--setting-sources', 'project,local',
            '--strict-mcp-config', '--mcp-config', '--model', 'sonnet', '{"mcpServers":{}}'] as $expected) {
            $this->assertStringContainsString($expected, $argv);
        }

        // The fake logs one argument per line: the rules travel as ONE comma-separated argument.
        $lines = explode("\n", $argv);
        $at = array_search('--allowedTools', $lines, true);
        $this->assertNotFalse($at);
        $this->assertSame(
            'Read,Edit,Write,Glob,Grep,Bash(vendor/bin/*),Bash(bin/cake *),Bash(composer *)',
            $lines[$at + 1],
        );
    }

    public function testUsesProjectMcpConfigWhenAsked(): void
    {
        $fake = $this->fake('{"is_error":false,"duration_ms":1,"total_cost_usd":0}');
        file_put_contents($fake['worktree'] . '/.mcp.json', '{"mcpServers":{"x":{}}}');

        (new ClaudeCliRunner($fake['bin'], null, 60, true))->run($fake['worktree'], 'p');

        $argv = (string)file_get_contents($fake['log']);
        $this->assertStringContainsString($fake['worktree'] . '/.mcp.json', $argv);
        $this->assertStringNotContainsString('--model', $argv);
    }

    public function testMalformedJsonIsAnError(): void
    {
        $fake = $this->fake('this is not json');

        $run = (new ClaudeCliRunner($fake['bin']))->run($fake['worktree'], 'p');

        $this->assertTrue($run->isError);
        $this->assertNull($run->costUsd);
        $this->assertGreaterThanOrEqual(0, $run->durationMs);
        $this->assertStringContainsString('this is not json', $run->rawOutput);
    }

    public function testReportedErrorIsKept(): void
    {
        $fake = $this->fake('{"is_error":true,"duration_ms":5,"total_cost_usd":0.01}');

        $run = (new ClaudeCliRunner($fake['bin']))->run($fake['worktree'], 'p');

        $this->assertTrue($run->isError);
        $this->assertSame(0.01, $run->costUsd);
    }

    public function testStderrNoiseDoesNotBreakJsonParsing(): void
    {
        $fake = $this->fake('{"is_error":false,"duration_ms":7,"total_cost_usd":0.2}', '(node) DeprecationWarning: something');

        $run = (new ClaudeCliRunner($fake['bin']))->run($fake['worktree'], 'p');

        $this->assertFalse($run->isError);
        $this->assertSame(0.2, $run->costUsd);
        $this->assertStringContainsString('DeprecationWarning', $run->rawOutput);
    }

    public function testLargeJsonIsNotTruncated(): void
    {
        $big = json_encode(['is_error' => false, 'duration_ms' => 3, 'total_cost_usd' => 1.5, 'result' => str_repeat('x', 200000)]);
        $fake = $this->fake((string)$big);

        $run = (new ClaudeCliRunner($fake['bin']))->run($fake['worktree'], 'p');

        $this->assertFalse($run->isError);
        $this->assertSame(1.5, $run->costUsd);
    }
}
