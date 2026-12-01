<?php
declare(strict_types=1);

namespace CakeKit\Evals;

interface Judge
{
    /**
     * @param string $worktree Absolute path of the worktree the agent worked in.
     */
    public function judge(string $worktree): JudgeResult;
}
