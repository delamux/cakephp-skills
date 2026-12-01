<?php
declare(strict_types=1);

namespace CakeKit\Evals;

final class Report
{
    private const MAX_DETAIL_LINES = 20;

    /**
     * @param list<RunResult> $results
     */
    public static function toMarkdown(string $variant, string $date, array $results, ?string $notes = null): string
    {
        $byTask = [];
        foreach ($results as $result) {
            $byTask[$result->task][] = $result;
        }
        ksort($byTask);

        $lines = [
            "# Eval report — $variant — $date",
            '',
        ];
        if ($notes !== null) {
            $lines[] = $notes;
            $lines[] = '';
        }
        $lines = [
            ...$lines,
            '| Task | Pass | Consistency | Avg time (s) | Avg cost (USD) | Failed judges |',
            '|---|---|---|---|---|---|',
        ];
        foreach ($byTask as $task => $runs) {
            $lines[] = self::row((string)$task, $runs);
        }

        $details = self::details($byTask);
        if ($details !== []) {
            $lines[] = '';
            $lines[] = '## Failures';
            array_push($lines, ...$details);
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * @param list<RunResult> $runs
     */
    private static function row(string $task, array $runs): string
    {
        $total = count($runs);
        $passed = count(array_filter($runs, static fn(RunResult $r): bool => $r->passed));
        $seconds = array_sum(array_map(static fn(RunResult $r): int => $r->durationMs, $runs)) / $total / 1000;
        $costs = array_filter(array_map(static fn(RunResult $r): ?float => $r->costUsd, $runs), static fn($c): bool => $c !== null);
        $cost = $costs === [] ? 'n/a' : number_format(array_sum($costs) / count($costs), 4, '.', '');

        $failed = [];
        foreach ($runs as $run) {
            foreach ($run->judges as $judge) {
                if (!$judge->passed) {
                    $failed[$judge->type] = true;
                }
            }
        }
        $failedTypes = $failed === [] ? '-' : implode(', ', array_keys($failed));

        return sprintf(
            '| %s | %d/%d | %d%% | %s | %s | %s |',
            $task,
            $passed,
            $total,
            (int)round(100 * $passed / $total),
            number_format($seconds, 1, '.', ''),
            $cost,
            $failedTypes,
        );
    }

    /**
     * @param array<string, list<RunResult>> $byTask
     * @return list<string>
     */
    private static function details(array $byTask): array
    {
        $lines = [];
        foreach ($byTask as $task => $runs) {
            foreach ($runs as $run) {
                $failedJudges = array_filter($run->judges, static fn(JudgeResult $j): bool => !$j->passed);
                if ($run->error === null && $failedJudges === []) {
                    continue;
                }
                $lines[] = '';
                $lines[] = "### $task — run {$run->run}";
                if ($run->error !== null) {
                    $lines[] = '';
                    $lines[] = "Error: {$run->error}";
                }
                foreach ($failedJudges as $judge) {
                    $detail = implode("\n", array_slice(explode("\n", $judge->detail), 0, self::MAX_DETAIL_LINES));
                    $lines[] = '';
                    $lines[] = "**{$judge->type}**";
                    $lines[] = '';
                    $lines[] = '```';
                    $lines[] = $detail;
                    $lines[] = '```';
                }
            }
        }

        return $lines;
    }
}
