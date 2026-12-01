<?php
declare(strict_types=1);

namespace CakeKit\Evals;

final readonly class RunResult
{
    /**
     * @param list<JudgeResult> $judges
     */
    public function __construct(
        public string $task,
        public string $variant,
        public int $run,
        public bool $passed,
        public array $judges,
        public int $durationMs,
        public ?float $costUsd,
        public ?string $error,
    ) {
    }
}
