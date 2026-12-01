<?php
declare(strict_types=1);

namespace CakeKit\Evals;

interface AgentRunner
{
    /**
     * Lets the agent work on the prompt inside the worktree and reports how it went.
     */
    public function run(string $worktree, string $prompt): AgentRun;
}
