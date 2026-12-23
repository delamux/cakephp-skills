<?php
declare(strict_types=1);

namespace CakeKit\Test\Install;

use CakeKit\Test\Support\TempProject;
use PHPUnit\Framework\TestCase;

final class InstallScriptTest extends TestCase
{
    private const COMPOSER = '{"require": {"cakephp/cakephp": "^5.4"}}';

    private string $kit;

    /** @var list<string> */
    private array $extraDirs = [];

    protected function setUp(): void
    {
        $this->kit = dirname(__DIR__, 2);
    }

    protected function tearDown(): void
    {
        TempProject::cleanup();
        foreach ($this->extraDirs as $dir) {
            $this->rrmdir($dir);
        }
    }

    public function testRejectsNonCake5Projects(): void
    {
        $v4 = TempProject::create(['composer.json' => '{"require": {"cakephp/cakephp": "^4.5"}}']);
        $result = $this->install($v4);
        $this->assertSame(1, $result['exit']);
        $this->assertFileDoesNotExist($v4 . '/CLAUDE.md');
        $this->assertDirectoryDoesNotExist($v4 . '/.claude');

        $none = TempProject::create(['README.md' => 'x']);
        $result = $this->install($none);
        $this->assertSame(1, $result['exit']);
        $this->assertFileDoesNotExist($none . '/CLAUDE.md');
        $this->assertDirectoryDoesNotExist($none . '/.claude');
    }

    public function testAcceptsCake5Constraints(): void
    {
        foreach (['^5.4', '5.4.*', '~5.0', '>=5.3', 'v5.1.0', '5.*'] as $constraint) {
            $project = TempProject::create([
                'composer.json' => json_encode(['require' => ['cakephp/cakephp' => $constraint]]),
            ]);
            $result = $this->install($project, [], $this->bin(null));
            $this->assertSame(0, $result['exit'], $constraint . ': ' . $result['stderr']);
        }
    }

    public function testCopiesTemplateIntoFreshProject(): void
    {
        $project = $this->project();
        $result = $this->install($project, [], $this->bin('ok'));

        $this->assertSame(0, $result['exit'], $result['stderr']);
        foreach (['code-reviewer', 'architecture-reviewer', 'tests-reviewer'] as $agent) {
            $this->assertFileExists($project . "/.claude/agents/$agent.md");
        }
        $this->assertFileExists($project . '/.claude/skills/guidelines/cakephp-mvc/SKILL.md');
        $this->assertFileExists($project . '/.claude/settings.json');
        $this->assertFileExists($project . '/tests/TestCase/ArchitectureTest.php');
        $this->assertFileEquals($this->kit . '/template/CLAUDE.md.dist', $project . '/CLAUDE.md');
        $this->assertFileEquals($this->kit . '/template/.mcp.json.dist', $project . '/.mcp.json');
        $this->assertFileDoesNotExist($project . '/CLAUDE.md.dist');
        $this->assertFileEquals($this->kit . '/template/openspec/config.yaml', $project . '/openspec/config.yaml');
        $this->assertFileDoesNotExist($project . '/openspec/config.yaml.dist');
        $this->assertStringContainsString('Next steps:', $result['stdout']);
        $this->assertStringContainsString(
            'On an existing app, run `vendor/bin/phpunit tests/TestCase/ArchitectureTest.php` once and list each current violator in `ArchitectureTest::ALLOWED` with a reason before your first session.',
            (string)preg_replace('/\s+/', ' ', $result['stdout']),
        );
    }

    public function testHooksStayExecutable(): void
    {
        $project = $this->project();
        $this->install($project, [], $this->bin(null));

        $hooks = glob($project . '/.claude/hooks/*.sh') ?: [];
        $this->assertNotEmpty($hooks);
        foreach ($hooks as $hook) {
            $this->assertTrue(is_executable($hook), $hook . ' must be executable');
        }
    }

