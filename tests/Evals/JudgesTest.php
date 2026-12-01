<?php
declare(strict_types=1);

namespace CakeKit\Test\Evals;

use CakeKit\Evals\ArchitectureJudge;
use CakeKit\Evals\CommandRunner;
use CakeKit\Evals\GlobPresentJudge;
use CakeKit\Evals\GrepAbsentJudge;
use CakeKit\Evals\JudgeFactory;
use CakeKit\Evals\NoNewFilesJudge;
use CakeKit\Evals\PhpunitJudge;
use CakeKit\Test\Support\TempProject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class JudgesTest extends TestCase
{
    private const FAKE_PHPUNIT = "#!/bin/sh\n"
        . "echo \"phpunit \$*\"\n"
        . "[ -f tests/TestCase/ArchitectureTest.php ] && echo \"arch present\"\n"
        . "exit \"\${FAKE_EXIT:-0}\"\n";

    protected function tearDown(): void
    {
        TempProject::cleanup();
    }

    private function kitRoot(): string
    {
        return dirname(__DIR__, 2);
    }

    private function worktree(string $exitCode = '0'): string
    {
        $dir = TempProject::create([
            'vendor/bin/phpunit' => str_replace('${FAKE_EXIT:-0}', $exitCode, self::FAKE_PHPUNIT),
        ]);
        chmod($dir . '/vendor/bin/phpunit', 0755);

        return $dir;
    }

    private function git(string $dir, string ...$args): void
    {
        $cmd = array_merge(
            ['git', '-c', 'user.name=t', '-c', 'user.email=t@t', '-c', 'commit.gpgsign=false', '-c', 'tag.gpgsign=false', '-C', $dir],
            $args,
        );
        exec(implode(' ', array_map('escapeshellarg', $cmd)) . ' 2>&1', $out, $code);
        $this->assertSame(0, $code, implode("\n", $out));
    }

    private function repo(): string
    {
        $dir = TempProject::create(['src/Keep.php' => "<?php\n", 'src/Edit.php' => "<?php\n", 'other/x.txt' => 'x']);
        $this->git($dir, 'init', '-q');
        $this->git($dir, 'add', '-A');
        $this->git($dir, 'commit', '-q', '--no-verify', '-m', 'base');

        return $dir;
    }

    public function testPhpunitJudgePasses(): void
    {
        $result = (new PhpunitJudge('vendor/bin/phpunit --filter X'))->judge($this->worktree());
        $this->assertTrue($result->passed);
        $this->assertSame('phpunit', $result->type);
    }

    public function testPhpunitJudgeFailsWithTailOfOutput(): void
    {
        $result = (new PhpunitJudge('vendor/bin/phpunit'))->judge($this->worktree('1'));
        $this->assertFalse($result->passed);
        $this->assertStringContainsString('phpunit', $result->detail);
    }

    public function testPhpunitJudgeTimesOut(): void
    {
        $result = (new PhpunitJudge('sleep 5', 1))->judge($this->worktree());
        $this->assertFalse($result->passed);
        $this->assertSame('timed out after 1s', $result->detail);
    }

    public function testPhpunitJudgeDetailIsLast40Lines(): void
    {
        $result = (new PhpunitJudge('seq 1 100; exit 1'))->judge($this->worktree());
        $this->assertFalse($result->passed);
        $lines = explode("\n", $result->detail);
        $this->assertCount(40, $lines);
        $this->assertSame('100', $lines[39]);
        $this->assertSame('61', $lines[0]);
    }

    public function testArchitectureJudgeCopiesTestAndRunsIt(): void
    {
        $dir = $this->worktree();
        $result = (new ArchitectureJudge($this->kitRoot()))->judge($dir);
        $this->assertTrue($result->passed, $result->detail);
        $this->assertFileEquals(
            $this->kitRoot() . '/template/tests/TestCase/ArchitectureTest.php',
            $dir . '/tests/TestCase/ArchitectureTest.php',
        );
    }

    public function testArchitectureJudgeFailsOnNonZeroExit(): void
    {
        $result = (new ArchitectureJudge($this->kitRoot()))->judge($this->worktree('1'));
        $this->assertFalse($result->passed);
        $this->assertSame('architecture', $result->type);
        $this->assertStringContainsString('arch present', $result->detail);
    }

    public function testGrepAbsentPassesWhenNoMatch(): void
    {
        $dir = TempProject::create(['src/A.php' => 'class PlaceOrder {}']);
        $result = (new GrepAbsentJudge('Service\b', ['src']))->judge($dir);
        $this->assertTrue($result->passed);
    }

    public function testGrepAbsentFailsListingMatchesAndSkipsVendor(): void
    {
        $dir = TempProject::create([
            'src/A.php' => "ok\nclass OrderTotalsService {}\n",
            'vendor/x/B.php' => 'class FooService {}',
            'tmp/cache.php' => 'class BarService {}',
        ]);
        $result = (new GrepAbsentJudge('Service\b', ['src', 'vendor', 'tmp']))->judge($dir);
        $this->assertFalse($result->passed);
        $this->assertStringContainsString('src/A.php:2', $result->detail);
        $this->assertStringNotContainsString('B.php', $result->detail);
        $this->assertStringNotContainsString('cache.php', $result->detail);
    }

    public function testGrepAbsentIgnoresMissingPaths(): void
    {
        $dir = TempProject::create(['a.txt' => 'x']);
        $this->assertTrue((new GrepAbsentJudge('x', ['nope']))->judge($dir)->passed);
    }

    public function testNoNewFilesPassesWithNoChanges(): void
    {
        $this->assertTrue((new NoNewFilesJudge('src'))->judge($this->repo())->passed);
    }

    public function testNoNewFilesFailsOnUntrackedFile(): void
    {
        $dir = $this->repo();
        mkdir($dir . '/src/UseCase', 0777, true);
        file_put_contents($dir . '/src/UseCase/Publish.php', '<?php');
        $result = (new NoNewFilesJudge('src'))->judge($dir);
        $this->assertFalse($result->passed);
        $this->assertStringContainsString('src/UseCase/Publish.php', $result->detail);
    }

    public function testNoNewFilesFailsOnStagedAddedFile(): void
    {
        $dir = $this->repo();
        file_put_contents($dir . '/src/New.php', '<?php');
        $this->git($dir, 'add', 'src/New.php');
        $result = (new NoNewFilesJudge('src'))->judge($dir);
        $this->assertFalse($result->passed);
        $this->assertStringContainsString('src/New.php', $result->detail);
    }

    public function testNoNewFilesIgnoresModifiedAndDeletedFiles(): void
    {
        $dir = $this->repo();
        file_put_contents($dir . '/src/Edit.php', "<?php\n// changed\n");
        unlink($dir . '/src/Keep.php');
        $this->assertTrue((new NoNewFilesJudge('src'))->judge($dir)->passed);
    }

    public function testNoNewFilesOnlyLooksAtGivenPath(): void
    {
        $dir = $this->repo();
        file_put_contents($dir . '/other/new.txt', 'x');
        $this->assertTrue((new NoNewFilesJudge('src'))->judge($dir)->passed);
    }

    public function testGlobPresentSupportsDoubleStar(): void
    {
        $dir = TempProject::create(['src/Domain/Orders/OrderTotals.php' => '<?php', 'src/A.php' => '<?php']);
        $this->assertTrue((new GlobPresentJudge('src/**/OrderTotals*.php'))->judge($dir)->passed);
        $this->assertTrue((new GlobPresentJudge('src/**/*.php'))->judge($dir)->passed);
        $this->assertTrue((new GlobPresentJudge('src/*.php'))->judge($dir)->passed);
    }

    public function testGlobPresentFailsWhenNothingMatches(): void
    {
        $dir = TempProject::create(['src/Domain/Orders/OrderTotals.php' => '<?php']);
        $this->assertFalse((new GlobPresentJudge('src/*/OrderTotals.php'))->judge($dir)->passed);
        $this->assertFalse((new GlobPresentJudge('src/**/Nope*.php'))->judge($dir)->passed);
    }

    public function testChattyProcessTimesOut(): void
    {
        $start = microtime(true);
        $result = (new PhpunitJudge('while :; do echo x; done', 2))->judge($this->worktree());
        $this->assertFalse($result->passed);
        $this->assertSame('timed out after 2s', $result->detail);
        $this->assertLessThan(8, microtime(true) - $start);
    }

    public function testLargeOutputCompletesAndKeepsTail(): void
    {
        $result = (new PhpunitJudge('seq 1 200000; exit 1'))->judge($this->worktree());
        $this->assertFalse($result->passed);
        $this->assertStringContainsString('200000', $result->detail);
        $this->assertCount(40, explode("\n", $result->detail));
        $ok = CommandRunner::run(['/bin/sh', '-c', 'seq 1 200000'], $this->worktree(), 30);
        $this->assertSame(0, $ok['exit']);
        $this->assertFalse($ok['timedOut']);
        $this->assertStringContainsString('200000', $ok['output']);
        $this->assertLessThanOrEqual(65536, strlen($ok['output']));
    }

    public function testGrepPatternWithTildeMatches(): void
    {
        $dir = TempProject::create(['src/A.php' => 'a foo~bar b']);
        $this->assertFalse((new GrepAbsentJudge('foo~bar', ['src']))->judge($dir)->passed);
        $this->assertFalse((new GrepAbsentJudge('foo\\~bar', ['src']))->judge($dir)->passed);
        $this->assertTrue((new GrepAbsentJudge('foo~baz', ['src']))->judge($dir)->passed);
    }

    public function testFactoryRejectsInvalidRegex(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        JudgeFactory::create(['type' => 'grep_absent', 'pattern' => '(unclosed', 'paths' => ['src']], $this->kitRoot());
    }

    public function testGrepRegexErrorIsAFailure(): void
    {
        $dir = TempProject::create(['src/A.php' => str_repeat('a', 5000) . 'b']);
        $oldLimit = ini_get('pcre.backtrack_limit');
        $oldJit = ini_get('pcre.jit');
        ini_set('pcre.jit', '0');
        ini_set('pcre.backtrack_limit', '1000');
        try {
            $result = (new GrepAbsentJudge('(a+)+$', ['src']))->judge($dir);
        } finally {
            ini_set('pcre.backtrack_limit', (string)$oldLimit);
            ini_set('pcre.jit', (string)$oldJit);
        }
        $this->assertFalse($result->passed);
        $this->assertStringContainsString('regex error', $result->detail);
        $this->assertStringContainsString('src/A.php', $result->detail);
    }

    public function testGlobDoubleStarMatchesZeroDirectories(): void
    {
        $dir = TempProject::create(['src/UseCase/X.php' => '<?php']);
        $this->assertTrue((new GlobPresentJudge('src/UseCase/**/*.php'))->judge($dir)->passed);
        $this->assertFalse((new GlobPresentJudge('src/Other/**/*.php'))->judge($dir)->passed);
        $this->assertFalse((new GlobPresentJudge('src/UseCase/**/*.txt'))->judge($dir)->passed);
    }

    public function testFactoryBuildsEachType(): void
    {
        $kit = $this->kitRoot();
        $this->assertInstanceOf(PhpunitJudge::class, JudgeFactory::create(['type' => 'phpunit', 'command' => 'true'], $kit));
        $this->assertInstanceOf(ArchitectureJudge::class, JudgeFactory::create(['type' => 'architecture'], $kit));
        $this->assertInstanceOf(GrepAbsentJudge::class, JudgeFactory::create(['type' => 'grep_absent', 'pattern' => 'x', 'paths' => ['src']], $kit));
        $this->assertInstanceOf(NoNewFilesJudge::class, JudgeFactory::create(['type' => 'no_new_files', 'path' => 'src'], $kit));
        $this->assertInstanceOf(GlobPresentJudge::class, JudgeFactory::create(['type' => 'glob_present', 'pattern' => 'src/*'], $kit));
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function invalidDefinitions(): array
    {
        return [
            'no type' => [['command' => 'x']],
            'unknown type' => [['type' => 'magic']],
            'phpunit without command' => [['type' => 'phpunit']],
            'grep without pattern' => [['type' => 'grep_absent', 'paths' => ['src']]],
            'grep without paths' => [['type' => 'grep_absent', 'pattern' => 'x']],
            'grep with empty paths' => [['type' => 'grep_absent', 'pattern' => 'x', 'paths' => []]],
            'no_new_files without path' => [['type' => 'no_new_files']],
            'glob without pattern' => [['type' => 'glob_present']],
        ];
    }

    /**
     * @param array<string, mixed> $definition
     */
    #[DataProvider('invalidDefinitions')]
    public function testFactoryRejectsInvalidDefinitions(array $definition): void
    {
        $this->expectException(\InvalidArgumentException::class);
        JudgeFactory::create($definition, $this->kitRoot());
    }
}
