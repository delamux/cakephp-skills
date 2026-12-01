<?php
declare(strict_types=1);

namespace CakeKit\Evals;

/**
 * Copies the kit's ArchitectureTest into the worktree (overwriting) and runs it.
 */
final readonly class ArchitectureJudge implements Judge
{
    private const RELATIVE_TEST = 'tests/TestCase/ArchitectureTest.php';

    public function __construct(
        private string $kitRoot,
        private int $timeoutSeconds = 600,
    ) {
    }

    public function judge(string $worktree): JudgeResult
    {
        $source = $this->kitRoot . '/template/' . self::RELATIVE_TEST;
        $target = $worktree . '/' . self::RELATIVE_TEST;
        if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0777, true)) {
            return new JudgeResult('architecture', false, 'cannot create ' . dirname($target));
        }
        if (!copy($source, $target)) {
            return new JudgeResult('architecture', false, 'cannot copy ' . $source);
        }

        $run = CommandRunner::run(
            ['vendor/bin/phpunit', self::RELATIVE_TEST],
            $worktree,
            $this->timeoutSeconds,
        );

        return CommandRunner::toResult('architecture', $run, $this->timeoutSeconds);
    }
}
