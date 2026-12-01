<?php
declare(strict_types=1);

namespace CakeKit\Test\Hooks;

use CakeKit\Test\Support\TempProject;
use PHPUnit\Framework\TestCase;

final class ArchitectureGateHookTest extends TestCase
{
    private const FAKE_PHPUNIT = "#!/usr/bin/env bash\n"
        . "echo \"phpunit \$*\" >> \"\$CLAUDE_PROJECT_DIR/calls.log\"\n"
        . "echo \"fake phpunit output\"\n"
        . "exit \"\${FAKE_EXIT:-0}\"\n";

    protected function tearDown(): void
    {
        TempProject::cleanup();
    }

    public function testStopHookActiveSkips(): void
    {
        $dir = $this->repo(true);
        $result = $this->stop($dir, ['stop_hook_active' => true], ['FAKE_EXIT' => '1']);
        $this->assertSame(0, $result['exit']);
        $this->assertFileDoesNotExist($dir . '/calls.log');
    }

    public function testStopHookActiveSkipsEvenWithoutJsonTool(): void
    {
        $dir = $this->repo(true);
        $result = $this->stop($dir, ['stop_hook_active' => true], ['FAKE_EXIT' => '1', 'KIT_JSON_TOOL' => 'none']);
        $this->assertSame(0, $result['exit']);
        $this->assertFileDoesNotExist($dir . '/calls.log');
    }

    public function testMissingCommandPrefixIsNotAViolation(): void
    {
        $dir = $this->repo(true);
        mkdir($dir . '/.claude/hooks', 0777, true);
        file_put_contents($dir . '/.claude/hooks/kit.env', "CMD_PREFIX=\"./missing\"\n");
        $result = $this->stop($dir, ['stop_hook_active' => false], []);
        $this->assertSame(0, $result['exit'], $result['stderr']);
    }

    public function testNonExecutablePhpunitIsNotAViolation(): void
    {
        $dir = $this->repo(true);
        chmod($dir . '/vendor/bin/phpunit', 0644);
        $result = $this->stop($dir, ['stop_hook_active' => false], ['FAKE_EXIT' => '1']);
        $this->assertSame(0, $result['exit'], $result['stderr']);
    }

    public function testCleanTreeSkips(): void
    {
        $dir = $this->repo(false);
        $result = $this->stop($dir, ['stop_hook_active' => false], ['FAKE_EXIT' => '1']);
        $this->assertSame(0, $result['exit']);
        $this->assertFileDoesNotExist($dir . '/calls.log');
    }

    public function testFailingArchitectureTestBlocks(): void
    {
        $dir = $this->repo(true);
        $result = $this->stop($dir, ['stop_hook_active' => false], ['FAKE_EXIT' => '1']);
        $this->assertSame(2, $result['exit']);
        $this->assertStringContainsString('ArchitectureTest failed', $result['stderr']);
        $this->assertStringContainsString('fake phpunit output', $result['stderr']);
        $this->assertStringContainsString('tests/TestCase/ArchitectureTest.php', (string)file_get_contents($dir . '/calls.log'));
    }

    public function testPassingArchitectureTestAllows(): void
    {
        $dir = $this->repo(true);
        $result = $this->stop($dir, ['stop_hook_active' => false], ['FAKE_EXIT' => '0']);
        $this->assertSame(0, $result['exit']);
        $this->assertFileExists($dir . '/calls.log');
    }

    public function testMissingArchitectureTestSkips(): void
    {
        $dir = $this->repo(true);
        unlink($dir . '/tests/TestCase/ArchitectureTest.php');
        $result = $this->stop($dir, ['stop_hook_active' => false], ['FAKE_EXIT' => '1']);
        $this->assertSame(0, $result['exit']);
    }

    public function testNotAGitRepoSkips(): void
    {
        $dir = TempProject::create([
            'vendor/bin/phpunit' => self::FAKE_PHPUNIT,
            'tests/TestCase/ArchitectureTest.php' => '<?php',
            'src/Controller/A.php' => '<?php',
        ]);
        chmod($dir . '/vendor/bin/phpunit', 0755);
        $result = $this->stop($dir, ['stop_hook_active' => false], ['FAKE_EXIT' => '1', 'GIT_CEILING_DIRECTORIES' => dirname($dir)]);
        $this->assertSame(0, $result['exit']);
        $this->assertFileDoesNotExist($dir . '/calls.log');
    }

    public function testFailureOutputIsLimitedToLast40Lines(): void
    {
        $dir = $this->repo(true);
        file_put_contents(
            $dir . '/vendor/bin/phpunit',
            "#!/usr/bin/env bash\nseq 1 100\nexit 1\n",
        );
        $result = $this->stop($dir, ['stop_hook_active' => false], []);
        $this->assertSame(2, $result['exit']);
        $this->assertStringContainsString("\n100\n", $result['stderr']);
        $this->assertStringContainsString("\n61\n", $result['stderr']);
        $this->assertStringNotContainsString("\n60\n", $result['stderr']);
    }

    /**
     * Temp git repo with one commit; optionally a modified src file afterwards.
     */
    private function repo(bool $dirty): string
    {
        $dir = TempProject::create([
            'vendor/bin/phpunit' => self::FAKE_PHPUNIT,
            'tests/TestCase/ArchitectureTest.php' => '<?php',
            'src/Controller/A.php' => "<?php\n",
        ]);
        chmod($dir . '/vendor/bin/phpunit', 0755);
        $git = 'git -C ' . escapeshellarg($dir) . ' -c user.name=Kit -c user.email=kit@example.com -c commit.gpgsign=false ';
        exec($git . 'init -q 2>&1 && ' . $git . 'add -A && ' . $git . 'commit -q --no-verify -m init 2>&1', $out, $code);
        $this->assertSame(0, $code, implode("\n", $out));
        if ($dirty) {
            file_put_contents($dir . '/src/Controller/A.php', "<?php\n// changed\n");
        }

        return $dir;
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, string> $env
     * @return array{exit: int, stdout: string, stderr: string}
     */
    private function stop(string $dir, array $input, array $env): array
    {
        return HookRunner::run(HookRunner::hook('architecture-gate.sh'), $dir, $input + ['hook_event_name' => 'Stop'], $env);
    }
}
