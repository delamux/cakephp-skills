<?php
declare(strict_types=1);

namespace CakeKit\Test\Evals;

use CakeKit\Evals\AgentRun;
use CakeKit\Evals\AgentRunner;
use CakeKit\Evals\Evaluation;
use CakeKit\Evals\TaskDefinition;
use CakeKit\Test\Support\TempProject;
use PHPUnit\Framework\TestCase;

final class EvaluationTest extends TestCase
{
    protected function tearDown(): void
    {
        TempProject::cleanup();
    }

    private function git(string $dir, string ...$args): void
    {
        $cmd = array_merge(['git', '-c', 'user.name=t', '-c', 'user.email=t@t', '-c', 'commit.gpgsign=false', '-c', 'tag.gpgsign=false', '-C', $dir], $args);
        exec(implode(' ', array_map('escapeshellarg', $cmd)) . ' 2>&1', $out, $code);
        $this->assertSame(0, $code, implode("\n", $out));
    }

    private function baseRepo(): string
    {
        $dir = TempProject::create([
            '.gitignore' => "/vendor/*\n/tmp/*\n",
            'src/Keep.php' => "<?php\n",
        ]);
        $this->git($dir, 'init', '-q');
        $this->git($dir, 'add', '-A');
        $this->git($dir, 'commit', '-q', '--no-verify', '-m', 'base');
        $this->git($dir, 'tag', 'base');
        mkdir($dir . '/vendor/bin', 0777, true);
        file_put_contents($dir . '/vendor/bin/phpunit', "#!/bin/sh\n[ -f tests/HiddenTest.php ] && [ -f src/Done.php ]\n");
        chmod($dir . '/vendor/bin/phpunit', 0755);

        return $dir;
    }

    /**
     * @param list<array<string, mixed>> $judges
     */
    private function task(array $judges, bool $reference = true, bool $setup = false): TaskDefinition
    {
        $files = ['hidden/tests/HiddenTest.php' => "<?php\n"];
        if ($reference) {
            $files['reference/src/Done.php'] = "<?php\n";
        }
        if ($setup) {
            $files['setup/src/Setup.php'] = "<?php\n";
        }
        $root = TempProject::create($files);

        return new TaskDefinition(
            'demo',
            '',
            'Make it done',
            $setup ? $root . '/setup' : null,
            $root . '/hidden',
            $reference ? $root . '/reference' : null,
            $judges,
        );
    }

    private function agent(?\Closure $onRun = null): AgentRunner
    {
        return new class ($onRun) implements AgentRunner {
            public function __construct(private readonly ?\Closure $onRun)
            {
            }

            public function run(string $worktree, string $prompt): AgentRun
            {
                if ($this->onRun !== null) {
                    ($this->onRun)($worktree, $prompt);
                }

                return new AgentRun(10, 0.5, false, '{}');
            }
        };
    }

    public function testHiddenFilesAppearOnlyAfterAgentRun(): void
    {
        $seen = [];
        $agent = $this->agent(function (string $wt, string $prompt) use (&$seen): void {
            $seen = ['hidden' => is_file($wt . '/tests/HiddenTest.php'), 'prompt' => $prompt, 'vendor' => is_dir($wt . '/vendor/bin') && !is_link($wt . '/vendor'), 'tmp' => is_dir($wt . '/tmp/cache')];
            file_put_contents($wt . '/src/Done.php', "<?php\n");
        });
        $task = $this->task([['type' => 'phpunit', 'command' => 'vendor/bin/phpunit']]);

        $results = Evaluation::run($task, 'none', 1, $agent, $this->baseRepo());

        $this->assertFalse($seen['hidden']);
        $this->assertSame('Make it done', $seen['prompt']);
        $this->assertTrue($seen['vendor']);
        $this->assertTrue($seen['tmp']);
        $this->assertCount(1, $results);
        $this->assertTrue($results[0]->passed, (string)json_encode($results[0]));
        $this->assertSame(0.5, $results[0]->costUsd);
        $this->assertSame(10, $results[0]->durationMs);
    }

    public function testThreeRunsGiveThreeResultsAndFreshWorktrees(): void
    {
        $worktrees = [];
        $agent = $this->agent(function (string $wt) use (&$worktrees): void {
            $this->assertFileDoesNotExist($wt . '/src/Done.php', 'worktrees must not share state');
            $worktrees[] = $wt;
            file_put_contents($wt . '/src/Done.php', "<?php\n");
        });
        $task = $this->task([['type' => 'phpunit', 'command' => 'vendor/bin/phpunit']]);
        $progress = [];

        $results = Evaluation::run($task, 'none', 3, $agent, $this->baseRepo(), null, function ($r) use (&$progress): void {
            $progress[] = $r->run;
        });

        $this->assertCount(3, $results);
        $this->assertSame([1, 2, 3], $progress);
        $this->assertSame([1, 2, 3], array_map(fn($r) => $r->run, $results));
        $this->assertCount(3, array_unique($worktrees));
        foreach ($worktrees as $wt) {
            $this->assertDirectoryDoesNotExist($wt);
        }
    }