    public function testRunsOpenspecInitWithProjectScope(): void
    {
        $bin = $this->bin('ok');
        $this->install($this->project(), [], $bin);

        $log = (string)file_get_contents($bin . '/openspec.log');
        $this->assertStringContainsString('init --scope project --tools claude', $log);
        $this->assertSame(1, substr_count($log, 'init'));
    }

    public function testRetriesWithoutScopeOnOldCli(): void
    {
        $bin = $this->bin('old');
        $project = $this->project();
        $result = $this->install($project, [], $bin);

        $this->assertSame(0, $result['exit'], $result['stderr']);
        $lines = array_values(array_filter(explode("\n", (string)file_get_contents($bin . '/openspec.log'))));
        $this->assertSame(['init --scope project --tools claude', 'init --tools claude'], $lines);
        $this->assertFileEquals($this->kit . '/template/openspec/config.yaml', $project . '/openspec/config.yaml');
    }

    public function testOtherOpenspecFailuresWarnAndContinue(): void
    {
        $bin = $this->bin('broken');
        $project = $this->project();
        $result = $this->install($project, [], $bin);

        $this->assertSame(0, $result['exit']);
        $this->assertStringContainsString('Warning: openspec init failed', $result['stderr']);
        $this->assertSame(1, substr_count((string)file_get_contents($bin . '/openspec.log'), 'init'));
        $this->assertFileExists($project . '/CLAUDE.md');
    }

    public function testWarnsWhenOpenspecMissing(): void
    {
        $project = $this->project();
        $result = $this->install($project, [], $this->bin(null));

        $this->assertSame(0, $result['exit']);
        $this->assertStringContainsString('openspec CLI not found', $result['stdout']);
        $this->assertStringContainsString('re-run install.sh', $result['stdout']);
        $this->assertStringNotContainsString('init --tools claude', $result['stdout']);
        $this->assertFileEquals($this->kit . '/template/openspec/config.yaml', $project . '/openspec/config.yaml');
    }

    public function testNeverOverwritesExistingFiles(): void
    {
        $existing = [
            'CLAUDE.md' => 'mine claude',
            '.mcp.json' => 'mine mcp',
            '.claude/settings.json' => 'mine settings',
            'openspec/config.yaml' => 'mine config',
            '.claude/agents/code-reviewer.md' => 'mine reviewer',
        ];
        $project = $this->project($existing);
        $result = $this->install($project, [], $this->bin('ok'));

        $this->assertSame(0, $result['exit'], $result['stderr']);
        foreach ($existing as $path => $contents) {
            $this->assertSame($contents, file_get_contents($project . '/' . $path), $path);
        }
        $this->assertFileEquals($this->kit . '/template/CLAUDE.md.dist', $project . '/CLAUDE.md.dist');
        $this->assertFileEquals($this->kit . '/template/.mcp.json.dist', $project . '/.mcp.json.dist');
        $this->assertFileEquals($this->kit . '/template/.claude/settings.json', $project . '/.claude/settings.json.dist');
        $this->assertFileEquals($this->kit . '/template/openspec/config.yaml', $project . '/openspec/config.yaml.dist');
        $this->assertFileDoesNotExist($project . '/.claude/agents/code-reviewer.md.dist');

        $skipped = $this->section($result['stdout'], 'Skipped (already exist):');
        $this->assertStringContainsString('.claude/agents/code-reviewer.md', $skipped);
        $this->assertStringContainsString('Written as .dist (merge by hand):', $result['stdout']);
    }

    public function testSecondRunChangesNothing(): void
    {
        $project = $this->project();
        $bin = $this->bin('ok');
        $this->install($project, [], $bin);
        $before = $this->snapshot($project);

        $result = $this->install($project, [], $bin);

        $this->assertSame(0, $result['exit'], $result['stderr']);
        $after = $this->snapshot($project);
        $originals = array_filter(
            $after,
            static fn(string $path): bool => !str_ends_with($path, '.dist'),
            ARRAY_FILTER_USE_KEY,
        );
        foreach ($originals as $path => $hash) {
            $this->assertSame($before[$path], $hash, $path);
        }
        $this->assertSame([], array_diff_key($originals, $before));
        $this->assertStringContainsString('Copied: 0 file(s)', $result['stdout']);
        $this->assertStringContainsString('.claude/agents/code-reviewer.md', $this->section($result['stdout'], 'Skipped (already exist):'));
    }

