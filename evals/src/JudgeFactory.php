<?php
declare(strict_types=1);

namespace CakeKit\Evals;

final class JudgeFactory
{
    /**
     * @param array<string, mixed> $definition One entry of the task's `judge` list.
     */
    public static function create(array $definition, string $kitRoot): Judge
    {
        $type = $definition['type'] ?? null;
        if (!is_string($type) || $type === '') {
            throw new \InvalidArgumentException('Judge definition needs a "type"');
        }
        $timeout = isset($definition['timeout']) ? (int)$definition['timeout'] : 600;

        return match ($type) {
            'phpunit' => new PhpunitJudge(self::string($definition, 'command', $type), $timeout),
            'architecture' => new ArchitectureJudge($kitRoot, $timeout),
            'grep_absent' => self::grepAbsent($definition),
            'no_new_files' => new NoNewFilesJudge(self::string($definition, 'path', $type)),
            'glob_present' => new GlobPresentJudge(self::string($definition, 'pattern', $type)),
            default => throw new \InvalidArgumentException("Unknown judge type \"$type\""),
        };
    }

    /**
     * @param array<string, mixed> $definition
     */
    private static function grepAbsent(array $definition): GrepAbsentJudge
    {
        $pattern = self::string($definition, 'pattern', 'grep_absent');
        $paths = $definition['paths'] ?? null;
        if (!is_array($paths) || $paths === [] || array_filter($paths, 'is_string') !== $paths) {
            throw new \InvalidArgumentException('Judge "grep_absent" needs a non-empty "paths" list of strings');
        }
        if (@preg_match(GrepAbsentJudge::compile($pattern), '') === false) {
            throw new \InvalidArgumentException("Judge \"grep_absent\" has an invalid pattern: $pattern");
        }

        return new GrepAbsentJudge($pattern, array_values($paths));
    }

    /**
     * @param array<string, mixed> $definition
     */
    private static function string(array $definition, string $key, string $type): string
    {
        $value = $definition[$key] ?? null;
        if (!is_string($value) || $value === '') {
            throw new \InvalidArgumentException("Judge \"$type\" needs a non-empty \"$key\"");
        }

        return $value;
    }
}
