<?php
declare(strict_types=1);

namespace CakeKit\Evals;

/**
 * Runs a task against a variant (agent runs) or checks that its judges can tell the
 * plain base from a reference solution (self-check, no agent).
 */
final class Evaluation
{
    /**
     * @param (callable(RunResult): void)|null $progress Called after each run.
     * @return list<RunResult>
     */
    public static function run(
        TaskDefinition $task,
        string $variant,
        int $runs,
        AgentRunner $agent,
        string $baseRepo,
        ?string $kitRoot = null,
        ?callable $progress = null,
    ): array {
        $kitRoot ??= dirname(__DIR__, 2);
        $results = [];
        for ($run = 1; $run <= $runs; $run++) {
            $result = self::singleRun($task, $variant, $run, $agent, $baseRepo, $kitRoot);
            $results[] = $result;
            if ($progress !== null) {
                $progress($result);
            }
        }

        return $results;
    }

    /**
     * @return array{base: bool, reference: bool}
     */
    public static function selfCheck(TaskDefinition $task, string $baseRepo, ?string $kitRoot = null): array
    {
        $kitRoot ??= dirname(__DIR__, 2);

        $base = self::withWorktree($baseRepo, function (string $wt) use ($task, $kitRoot): bool {
            self::applySetup($task, $wt);
            self::copyIfSet($task->hiddenDir, $wt);

            return in_array(false, self::passed(self::judge($task, $wt, $kitRoot)), true);
        });
        $reference = self::withWorktree($baseRepo, function (string $wt) use ($task, $kitRoot): bool {
            self::applySetup($task, $wt);
            self::copyIfSet($task->hiddenDir, $wt);
            self::copyIfSet($task->referenceDir, $wt);

            return !in_array(false, self::passed(self::judge($task, $wt, $kitRoot)), true);
        });

        return ['base' => $base, 'reference' => $reference];
    }

    private static function singleRun(
        TaskDefinition $task,
        string $variant,
        int $run,
        AgentRunner $agent,
        string $baseRepo,
        string $kitRoot,
    ): RunResult {
        $started = microtime(true);
        $worktree = null;
        $agentRun = null;
        try {
            $worktree = Workspace::createWorktree($baseRepo);
            self::applySetup($task, $worktree);
            VariantInstaller::install($variant, $worktree, $kitRoot);
            // Kit files must not count as files the agent created.
            Workspace::commitAll($worktree, "variant $variant");

            $agentRun = $agent->run($worktree, $task->prompt);

            // Hidden tests arrive only after the agent is done.
            self::copyIfSet($task->hiddenDir, $worktree);
            $judges = self::judge($task, $worktree, $kitRoot);
            $error = $agentRun->isError ? 'agent run reported an error: ' . self::excerpt($agentRun->rawOutput) : null;

            return new RunResult(
                $task->name,
                $variant,
                $run,
                $error === null && !in_array(false, self::passed($judges), true),
                $judges,
                $agentRun->durationMs,
                $agentRun->costUsd,
                $error,
            );
        } catch (\Throwable $e) {
            return new RunResult(
                $task->name,
                $variant,
                $run,
                false,
                [],
                $agentRun?->durationMs ?? (int)round((microtime(true) - $started) * 1000),
                $agentRun?->costUsd,
                $e->getMessage(),
            );
        } finally {
            if ($worktree !== null) {
                try {
                    Workspace::remove($worktree);
                } catch (\Throwable $e) {
                    fwrite(STDERR, 'warning: could not remove worktree ' . $worktree . ': ' . $e->getMessage() . "\n");
                }
            }
        }
    }

    /**
     * @template T
     * @param callable(string): T $callback
     * @return T
     */
    private static function withWorktree(string $baseRepo, callable $callback): mixed
    {
        $worktree = Workspace::createWorktree($baseRepo);
        try {
            return $callback($worktree);
        } finally {
            Workspace::remove($worktree);
        }
    }

    private static function applySetup(TaskDefinition $task, string $worktree): void
    {
        if ($task->setupDir === null) {
            return;
        }
        Workspace::copyOver($task->setupDir, $worktree);
        Workspace::commitAll($worktree, 'task setup');
    }

    private static function copyIfSet(?string $dir, string $worktree): void
    {
        if ($dir !== null) {
            Workspace::copyOver($dir, $worktree);
        }
    }

    /**
     * @return list<JudgeResult>
     */
    private static function judge(TaskDefinition $task, string $worktree, string $kitRoot): array
    {
        $results = [];
        foreach ($task->judges as $definition) {
            $results[] = JudgeFactory::create($definition, $kitRoot)->judge($worktree);
        }

        return $results;
    }

    /**
     * @param list<JudgeResult> $results
     * @return list<bool>
     */
    private static function passed(array $results): array
    {
        return array_map(static fn(JudgeResult $r): bool => $r->passed, $results);
    }

    private static function excerpt(string $text): string
    {
        $text = trim($text);

        return strlen($text) > 500 ? '...' . substr($text, -500) : $text;
    }
}
