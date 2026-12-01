<?php
declare(strict_types=1);

namespace CakeKit\Evals;

final readonly class AgentRun
{
    public function __construct(
        public int $durationMs,
        public ?float $costUsd,
        public bool $isError,
        public string $rawOutput,
    ) {
    }
}
