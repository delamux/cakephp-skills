<?php
declare(strict_types=1);

namespace CakeKit\Evals;

/**
 * Strict command-line parsing for evals/bin/run.php. Anything unexpected is an error,
 * because a silently ignored typo would start a paid run with the wrong settings.
 */
final class Options
{
    private const VALUE_OPTIONS = ['variant', 'runs', 'task', 'model'];
    private const FLAGS = ['self-check', 'help'];

    /**
     * @param list<string> $args Arguments without the script name.
     * @return array{variant: ?string, runs: int, task: ?string, model: ?string, selfCheck: bool, help: bool}
     */
    public static function parse(array $args): array
    {
        $values = [];
        $flags = [];
        for ($i = 0, $count = count($args); $i < $count; $i++) {
            $arg = $args[$i];
            if (!str_starts_with($arg, '--')) {
                throw new \InvalidArgumentException("Unexpected argument: $arg");
            }
            $name = substr($arg, 2);
            $inline = null;
            if (str_contains($name, '=')) {
                [$name, $inline] = explode('=', $name, 2);
            }
            if (in_array($name, self::FLAGS, true)) {
                if ($inline !== null) {
                    throw new \InvalidArgumentException("--$name does not take a value");
                }
                $flags[$name] = true;
                continue;
            }
            if (!in_array($name, self::VALUE_OPTIONS, true)) {
                throw new \InvalidArgumentException("Unknown option: --$name");
            }
            if (isset($values[$name])) {
                throw new \InvalidArgumentException("--$name can be given only once");
            }
            if ($inline === null) {
                $next = $args[$i + 1] ?? null;
                if ($next === null || str_starts_with($next, '--')) {
                    throw new \InvalidArgumentException("--$name needs a value");
                }
                $inline = $next;
                $i++;
            }
            if ($inline === '') {
                throw new \InvalidArgumentException("--$name needs a value");
            }
            $values[$name] = $inline;
        }

        $runs = 3;
        if (isset($values['runs'])) {
            if (!ctype_digit($values['runs']) || (int)$values['runs'] < 1) {
                throw new \InvalidArgumentException('--runs must be a whole number of at least 1');
            }
            $runs = (int)$values['runs'];
        }
        $help = isset($flags['help']);
        $selfCheck = isset($flags['self-check']);
        $variant = $values['variant'] ?? null;
        if (!$help && !$selfCheck && ($variant === null || !in_array($variant, VariantInstaller::VARIANTS, true))) {
            throw new \InvalidArgumentException('--variant must be one of: ' . implode(', ', VariantInstaller::VARIANTS));
        }
        if ($variant !== null && !in_array($variant, VariantInstaller::VARIANTS, true)) {
            throw new \InvalidArgumentException('--variant must be one of: ' . implode(', ', VariantInstaller::VARIANTS));
        }

        return [
            'variant' => $variant,
            'runs' => $runs,
            'task' => $values['task'] ?? null,
            'model' => $values['model'] ?? null,
            'selfCheck' => $selfCheck,
            'help' => $help,
        ];
    }
}
