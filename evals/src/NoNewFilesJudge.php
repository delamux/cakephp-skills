<?php
declare(strict_types=1);

namespace CakeKit\Evals;

/**
 * Fails when git reports added or untracked files under a path, relative to the worktree's HEAD.
 * Modified and deleted files do not count.
 */
final readonly class NoNewFilesJudge implements Judge
{
    public function __construct(
        private string $path,
    ) {
    }

    public function judge(string $worktree): JudgeResult
    {
        $run = CommandRunner::run(
            ['git', 'status', '--porcelain', '-z', '--untracked-files=all', '--', $this->path],
            $worktree,
            60,
        );
        if ($run['timedOut'] || $run['exit'] !== 0) {
            return new JudgeResult('no_new_files', false, 'git status failed: ' . CommandRunner::tail($run['output'], 10));
        }

        $added = [];
        $entries = explode("\0", $run['output']);
        for ($i = 0, $count = count($entries); $i < $count; $i++) {
            $entry = $entries[$i];
            if (strlen($entry) < 4) {
                continue;
            }
            $x = $entry[0];
            $y = $entry[1];
            $file = substr($entry, 3);
            if ($x === 'R' || $x === 'C') {
                $i++; // The next entry is the original path.
            }
            if ($x === '?' || $x === 'A' || $y === 'A' || $x === 'R' || $x === 'C') {
                $added[] = $file;
            }
        }

        if ($added === []) {
            return new JudgeResult('no_new_files', true, '');
        }

        return new JudgeResult('no_new_files', false, 'new files under ' . $this->path . ': ' . implode(', ', $added));
    }
}