    public function testFailingJudgeFailsTheRun(): void
    {
        $task = $this->task([['type' => 'phpunit', 'command' => 'vendor/bin/phpunit']]);

        $results = Evaluation::run($task, 'none', 1, $this->agent(), $this->baseRepo());

        $this->assertFalse($results[0]->passed);
        $this->assertFalse($results[0]->judges[0]->passed);
    }

    public function testKitFilesDoNotCountAsAgentCreatedFiles(): void
    {
        $task = $this->task([['type' => 'no_new_files', 'path' => '.claude']]);
        $agent = $this->agent(function (string $wt): void {
            file_put_contents($wt . '/.claude/created-by-agent.md', 'x');
        });

        $results = Evaluation::run($task, 'cpierce', 1, $agent, $this->baseRepo());

        $this->assertFalse($results[0]->passed);
        $this->assertStringContainsString('created-by-agent.md', $results[0]->judges[0]->detail);
        $this->assertStringNotContainsString('SKILL.md', $results[0]->judges[0]->detail);
    }

    public function testSetupIsCommittedBeforeTheAgentRuns(): void
    {
        $task = $this->task([['type' => 'no_new_files', 'path' => 'src']], true, true);
        $agent = $this->agent(function (string $wt): void {
            $this->assertFileExists($wt . '/src/Setup.php');
        });

        $results = Evaluation::run($task, 'none', 1, $agent, $this->baseRepo());

        $this->assertTrue($results[0]->passed, (string)json_encode($results[0]));
    }

    public function testSelfCheckFailsOnBasePassesOnReference(): void
    {
        $task = $this->task([['type' => 'phpunit', 'command' => 'vendor/bin/phpunit']]);

        $this->assertSame(['base' => true, 'reference' => true], Evaluation::selfCheck($task, $this->baseRepo()));
    }

    public function testSelfCheckDetectsAJudgeThatCannotFailOnBase(): void
    {
        $task = $this->task([['type' => 'glob_present', 'pattern' => 'src/Keep.php']], false);

        $this->assertSame(['base' => false, 'reference' => true], Evaluation::selfCheck($task, $this->baseRepo()));
    }

    public function testSelfCheckAppliesSetupBeforeJudging(): void
    {
        $task = $this->task([['type' => 'glob_present', 'pattern' => 'src/Setup.php']], true, true);

        $this->assertSame(['base' => false, 'reference' => true], Evaluation::selfCheck($task, $this->baseRepo()));
    }

    public function testWorktreeHasItsOwnRealVendor(): void
    {
        $base = $this->baseRepo();
        file_put_contents($base . '/vendor/autoload.php', "<?php\nreturn __DIR__ . '/../src/Keep.php';\n");
        $wt = \CakeKit\Evals\Workspace::createWorktree($base);
        try {
            $this->assertFalse(is_link($wt . '/vendor'));
            $resolved = realpath(require $wt . '/vendor/autoload.php');
            $this->assertStringStartsWith((string)realpath($wt), (string)$resolved);

            file_put_contents($wt . '/vendor/autoload.php', 'changed');
            $this->assertStringContainsString('Keep.php', (string)file_get_contents($base . '/vendor/autoload.php'));
            $this->assertSame('', trim((string)shell_exec('git -C ' . escapeshellarg($wt) . ' status --porcelain')));
        } finally {
            \CakeKit\Evals\Workspace::remove($wt);
        }
        $this->assertDirectoryDoesNotExist($wt);
        $this->assertFileExists($base . '/vendor/bin/phpunit');
    }

    public function testAgentCostIsKeptWhenALaterStepThrows(): void
    {
        $task = $this->task([['type' => 'phpunit', 'command' => 'vendor/bin/phpunit']]);
        $task = new TaskDefinition('demo', '', 'p', null, '/nonexistent/hidden', null, $task->judges);

        $results = Evaluation::run($task, 'none', 1, $this->agent(), $this->baseRepo());

        $this->assertFalse($results[0]->passed);
        $this->assertNotNull($results[0]->error);
        $this->assertSame(0.5, $results[0]->costUsd);
        $this->assertSame(10, $results[0]->durationMs);
    }
}
