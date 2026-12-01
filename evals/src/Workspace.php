<?php
declare(strict_types=1);

namespace CakeKit\Evals;

/**
 * Disposable git worktrees of the cached base app.
 */
final class Workspace
{
    private const PREFIX = 'cake-skills-evals-wt-';

    /**
     * Creates a detached worktree at the `base` tag. vendor/ is a real copy of the base's
     * vendor/ (a symlink would make Composer's autoloader resolve to the base's src/) and
     * tmp/ is fresh (seeded with the base's SQLite files); both stay untracked (skeleton .gitignore).
     */
    public static function createWorktree(string $baseRepo): string
    {
        $dir = sys_get_temp_dir() . '/' . self::PREFIX . bin2hex(random_bytes(6));
        mkdir($dir, 0777, true);

        self::git($baseRepo, ['worktree', 'add', '--detach', $dir, 'base']);

        if (is_dir($baseRepo . '/vendor')) {
            self::copyVendor($baseRepo . '/vendor', $dir . '/vendor');
        }
        foreach (['cache', 'sessions', 'tests'] as $sub) {
            mkdir($dir . '/tmp/' . $sub, 0777, true);
        }
        foreach (glob($baseRepo . '/tmp/*.sqlite') ?: [] as $db) {
            copy($db, $dir . '/tmp/' . basename($db));
        }

        return $dir;
    }

    /**
     * Copy-on-write clone where the filesystem supports it, else a plain copy.
     */
    private static function copyVendor(string $source, string $target): void
    {
        $attempts = [
            ['cp', '-cR', $source, $target],
            ['cp', '-R', '--reflink=auto', $source, $target],
            ['cp', '-R', $source, $target],
        ];
        $last = '';
        foreach ($attempts as $argv) {
            $run = CommandRunner::run($argv, dirname($target), 600);
            if (!$run['timedOut'] && $run['exit'] === 0) {
                return;
            }
            $last = $run['output'];
            if (is_dir($target)) {
                // Only ever our own half-copied target inside the fresh worktree.
                CommandRunner::run(['rm', '-rf', $target], dirname($target), 120);
            }
        }

        throw new \RuntimeException('Cannot copy vendor/: ' . CommandRunner::tail($last, 5));
    }

    public static function remove(string $worktree): void
    {
        $common = trim(self::git($worktree, ['rev-parse', '--path-format=absolute', '--git-common-dir']));
        $baseRepo = dirname($common);
        self::git($baseRepo, ['worktree', 'remove', '--force', $worktree]);
        self::git($baseRepo, ['worktree', 'prune']);
        // git leaves nothing behind, but never delete anything we did not create.
        if (is_dir($worktree) && str_starts_with(basename($worktree), self::PREFIX) && (scandir($worktree) ?: []) === ['.', '..']) {
            rmdir($worktree);
        }
    }

    /**
     * @param list<string> $args
     */
    public static function git(string $dir, array $args): string
    {
        $run = CommandRunner::run(array_merge(['git', '-C', $dir], $args), $dir, 120);
        if ($run['exit'] !== 0) {
            throw new \RuntimeException('git ' . implode(' ', $args) . ' failed: ' . CommandRunner::tail($run['output'], 10));
        }

        return $run['output'];
    }

    /**
     * Copies the contents of $source over $destination.
     */
    public static function copyOver(string $source, string $destination): void
    {
        $run = CommandRunner::run(['cp', '-R', rtrim($source, '/') . '/.', $destination], $destination, 120);
        if ($run['exit'] !== 0) {
            throw new \RuntimeException("Cannot copy $source: " . CommandRunner::tail($run['output'], 5));
        }
    }

    public static function commitAll(string $worktree, string $message): void
    {
        self::git($worktree, ['add', '-A']);
        self::git($worktree, [
            '-c', 'user.name=Eval Harness', '-c', 'user.email=eval-harness@example.invalid',
            '-c', 'commit.gpgsign=false',
            'commit', '--no-verify', '--allow-empty', '-q', '-m', $message,
        ]);
    }
}
