<?php
declare(strict_types=1);

namespace CakeKit\Evals;

/**
 * Runs the Claude Code CLI headlessly inside a worktree.
 *
 * The run is isolated from the developer's user-level config: only project and local
 * settings are read, and only the MCP servers named by --mcp-config are started.
 */
final class ClaudeCliRunner implements AgentRunner
{
    private const MAX_STDOUT = 5 * 1024 * 1024;

    /** Permission rules, comma-separated, passed as ONE argument after --allowedTools. */
    public const ALLOWED_TOOLS = 'Read,Edit,Write,Glob,Grep,Bash(vendor/bin/*),Bash(bin/cake *),Bash(composer *)';

    /**
     * @param bool $useProjectMcp Use the worktree's .mcp.json when it exists (kit variants); otherwise no MCP servers.
     */
    public function __construct(
        private readonly string $binary = 'claude',
        private readonly ?string $model = null,
        private readonly int $timeoutSeconds = 1800,
        private readonly bool $useProjectMcp = false,
    ) {
    }

    public function run(string $worktree, string $prompt): AgentRun
    {
        $mcpConfig = $worktree . '/.mcp.json';
        $emptyConfig = null;
        if (!$this->useProjectMcp || !is_file($mcpConfig)) {
            $emptyConfig = (string)tempnam(sys_get_temp_dir(), 'cake-skills-evals-mcp-');
            file_put_contents($emptyConfig, '{"mcpServers":{}}');
            $mcpConfig = $emptyConfig;
        }

        $argv = [
            $this->binary, '-p', $prompt,
            '--output-format', 'json',
            '--permission-mode', 'acceptEdits',
            '--allowedTools', self::ALLOWED_TOOLS,
            '--setting-sources', 'project,local',
            '--strict-mcp-config',
            '--mcp-config', $mcpConfig,
        ];
        if ($this->model !== null) {
            array_push($argv, '--model', $this->model);
        }

        $started = microtime(true);
        try {
            $run = self::execute($argv, $worktree, $this->timeoutSeconds);
        } finally {
            if ($emptyConfig !== null && is_file($emptyConfig)) {
                unlink($emptyConfig);
            }
        }
        $wallMs = (int)round((microtime(true) - $started) * 1000);

        if ($run['timedOut']) {
            return new AgentRun($wallMs, null, true, $run['stdout'] . $run['stderr']);
        }

        $parsed = self::parse($run['stdout'], $wallMs);

        // Keep stderr next to stdout for diagnosis, but it never takes part in parsing.
        return $run['stderr'] === ''
            ? $parsed
            : new AgentRun($parsed->durationMs, $parsed->costUsd, $parsed->isError, $parsed->rawOutput . "\n--- stderr ---\n" . $run['stderr']);
    }

    /**
     * Runs the CLI with stdout and stderr kept apart. stdout is kept whole (up to a cap) because it
     * is one JSON document; only the tail of stderr is kept.
     *
     * @param list<string> $argv
     * @return array{stdout: string, stderr: string, timedOut: bool}
     */
    private static function execute(array $argv, string $cwd, int $timeoutSeconds): array
    {
        $process = proc_open($argv, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd);
        if (!is_resource($process)) {
            throw new \RuntimeException('Cannot start ' . $argv[0]);
        }
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $stdout = '';
        $stderr = '';
        $timedOut = false;
        $deadline = microtime(true) + $timeoutSeconds;
        $open = [1 => $pipes[1], 2 => $pipes[2]];
        while ($open !== []) {
            $read = array_values($open);
            $write = null;
            $except = null;
            stream_select($read, $write, $except, 0, 100000);
            foreach ($open as $id => $pipe) {
                $chunk = fread($pipe, 65536);
                if ($chunk !== false && $chunk !== '') {
                    if ($id === 1 && strlen($stdout) < self::MAX_STDOUT) {
                        $stdout .= $chunk;
                    } elseif ($id === 2) {
                        $stderr = substr($stderr . $chunk, -65536);
                    }
                } elseif (feof($pipe)) {
                    fclose($pipe);
                    unset($open[$id]);
                }
            }
            if ($open !== [] && microtime(true) >= $deadline) {
                $timedOut = true;
                proc_terminate($process, 9);
                break;
            }
        }
        foreach ($open as $pipe) {
            fclose($pipe);
        }
        proc_close($process);

        return ['stdout' => $stdout, 'stderr' => $stderr, 'timedOut' => $timedOut];
    }

    public static function parse(string $output, int $wallMs): AgentRun
    {
        $data = json_decode(trim($output), true);
        if (is_array($data) && array_is_list($data)) {
            // Some versions emit a list of events; the result is the last entry of type "result".
            $events = array_filter($data, static fn($e): bool => is_array($e) && ($e['type'] ?? null) === 'result');
            $data = $events === [] ? null : end($events);
        }
        if (!is_array($data) || !array_key_exists('is_error', $data)) {
            return new AgentRun($wallMs, null, true, $output);
        }

        $cost = $data['total_cost_usd'] ?? null;
        $duration = $data['duration_ms'] ?? null;

        return new AgentRun(
            is_int($duration) || is_float($duration) ? (int)$duration : $wallMs,
            is_int($cost) || is_float($cost) ? (float)$cost : null,
            (bool)$data['is_error'],
            $output,
        );
    }
}