    public function testForceOverwrites(): void
    {
        $project = $this->project(['.claude/agents/code-reviewer.md' => 'mine', 'CLAUDE.md' => 'mine']);
        $result = $this->install($project, ['--force'], $this->bin('ok'));

        $this->assertSame(0, $result['exit'], $result['stderr']);
        $this->assertFileEquals(
            $this->kit . '/template/.claude/agents/code-reviewer.md',
            $project . '/.claude/agents/code-reviewer.md',
        );
        $this->assertFileEquals($this->kit . '/template/CLAUDE.md.dist', $project . '/CLAUDE.md');
        $this->assertFileDoesNotExist($project . '/CLAUDE.md.dist');
    }

    public function testFlagMayComeBeforePath(): void
    {
        $project = $this->project(['.claude/agents/code-reviewer.md' => 'mine']);
        $result = $this->exec(['--force', $project], $this->bin(null));

        $this->assertSame(0, $result['exit'], $result['stderr']);
        $this->assertNotSame('mine', file_get_contents($project . '/.claude/agents/code-reviewer.md'));
    }

    public function testNeverTouchesComposerJson(): void
    {
        $project = $this->project();
        $result = $this->install($project, [], $this->bin('ok'));

        $this->assertSame(self::COMPOSER, file_get_contents($project . '/composer.json'));
        $this->assertStringContainsString('phpstan/phpstan', $result['stdout']);
        $this->assertStringContainsString('cakedc/cakephp-phpstan', $result['stdout']);
        $this->assertStringContainsString('@stan', $result['stdout']);
        $this->assertStringContainsString('CMD_PREFIX', $result['stdout']);
    }

    public function testExportedCdpathDoesNotBreakInstall(): void
    {
        $project = $this->project();
        // A relative project path makes `cd` print the resolved path when CDPATH matches.
        $result = $this->exec([basename($project)], $this->bin(null), ['CDPATH' => sys_get_temp_dir()]);

        $this->assertSame(0, $result['exit'], $result['stderr']);
        $this->assertFileExists($project . '/CLAUDE.md');
        $this->assertStringNotContainsString('Copied: 0 file(s)', $result['stdout']);
    }

    public function testInstallerInvokedThroughSymlinkStillFindsTemplate(): void
    {
        $bin = $this->bin(null);
        symlink($this->kit . '/install.sh', $bin . '/install.sh');
        $project = $this->project();
        $result = $this->exec([$project], $bin, [], $bin . '/install.sh');

        $this->assertSame(0, $result['exit'], $result['stderr']);
        $this->assertFileExists($project . '/CLAUDE.md');
    }

    public function testSecondRunOnFreshProjectWritesNoDistFiles(): void
    {
        $project = $this->project();
        $bin = $this->bin('ok');
        $this->install($project, [], $bin);
        $before = $this->snapshot($project);

        $result = $this->install($project, [], $bin);

        $this->assertSame(0, $result['exit'], $result['stderr']);
        $this->assertSame($before, $this->snapshot($project));
        $this->assertStringNotContainsString('Written as .dist', $result['stdout']);
    }

    public function testDanglingSymlinkTargetIsNotWrittenThrough(): void
    {
        $outside = sys_get_temp_dir() . '/cake-kit-outside-' . bin2hex(random_bytes(6));
        $project = $this->project();
        symlink($outside, $project . '/CLAUDE.md');
        $result = $this->install($project, [], $this->bin(null));

        $this->assertSame(0, $result['exit'], $result['stderr']);
        $this->assertFileDoesNotExist($outside);
        $this->assertFileEquals($this->kit . '/template/CLAUDE.md.dist', $project . '/CLAUDE.md.dist');
    }

