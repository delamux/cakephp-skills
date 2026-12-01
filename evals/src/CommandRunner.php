<?php
declare(strict_types=1);

namespace CakeKit\Evals;

/**
 * Runs a process with combined stdout/stderr, a working directory and a wall-clock timeout.
 */
final class CommandRunner
{
    /** Only the tail of the output is ever used, so older output is dropped. */
    private const MAX_BUFFER = 65536;

    /**
     * @param list<string> $argv
     * @return array{exit: int, output: string, timedOut: bool}
     */
    public static function run(array $argv, string $cwd, int $timeoutSeconds): array
    {
        $process = proc_open($argv, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, $cwd);
        if (!is_resource($process)) {
            throw new \RuntimeException('Cannot start ' . implode(' ', $argv));
        }
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);

        $output = '';
        $timedOut = false;
        $deadline = microtime(true) + $timeoutSeconds;
        while (true) {
            $chunk = fread($pipes[1], 8192);
            if ($chunk !== false && $chunk !== '') {
                $output .= $chunk;
                if (strlen($output) > self::MAX_BUFFER * 2) {
                    $output = substr($output, -self::MAX_BUFFER);
                }
            } elseif (feof($pipes[1])) {
                break;
            }
            if (microtime(true) >= $deadline) {
                $timedOut = true;
                proc_terminate($process, 9);
                break;
            }
            if ($chunk === false || $chunk === '') {
                $read = [$pipes[1]];
                $write = null;
                $except = null;
                stream_select($read, $write, $except, 0, 100000);
            }
        }
        if (strlen($output) > self::MAX_BUFFER) {
            $output = substr($output, -self::MAX_BUFFER);
        }
        fclose($pipes[1]);
        $exit = proc_close($process);

        return ['exit' => $exit, 'output' => $output, 'timedOut' => $timedOut];
    }

    /**
     * Builds a failure/success result from a finished command.
     *
     * @param array{exit: int, output: string, timedOut: bool} $run
     */
    public static function toResult(string $type, array $run, int $timeoutSeconds): JudgeResult
    {
        if ($run['timedOut']) {
            return new JudgeResult($type, false, "timed out after {$timeoutSeconds}s");
        }
        if ($run['exit'] === 0) {
            return new JudgeResult($type, true, '');
        }

        return new JudgeResult($type, false, self::tail($run['output'], 40));
    }

    public static function tail(string $text, int $lines): string
    {
        $all = explode("\n", rtrim($text, "\n"));

        return implode("\n", array_slice($all, -$lines));
    }
}
