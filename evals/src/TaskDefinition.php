<?php
declare(strict_types=1);

namespace CakeKit\Evals;

use Symfony\Component\Yaml\Yaml;

final readonly class TaskDefinition
{
    /**
     * @param list<array<string, mixed>> $judges
     */
    public function __construct(
        public string $name,
        public string $description,
        public string $prompt,
        public ?string $setupDir,
        public ?string $hiddenDir,
        public ?string $referenceDir,
        public array $judges,
    ) {
    }

    public static function fromFile(string $yamlPath): self
    {
        if (!is_file($yamlPath)) {
            throw new \InvalidArgumentException("Task file not found: $yamlPath");
        }
        $data = Yaml::parseFile($yamlPath);
        if (!is_array($data)) {
            throw new \InvalidArgumentException("Task file is not a mapping: $yamlPath");
        }

        $name = self::requiredString($data, 'name', $yamlPath);
        $prompt = self::requiredString($data, 'prompt', $yamlPath);
        $judges = $data['judge'] ?? null;
        if (!is_array($judges) || $judges === []) {
            throw new \InvalidArgumentException("Task \"$name\" needs a non-empty \"judge\" list ($yamlPath)");
        }
        foreach ($judges as $judge) {
            if (!is_array($judge)) {
                throw new \InvalidArgumentException("Task \"$name\" has a judge entry that is not a mapping ($yamlPath)");
            }
        }

        $base = dirname($yamlPath);
        if (!str_starts_with($base, '/')) {
            $base = rtrim((string)getcwd(), '/') . '/' . $base;
        }

        return new self(
            $name,
            (string)($data['description'] ?? ''),
            $prompt,
            self::directory($data, 'setup', $base, $name),
            self::directory($data, 'hidden', $base, $name),
            self::directory($data, 'reference', $base, $name),
            array_values($judges),
        );
    }

    /**
     * @param array<mixed> $data
     */
    private static function requiredString(array $data, string $key, string $yamlPath): string
    {
        $value = $data[$key] ?? null;
        if (!is_string($value) || trim($value) === '') {
            throw new \InvalidArgumentException("Task file needs a non-empty \"$key\": $yamlPath");
        }

        return $value;
    }

    /**
     * @param array<mixed> $data
     */
    private static function directory(array $data, string $key, string $base, string $name): ?string
    {
        if (!isset($data[$key])) {
            return null;
        }
        $path = $base . '/' . trim((string)$data[$key], '/');
        if (!is_dir($path)) {
            throw new \InvalidArgumentException("Task \"$name\": \"$key\" directory does not exist: $path");
        }

        return $path;
    }
}