    public function testDanglingConfigYamlSymlinkIsNotWrittenThrough(): void
    {
        foreach ([null, 'ok'] as $mode) {
            $outside = sys_get_temp_dir() . '/cake-kit-outside-' . bin2hex(random_bytes(6));
            $project = $this->project();
            mkdir($project . '/openspec');
            symlink($outside, $project . '/openspec/config.yaml');
            $result = $this->install($project, [], $this->bin($mode));

            $label = $mode ?? 'no openspec';
            $this->assertSame(0, $result['exit'], $label . ': ' . $result['stderr']);
            $this->assertFileDoesNotExist($outside, $label);
            $this->assertTrue(is_link($project . '/openspec/config.yaml'), $label);
            $this->assertFileEquals(
                $this->kit . '/template/openspec/config.yaml',
                $project . '/openspec/config.yaml.dist',
                $label,
            );
        }
    }

    public function testSymlinkedDistIsNeverWrittenThrough(): void
    {
        $project = $this->project(['CLAUDE.md' => 'mine', 'notes.md' => 'my notes']);
        symlink($project . '/notes.md', $project . '/CLAUDE.md.dist');
        $result = $this->install($project, [], $this->bin(null));

        $this->assertSame(0, $result['exit'], $result['stderr']);
        $this->assertSame('my notes', file_get_contents($project . '/notes.md'));
        $this->assertStringContainsString('CLAUDE.md.dist', $this->section($result['stdout'], 'Skipped (already exist):'));
    }

    public function testSkipsJunkFilesInTemplate(): void
    {
        $kit = sys_get_temp_dir() . '/cake-kit-copy-' . bin2hex(random_bytes(6));
        $this->extraDirs[] = $kit;
        mkdir($kit);
        exec('cp -R ' . escapeshellarg($this->kit . '/template') . ' ' . escapeshellarg($kit . '/template') . ' 2>&1', $out, $code);
        $this->assertSame(0, $code, implode("\n", $out));
        copy($this->kit . '/install.sh', $kit . '/install.sh');
        file_put_contents($kit . '/template/.DS_Store', 'junk');
        file_put_contents($kit . '/template/.claude/skills/.DS_Store', 'junk');
        $project = $this->project();

        $result = $this->exec([$project], $this->bin(null), [], $kit . '/install.sh');

        $this->assertSame(0, $result['exit'], $result['stderr']);
        $this->assertFileExists($project . '/.claude/skills/guidelines/cakephp-mvc/SKILL.md');
        $this->assertFileDoesNotExist($project . '/.DS_Store');
        $this->assertFileDoesNotExist($project . '/.claude/skills/.DS_Store');
    }

    public function testInstallerSeesOnlyTheTestBinAndSystemDirs(): void
    {
        // A global npm openspec can live next to the php binary: that dir must not be on PATH.
        $bin = $this->bin(null);
        $probe = TempProject::create(['probe.sh' => "echo \"\$PATH\"\ncommand -v php\n"]) . '/probe.sh';

        $result = $this->exec([], $bin, [], $probe);

        $this->assertSame([$bin . ':/usr/bin:/bin', $bin . '/php'], explode("\n", trim($result['stdout'])));
    }

    public function testDetectsCakeFromComposerJsonEvenWhenPhpIsBroken(): void
    {
        // The check reads composer.json only: a php that cannot start must not matter.
        $bin = $this->bin(null);
        unlink($bin . '/php');
        file_put_contents($bin . '/php', "#!/usr/bin/env bash\necho 'php: cannot start' >&2\nexit 127\n");
        chmod($bin . '/php', 0755);
        $project = TempProject::create(['composer.json' => '{"require": {"cakephp/cakephp": "5.4.*"}}']);

        $result = $this->exec([$project], $bin);

        $this->assertSame(0, $result['exit'], $result['stderr']);
        $this->assertFileExists($project . '/CLAUDE.md');
    }

