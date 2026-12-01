<?php
declare(strict_types=1);

namespace CakeKit\Test\Hooks;

use CakeKit\Test\Support\TempProject;
use PHPUnit\Framework\TestCase;

final class PhpStyleHookTest extends TestCase
{
    private const FAKE_TOOL = "#!/usr/bin/env bash\n"
        . "echo \"\$(basename \$0) \$*\" >> calls.log\n"
        . "echo \"fake output of \$(basename \$0)\"\n"
        . "exit \"\${FAKE_EXIT:-0}\"\n";

    protected function tearDown(): void
    {
        TempProject::cleanup();
    }

    public function testNonPhpFileIsIgnored(): void
    {
        $dir = $this->project();
        $result = $this->edit($dir, 'README.md');
        $this->assertSame(0, $result['exit']);
        $this->assertFileDoesNotExist($dir . '/calls.log');
    }

    public function testCleanPhpFileRunsPhpcbfThenPhpcs(): void
    {
        $dir = $this->project();
        $result = $this->edit($dir, 'src/My Dir/A.php');
        $this->assertSame(0, $result['exit'], $result['stderr']);
        $this->assertSame(
            ["phpcbf src/My Dir/A.php", "phpcs src/My Dir/A.php"],
            file($dir . '/calls.log', FILE_IGNORE_NEW_LINES),
        );
    }

    public function testPhpcsFailureBlocksWithOutput(): void
    {
        $dir = $this->project();
        $result = $this->edit($dir, 'src/A.php', ['FAKE_EXIT' => '1']);
        $this->assertSame(2, $result['exit']);
        $this->assertStringContainsString('fake output of phpcs', $result['stderr']);
    }

    public function testMissingPhpcsIsIgnored(): void
    {
        $dir = TempProject::create([]);
        $result = $this->edit($dir, 'src/A.php');
        $this->assertSame(0, $result['exit']);
    }

    public function testFileOutsideProjectIsIgnored(): void
    {
        $dir = $this->project();
        $result = HookRunner::run(
            HookRunner::hook('php-style.sh'),
            $dir,
            ['tool_input' => ['file_path' => '/tmp/elsewhere/A.php']],
        );
        $this->assertSame(0, $result['exit']);
        $this->assertFileDoesNotExist($dir . '/calls.log');
    }

    public function testCmdPrefixFromKitEnvWrapsBothCalls(): void
    {
        $dir = $this->project();
        file_put_contents($dir . '/prefix.sh', "#!/usr/bin/env bash\necho \"prefix \$*\" >> calls.log\n\"\$@\"\n");
        chmod($dir . '/prefix.sh', 0755);
        mkdir($dir . '/.claude/hooks', 0777, true);
        file_put_contents($dir . '/.claude/hooks/kit.env', "CMD_PREFIX=\"./prefix.sh\"\n");

        $result = $this->edit($dir, 'src/A.php');
        $this->assertSame(0, $result['exit'], $result['stderr']);
        $calls = (string)file_get_contents($dir . '/calls.log');
        $this->assertSame(2, substr_count($calls, 'prefix vendor/bin/'), $calls);
    }

    public function testMissingCommandPrefixIsNotAStyleError(): void
    {
        $dir = $this->project();
        mkdir($dir . '/.claude/hooks', 0777, true);
        file_put_contents($dir . '/.claude/hooks/kit.env', "CMD_PREFIX=\"./missing\"\n");
        $result = $this->edit($dir, 'src/A.php', ['FAKE_EXIT' => '1']);
        $this->assertSame(0, $result['exit'], $result['stderr']);
    }

    public function testNonExecutablePhpcsIsNotAStyleError(): void
    {
        $dir = $this->project();
        chmod($dir . '/vendor/bin/phpcs', 0644);
        $result = $this->edit($dir, 'src/A.php');
        $this->assertSame(0, $result['exit'], $result['stderr']);
    }

    public function testPhpFallbackWorks(): void
    {
        $dir = $this->project();
        $result = $this->edit($dir, 'src/A.php', ['KIT_JSON_TOOL' => 'php']);
        $this->assertSame(0, $result['exit'], $result['stderr']);
        $this->assertFileExists($dir . '/calls.log');
    }

    private function project(): string
    {
        $dir = TempProject::create([
            'vendor/bin/phpcs' => self::FAKE_TOOL,
            'vendor/bin/phpcbf' => self::FAKE_TOOL,
        ]);
        chmod($dir . '/vendor/bin/phpcs', 0755);
        chmod($dir . '/vendor/bin/phpcbf', 0755);

        return $dir;
    }

    /**
     * @param array<string, string> $env
     * @return array{exit: int, stdout: string, stderr: string}
     */
    private function edit(string $dir, string $relative, array $env = []): array
    {
        // FAKE_EXIT applies to phpcs only in spirit: phpcbf exit 1 means "fixed" and is ignored.
        return HookRunner::run(
            HookRunner::hook('php-style.sh'),
            $dir,
            ['tool_name' => 'Edit', 'tool_input' => ['file_path' => $dir . '/' . $relative]],
            $env,
        );
    }
}
