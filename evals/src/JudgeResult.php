<?php
declare(strict_types=1);

namespace CakeKit\Evals;

final readonly class JudgeResult
{
    public function __construct(
        public string $type,
        public bool $passed,
        public string $detail,
    ) {
    }
}
