<?php
declare(strict_types=1);

namespace CakeKit\Test\Evals;

use CakeKit\Evals\JudgeResult;
use CakeKit\Evals\Report;
use CakeKit\Evals\RunResult;
use PHPUnit\Framework\TestCase;

final class ReportTest extends TestCase
{
    /**
     * @param list<JudgeResult> $judges
     */
    private function makeRun(string $task, int $run, bool $passed, array $judges, int $ms = 1000, ?float $cost = 0.5): RunResult
    {
        return new RunResult($task, 'kit', $run, $passed, $judges, $ms, $cost, null);
    }

    public function testRendersTableForOneTaskThreeRuns(): void
    {
        $ok = new JudgeResult('phpunit', true, '');
        $bad = new JudgeResult('architecture', false, "boom\nline2");
        $md = Report::toMarkdown('kit', '2026-12-01', [
            $this->makeRun('alpha', 1, true, [$ok], 1000, 0.25),
            $this->makeRun('alpha', 2, false, [$ok, $bad], 2000, 0.5),
            $this->makeRun('alpha', 3, false, [$bad], 3000, 0.75),
        ]);

        $this->assertStringContainsString('# Eval report — kit — 2026-12-01', $md);
        $this->assertStringContainsString('| Task | Pass | Consistency | Avg time (s) | Avg cost (USD) | Failed judges |', $md);
        $this->assertStringContainsString('| alpha | 1/3 | 33% | 2.0 | 0.5000 | architecture |', $md);
        $this->assertStringContainsString('boom', $md);
    }

    public function testTwoOfThreeIs67Percent(): void
    {
        $ok = new JudgeResult('phpunit', true, '');
        $bad = new JudgeResult('phpunit', false, 'x');
        $md = Report::toMarkdown('kit', '2026-12-01', [
            $this->makeRun('alpha', 1, true, [$ok]),
            $this->makeRun('alpha', 2, true, [$ok]),
            $this->makeRun('alpha', 3, false, [$bad]),
        ]);
        $this->assertStringContainsString('| alpha | 2/3 | 67% |', $md);
        $this->assertSame(1, substr_count(explode("\n", $md)[4] ?? '', 'phpunit'));
    }

    public function testFailedJudgeTypesListedOncePerTask(): void
    {
        $bad = new JudgeResult('architecture', false, 'x');
        $md = Report::toMarkdown('kit', 'd', [
            $this->makeRun('alpha', 1, false, [$bad]),
            $this->makeRun('alpha', 2, false, [$bad]),
        ]);
        preg_match('/^\| alpha .*$/m', $md, $m);
        $this->assertSame(1, substr_count($m[0], 'architecture'));
    }

    public function testCostIsNaWhenAllNullAndRowsSortedByTask(): void
    {
        $ok = new JudgeResult('phpunit', true, '');
        $md = Report::toMarkdown('kit', 'd', [
            $this->makeRun('zeta', 1, true, [$ok], 1500, null),
            $this->makeRun('alpha', 1, true, [$ok], 1500, null),
        ]);
        $this->assertStringContainsString('| alpha | 1/1 | 100% | 1.5 | n/a | - |', $md);
        $this->assertLessThan(strpos($md, '| zeta'), strpos($md, '| alpha'));
    }

    public function testDetailIsTruncatedTo20Lines(): void
    {
        $detail = implode("\n", array_map(static fn(int $i): string => "line$i", range(1, 30)));
        $md = Report::toMarkdown('kit', 'd', [
            $this->makeRun('alpha', 1, false, [new JudgeResult('phpunit', false, $detail)]),
        ]);
        $this->assertStringContainsString('line20', $md);
        $this->assertStringNotContainsString('line21', $md);
    }

    public function testRunErrorIsShown(): void
    {
        $md = Report::toMarkdown('kit', 'd', [
            new RunResult('alpha', 'kit', 1, false, [], 1000, null, 'claude crashed'),
        ]);
        $this->assertStringContainsString('claude crashed', $md);
        $this->assertStringContainsString('| alpha | 0/1 | 0% |', $md);
    }

    public function testNotesAppearUnderTheTitle(): void
    {
        $md = Report::toMarkdown('kit', '2026-01-01', [], 'Note: be careful.');

        $this->assertStringContainsString("# Eval report — kit — 2026-01-01\n\nNote: be careful.\n\n| Task", $md);
    }
}
