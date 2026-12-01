<?php
declare(strict_types=1);

namespace CakeKit\Evals;

/**
 * Passes when at least one file matches the glob; `**` matches across directories.
 */
final readonly class GlobPresentJudge implements Judge
{
    public function __construct(
        private string $pattern,
    ) {
    }

    public function judge(string $worktree): JudgeResult
    {
        $regex = self::toRegex($this->pattern);
        $iterator = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($worktree, \FilesystemIterator::SKIP_DOTS),
            static fn(\SplFileInfo $item): bool => $item->getFilename() !== '.git',
        ));
        foreach ($iterator as $item) {
            if ($item->isFile() && preg_match($regex, substr($item->getPathname(), strlen($worktree) + 1)) === 1) {
                return new JudgeResult('glob_present', true, '');
            }
        }

        return new JudgeResult('glob_present', false, 'no file matches ' . $this->pattern);
    }

    public static function toRegex(string $glob): string
    {
        $regex = '';
        $length = strlen($glob);
        for ($i = 0; $i < $length; $i++) {
            $char = $glob[$i];
            if ($char === '*') {
                if (($glob[$i + 1] ?? '') === '*') {
                    $i++;
                    if (($glob[$i + 1] ?? '') === '/') {
                        $i++;
                        $regex .= '(?:.*/)?';
                    } else {
                        $regex .= '.*';
                    }
                } else {
                    $regex .= '[^/]*';
                }
            } elseif ($char === '?') {
                $regex .= '[^/]';
            } else {
                $regex .= preg_quote($char, '~');
            }
        }

        return '~^' . $regex . '$~';
    }
}
