<?php
declare(strict_types=1);

namespace CakeKit\Test\Support;

/**
 * Builds throwaway project trees on disk for tests and removes them afterwards.
 */
final class TempProject
{
    /** @var list<string> */
    private static array $roots = [];

    /**
     * @param array<string, string> $files Relative path => contents.
     * @return string Absolute path of the created root.
     */
    public static function create(array $files): string
    {
        $root = sys_get_temp_dir() . '/cake-kit-' . bin2hex(random_bytes(8));
        mkdir($root, 0777, true);
        self::$roots[] = $root;

        foreach ($files as $relative => $contents) {
            $path = $root . '/' . ltrim($relative, '/');
            if (!is_dir(dirname($path))) {
                mkdir(dirname($path), 0777, true);
            }
            file_put_contents($path, $contents);
        }

        return $root;
    }

    public static function cleanup(): void
    {
        foreach (self::$roots as $root) {
            self::remove($root);
        }
        self::$roots = [];
    }

    private static function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            unlink($path);

            return;
        }
        if (!is_dir($path)) {
            return;
        }
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                self::remove($path . '/' . $entry);
            }
        }
        rmdir($path);
    }
}
