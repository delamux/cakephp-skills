<?php
declare(strict_types=1);

namespace CakeKit\Evals;

/**
 * Runs a shell command inside the worktree; passes on exit code 0.
 */
final readonly class PhpunitJudge implements Judge
{
    public function __construct(
        private string $command,
        private int $timeoutSeconds = 600,
    ) {
    }

    public function judge(string $worktree): JudgeResult
    {
        $run = CommandRunner::run(['/bin/sh', '-c', $this->command], $worktree, $this->timeoutSeconds);

        return CommandRunner::toResult('phpunit', $run, $this->timeoutSeconds);
    }
}