    public function testHelpExitsZero(): void
    {
        $result = $this->exec(['--help'], $this->bin(null));
        $this->assertSame(0, $result['exit']);
        $this->assertStringContainsString('Usage: install.sh', $result['stdout']);
    }

    /**
     * @param array<string, string> $extra
     */
    private function project(array $extra = []): string
    {
        return TempProject::create(['composer.json' => self::COMPOSER] + $extra);
    }

    /**
     * Builds a PATH dir holding a php symlink. $mode: null = no openspec; ok = fake that generates
     * config.yaml; old = rejects --scope; broken = always fails with another error.
     */
    private function bin(?string $mode): string
    {
        $dir = sys_get_temp_dir() . '/cake-kit-bin-' . bin2hex(random_bytes(6));
        mkdir($dir, 0777, true);
        $this->extraDirs[] = $dir;
        symlink(PHP_BINARY, $dir . '/php');
        if ($mode === null) {
            return $dir;
        }
        $script = <<<'SH'
#!/usr/bin/env bash
echo "$*" >> "$(dirname "$0")/openspec.log"
case "$FAKE_MODE" in
  broken) echo "error: something exploded" >&2; exit 1 ;;
  old) case "$*" in *--scope*) echo "error: unknown option '--scope'" >&2; exit 1 ;; esac ;;
esac
mkdir -p openspec
[ -e openspec/config.yaml ] || [ -L openspec/config.yaml ] || echo "schema: spec-driven" > openspec/config.yaml
SH;
        $script = str_replace('$FAKE_MODE', $mode, $script);
        file_put_contents($dir . '/openspec', $script);
        chmod($dir . '/openspec', 0755);

        return $dir;
    }

    /**
     * @param list<string> $flags
     * @return array{exit: int, stdout: string, stderr: string}
     */
    private function install(string $project, array $flags = [], ?string $bin = null): array
    {
        return $this->exec(array_merge([$project], $flags), $bin ?? $this->bin(null));
    }

    /**
     * @param list<string> $args
     * @param array<string, string> $env
     * @return array{exit: int, stdout: string, stderr: string}
     */
    private function exec(array $args, string $bin, array $env = [], ?string $script = null): array
    {
        // Only the test bin (fakes + a php symlink) and system dirs: a real openspec must not leak in.
        $path = $bin . ':/usr/bin:/bin';
        $process = proc_open(
            array_merge(['bash', $script ?? $this->kit . '/install.sh'], $args),
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            sys_get_temp_dir(),
            array_merge(['PATH' => $path, 'HOME' => (string)getenv('HOME')], $env),
        );
        if (!is_resource($process)) {
            throw new \RuntimeException('Cannot start install.sh');
        }
        fclose($pipes[0]);
        $stdout = (string)stream_get_contents($pipes[1]);
        $stderr = (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return ['exit' => proc_close($process), 'stdout' => $stdout, 'stderr' => $stderr];
    }

    private function section(string $stdout, string $heading): string
    {
        $pos = strpos($stdout, $heading);
        $this->assertNotFalse($pos, 'Missing section: ' . $heading);
        $rest = substr($stdout, $pos + strlen($heading));
        $end = strpos($rest, "\n\n");

        return $end === false ? $rest : substr($rest, 0, $end);
    }

    /**
     * @return array<string, string>
     */
    private function snapshot(string $root): array
    {
        $files = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $files[substr($file->getPathname(), strlen($root) + 1)] = md5_file($file->getPathname()) . fileperms($file->getPathname());
        }

        return $files;
    }

    private function rrmdir(string $dir): void
    {
        foreach (scandir($dir) ?: [] as $e) {
            if ($e !== '.' && $e !== '..') {
                is_dir("$dir/$e") ? $this->rrmdir("$dir/$e") : unlink("$dir/$e");
            }
        }
        rmdir($dir);
    }
}
