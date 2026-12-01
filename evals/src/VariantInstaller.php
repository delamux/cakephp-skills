<?php
declare(strict_types=1);

namespace CakeKit\Evals;

/**
 * Puts one of the compared setups (none, cpierce, kit, kit-no-hooks) into a worktree.
 */
final class VariantInstaller
{
    public const VARIANTS = ['none', 'cpierce', 'kit', 'kit-no-hooks'];

    public static function install(string $variant, string $worktree, string $kitRoot): void
    {
        match ($variant) {
            'none' => null,
            'cpierce' => self::installCpierce($worktree, $kitRoot),
            'kit' => self::installKit($worktree, $kitRoot),
            'kit-no-hooks' => self::installKitNoHooks($worktree, $kitRoot),
            default => throw new \InvalidArgumentException(
                "Unknown variant \"$variant\" (expected one of: " . implode(', ', self::VARIANTS) . ')',
            ),
        };
    }

    private static function installCpierce(string $worktree, string $kitRoot): void
    {
        $source = $kitRoot . '/evals/variants/cpierce/cakephp.md';
        if (!is_file($source)) {
            throw new \RuntimeException("Missing $source");
        }
        $target = $worktree . '/.claude/skills/cakephp';
        if (!is_dir($target) && !@mkdir($target, 0777, true)) {
            throw new \RuntimeException("Cannot create $target");
        }
        if (!@copy($source, $target . '/SKILL.md')) {
            throw new \RuntimeException("Cannot copy $source into $target");
        }
    }

    private static function installKit(string $worktree, string $kitRoot): void
    {
        $previousPath = getenv('PATH');
        putenv('PATH=' . self::pathWithoutOpenspec());
        try {
            $run = CommandRunner::run(['bash', $kitRoot . '/install.sh', $worktree], $worktree, 300);
        } finally {
            putenv($previousPath === false ? 'PATH' : 'PATH=' . $previousPath);
        }
        if ($run['timedOut'] || $run['exit'] !== 0) {
            throw new \RuntimeException('install.sh failed: ' . CommandRunner::tail($run['output'], 10));
        }
    }

    private static function installKitNoHooks(string $worktree, string $kitRoot): void
    {
        self::installKit($worktree, $kitRoot);

        $file = $worktree . '/.claude/settings.json';
        $settings = json_decode((string)file_get_contents($file), true);
        if (!is_array($settings)) {
            throw new \RuntimeException("Cannot parse $file");
        }
        unset($settings['hooks']);
        file_put_contents($file, json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    }

    /**
     * A PATH with php, git, bash and the core utilities but no `openspec`, so install.sh
     * does not run `openspec init` inside the eval worktree.
     */
    private static function pathWithoutOpenspec(): string
    {
        $dirs = [];
        foreach (['php', 'git', 'bash'] as $tool) {
            $found = self::which($tool);
            if ($found !== null) {
                $dirs[] = dirname($found);
            }
        }
        array_push($dirs, '/usr/bin', '/bin');

        $clean = [];
        foreach (array_unique($dirs) as $dir) {
            if (is_dir($dir) && !file_exists($dir . '/openspec')) {
                $clean[] = $dir;
            }
        }

        return implode(PATH_SEPARATOR, $clean);
    }

    private static function which(string $tool): ?string
    {
        foreach (explode(PATH_SEPARATOR, (string)getenv('PATH')) as $dir) {
            if ($dir !== '' && is_file($dir . '/' . $tool) && is_executable($dir . '/' . $tool)) {
                return $dir . '/' . $tool;
            }
        }

        return null;
    }
}
