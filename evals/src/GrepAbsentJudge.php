<?php
declare(strict_types=1);

namespace CakeKit\Evals;

/**
 * Fails when a PCRE pattern matches any line under the given paths.
 */
final readonly class GrepAbsentJudge implements Judge
{
    private const SKIPPED_DIRS = ['vendor', 'tmp', '.git'];

    /**
     * @param list<string> $paths Files or directories relative to the worktree.
     */
    public function __construct(
        private string $pattern,
        private array $paths,
    ) {
    }

    public static function compile(string $pattern): string
    {
        return '~' . preg_replace('/(?<!\\\\)~/', '\~', $pattern) . '~';
    }

    public function judge(string $worktree): JudgeResult
    {
        $regex = self::compile($this->pattern);
        $matches = [];
        foreach ($this->paths as $path) {
            foreach ($this->files($worktree, $path) as $file) {
                $lines = file($worktree . '/' . $file, FILE_IGNORE_NEW_LINES);
                if ($lines === false) {
                    continue;
                }
                foreach ($lines as $index => $line) {
                    $found = preg_match($regex, $line);
                    if ($found === false) {
                        return new JudgeResult('grep_absent', false, 'regex error: ' . preg_last_error_msg() . ' in ' . $file);
                    }
                    if ($found === 1) {
                        $matches[] = $file . ':' . ($index + 1);
                    }
                }
            }
        }

        if ($matches === []) {
            return new JudgeResult('grep_absent', true, '');
        }

        return new JudgeResult('grep_absent', false, 'pattern ' . $this->pattern . ' found at ' . implode(', ', $matches));
    }

    /**
     * @return list<string> Paths relative to the worktree.
     */
    private function files(string $worktree, string $path): array
    {
        $path = trim($path, '/');
        $absolute = $worktree . '/' . $path;
        if (is_file($absolute)) {
            return [$path];
        }
        if (!is_dir($absolute)) {
            return [];
        }
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($absolute, \FilesystemIterator::SKIP_DOTS),
            static fn(\SplFileInfo $item): bool => !($item->isDir() && in_array($item->getFilename(), self::SKIPPED_DIRS, true)),
        ));
        foreach ($iterator as $item) {
            if ($item->isFile()) {
                $files[] = substr($item->getPathname(), strlen($worktree) + 1);
            }
        }
        $files = array_values(array_filter(
            $files,
            static fn(string $file): bool => array_intersect(explode('/', $file), self::SKIPPED_DIRS) === [],
        ));
        sort($files);

        return $files;
    }
}
