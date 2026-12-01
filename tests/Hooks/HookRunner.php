<?php
declare(strict_types=1);

namespace CakeKit\Test\Hooks;

/**
 * Runs a hook script the way Claude Code does: JSON on stdin, project dir in env and cwd.
 */
final class HookRunner
{
    /**
     * @param array<string, mixed> $input
     * @param array<string, string> $env Extra environment variables.
     * @return array{exit: int, stdout: string, stderr: string}
     */
    public static function run(string $script, string $projectDir, array $input, array $env = []): array
    {
        $environment = array_merge(
            ['PATH' => (string)getenv('PATH'), 'HOME' => (string)getenv('HOME')],
            $env,
            ['CLAUDE_PROJECT_DIR' => $projectDir],
        );
        $process = proc_open(
            ['bash', $script],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $projectDir,
            $environment,
        );
        if (!is_resource($process)) {
            throw new \RuntimeException('Cannot start ' . $script);
        }
        fwrite($pipes[0], (string)json_encode($input));
        fclose($pipes[0]);
        $stdout = (string)stream_get_contents($pipes[1]);
        $stderr = (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return ['exit' => proc_close($process), 'stdout' => $stdout, 'stderr' => $stderr];
    }

    public static function hook(string $name): string
    {
        return dirname(__DIR__, 2) . '/template/.claude/hooks/' . $name;
    }
}
