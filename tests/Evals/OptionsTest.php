<?php
declare(strict_types=1);

namespace CakeKit\Test\Evals;

use CakeKit\Evals\Options;
use CakeKit\Test\Support\TempProject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OptionsTest extends TestCase
{
    protected function tearDown(): void
    {
        TempProject::cleanup();
    }

    public function testParsesBothValueForms(): void
    {
        $a = Options::parse(['--variant', 'kit', '--runs', '2', '--task', 'x', '--model=sonnet']);
        $b = Options::parse(['--variant=kit', '--runs=2']);

        $this->assertSame(['variant' => 'kit', 'runs' => 2, 'task' => 'x', 'model' => 'sonnet', 'selfCheck' => false, 'help' => false], $a);
        $this->assertSame('kit', $b['variant']);
        $this->assertSame(2, $b['runs']);
    }

    public function testDefaultsAndFlags(): void
    {
        $o = Options::parse(['--self-check']);

        $this->assertTrue($o['selfCheck']);
        $this->assertSame(3, $o['runs']);
        $this->assertTrue(Options::parse(['--help'])['help']);
    }

    /**
     * @return array<string, array{list<string>}>
     */
    public static function invalid(): array
    {
        return [
            'typo' => [['--run=1', '--variant', 'none']],
            'unknown' => [['--bogus']],
            'missing value' => [['--variant', 'none', '--runs']],
            'value is a flag' => [['--variant', '--runs', '2']],
            'non numeric' => [['--variant', 'none', '--runs=2x']],
            'zero' => [['--variant', 'none', '--runs', '0']],
            'negative' => [['--variant', 'none', '--runs=-1']],
            'repeated' => [['--variant', 'none', '--variant', 'kit']],
            'positional' => [['--variant', 'none', 'extra']],
            'bad variant' => [['--variant', 'nope']],
            'no variant' => [['--runs', '2']],
            'flag with value' => [['--self-check=1']],
        ];
    }

    /**
     * @param list<string> $argv
     */
    #[DataProvider('invalid')]
    public function testRejectsInvalidInput(array $argv): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Options::parse($argv);
    }

    /**
     * @param list<string> $argv
     */
    #[DataProvider('cliInvalid')]
    public function testCliExitsWithUsageErrorBeforeRunningAnything(array $argv): void
    {
        $result = $this->runSandboxed(array_merge([PHP_BINARY, dirname(__DIR__, 2) . '/evals/bin/run.php'], $argv));

        $this->assertSame(2, $result['exit']);
        $this->assertStringContainsString('Usage:', $result['stderr']);
    }

    public function testCliRunsWithoutTheDevelopersPathOrHome(): void
    {
        $result = $this->runSandboxed([PHP_BINARY, '-r', 'echo getenv("PATH"), "|", getenv("HOME");']);

        [$path, $home] = explode('|', $result['stdout']);
        $this->assertSame('/nonexistent', $path);
        $this->assertStringStartsWith(sys_get_temp_dir(), $home);
    }

    /**
     * Runs a command with an explicit, minimal environment and a time limit. A parser regression
     * then cannot reach prepare.sh (network) or the real, paid claude: nothing is on PATH, the
     * developer's HOME is not visible, and a run that gets past parsing is killed and fails.
     *
     * @param list<string> $cmd The binary is invoked by absolute path (PHP_BINARY).
     * @return array{exit: int, stdout: string, stderr: string}
     */
    private function runSandboxed(array $cmd, int $timeoutSeconds = 30): array
    {
        $env = ['PATH' => '/nonexistent', 'HOME' => TempProject::create([])];
        $process = proc_open($cmd, [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
        $this->assertIsResource($process);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $out = [1 => '', 2 => ''];
        $open = [1 => $pipes[1], 2 => $pipes[2]];
        $deadline = microtime(true) + $timeoutSeconds;
        while ($open !== []) {
            if (microtime(true) >= $deadline) {
                proc_terminate($process, 9);
                proc_close($process);
                $this->fail(sprintf('Timed out after %ds: %s', $timeoutSeconds, implode(' ', $cmd)));
            }
            $read = array_values($open);
            $write = null;
            $except = null;
            stream_select($read, $write, $except, 0, 100000);
            foreach ($open as $id => $pipe) {
                $chunk = fread($pipe, 65536);
                if ($chunk !== false && $chunk !== '') {
                    $out[$id] .= $chunk;
                } elseif (feof($pipe)) {
                    fclose($pipe);
                    unset($open[$id]);
                }
            }
        }

        return ['exit' => proc_close($process), 'stdout' => $out[1], 'stderr' => $out[2]];
    }

    /**
     * @return array<string, array{list<string>}>
     */
    public static function cliInvalid(): array
    {
        return [
            '--run=1' => [['--run=1']],
            '--bogus' => [['--bogus']],
            '--runs' => [['--variant', 'none', '--runs']],
            '--runs=2x' => [['--variant', 'none', '--runs=2x']],
        ];
    }
}
