<?php
declare(strict_types=1);

use CakeKit\Evals\ClaudeCliRunner;
use CakeKit\Evals\Evaluation;
use CakeKit\Evals\Options;
use CakeKit\Evals\Report;
use CakeKit\Evals\RunResult;
use CakeKit\Evals\TaskDefinition;
use CakeKit\Evals\VariantInstaller;

$kit = dirname(__DIR__, 2);
if (!is_file($kit . '/vendor/autoload.php')) {
    fwrite(STDERR, "Run `composer install` in $kit first.\n");
    exit(2);
}
require $kit . '/vendor/autoload.php';

const USAGE = <<<'TXT'
Usage:
  evals/run.sh --variant none|cpierce|kit|kit-no-hooks [--runs 3] [--task <name>] [--model <m>]
  evals/run.sh --self-check [--task <name>]

Runs the tasks in evals/tasks/ against a variant and writes evals/results/<date>-<variant>.md.
Every run calls Claude and costs money: tasks x runs x variants adds up quickly.
--self-check runs no agent: each task's judges must fail on the plain base and pass on its reference solution.
TXT;

try {
    $opts = Options::parse(array_slice($argv, 1));
} catch (\InvalidArgumentException $e) {
    fwrite(STDERR, $e->getMessage() . "\n\n" . USAGE . "\n");
    exit(2);
}
if ($opts['help'] || $argc === 1) {
    echo USAGE . "\n";
    exit(0);
}

$selfCheck = $opts['selfCheck'];
$variant = (string)$opts['variant'];
$runs = $opts['runs'];

$tasks = [];
$files = array_merge(glob($kit . '/evals/tasks/*.yaml') ?: [], glob($kit . '/evals/tasks/*.yml') ?: []);
sort($files);
foreach ($files as $file) {
    $task = TaskDefinition::fromFile($file);
    if ($opts['task'] === null || $opts['task'] === $task->name) {
        $tasks[] = $task;
    }
}
if ($tasks === []) {
    fwrite(STDERR, $opts['task'] !== null ? "No task named \"{$opts['task']}\" in evals/tasks\n" : "No tasks found in evals/tasks\n");
    exit(1);
}

// The last stdout line of prepare.sh is the base repo path; its progress goes to stderr.
$process = proc_open([$kit . '/evals/fixture/prepare.sh'], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => STDERR], $pipes);
if (!is_resource($process)) {
    fwrite(STDERR, "Cannot start evals/fixture/prepare.sh\n");
    exit(1);
}
$prepared = (string)stream_get_contents($pipes[1]);
fclose($pipes[1]);
if (proc_close($process) !== 0) {
    fwrite(STDERR, "evals/fixture/prepare.sh failed\n");
    exit(1);
}
$lines = array_values(array_filter(array_map('trim', explode("\n", $prepared)), static fn(string $l): bool => $l !== ''));
$baseRepo = (string)end($lines);
if (!is_dir($baseRepo . '/.git')) {
    fwrite(STDERR, "prepare.sh did not print a base repository path (got \"$baseRepo\")\n");
    exit(1);
}

if ($selfCheck) {
    $mismatch = false;
    foreach ($tasks as $task) {
        $check = Evaluation::selfCheck($task, $baseRepo, $kit);
        $ok = $check['base'] && $check['reference'];
        $mismatch = $mismatch || !$ok;
        echo sprintf(
            "%s: base %s, reference %s\n",
            $task->name,
            $check['base'] ? 'FAIL ok' : 'PASS MISMATCH',
            $check['reference'] ? 'PASS ok' : 'FAIL MISMATCH',
        );
    }
    exit($mismatch ? 1 : 0);
}

$agent = new ClaudeCliRunner('claude', $opts['model'], 1800, in_array($variant, ['kit', 'kit-no-hooks'], true));

$date = date('Y-m-d');
$dir = $kit . '/evals/results';
if (!is_dir($dir) && !mkdir($dir, 0777, true)) {
    fwrite(STDERR, "Cannot create $dir\n");
    exit(1);
}
$path = "$dir/$date-$variant.md";
for ($n = 2; file_exists($path); $n++) {
    $path = "$dir/$date-$variant-$n.md";
}
$notes = "Note: kit and cpierce variants may pre-approve extra tools through skills' allowed-tools; run paid evals in a disposable environment.";

// The report is rewritten after every run, so an interruption keeps the completed runs.
$all = [];
$write = static function () use (&$all, $path, $variant, $date, $notes): void {
    if (file_put_contents($path, Report::toMarkdown($variant, $date, $all, $notes)) === false) {
        fwrite(STDERR, "Cannot write $path\n");
        exit(1);
    }
};
foreach ($tasks as $task) {
    $progress = static function (RunResult $r) use ($runs, &$all, $write): void {
        $all[] = $r;
        $write();
        fwrite(STDERR, sprintf(
            "[%s] %s run %d/%d: %s (%.1fs%s)\n",
            $r->variant,
            $r->task,
            $r->run,
            $runs,
            $r->passed ? 'PASS' : 'FAIL',
            $r->durationMs / 1000,
            $r->costUsd === null ? '' : sprintf(', $%.4f', $r->costUsd),
        ));
    };
    Evaluation::run($task, $variant, $runs, $agent, $baseRepo, $kit, $progress);
}

echo "Report written to $path\n";
exit(0);
