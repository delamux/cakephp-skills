<?php
declare(strict_types=1);

namespace CakeKit\Test\Hooks;

use CakeKit\Test\Support\TempProject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BlockServiceHookTest extends TestCase
{
    protected function tearDown(): void
    {
        TempProject::cleanup();
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function paths(): array
    {
        return [
            'service folder' => ['src/Service/Foo.php', 2],
            'Service suffix' => ['src/Model/OrderTotalsService.php', 2],
            'path with spaces' => ['src/My Folder/BarService.php', 2],
            'entity named Service' => ['src/Model/Entity/Service.php', 0],
            'ServicesTable' => ['src/Model/Table/ServicesTable.php', 0],
            'test file' => ['tests/TestCase/FooServiceTest.php', 0],
        ];
    }

    #[DataProvider('paths')]
    public function testPaths(string $relative, int $expected): void
    {
        $result = $this->write('/' . $relative);
        $this->assertSame($expected, $result['exit'], $result['stderr']);
        if ($expected === 2) {
            $this->assertStringContainsString('src/Domain', $result['stderr']);
            $this->assertStringContainsString('src/UseCase', $result['stderr']);
            $this->assertStringContainsString('Table', $result['stderr']);
            $this->assertStringContainsString('cakephp-mvc', $result['stderr']);
        }
    }

    public function testEditingExistingLegacyServiceIsAllowed(): void
    {
        $dir = TempProject::create(['src/Service/LegacyFoo.php' => "<?php\n"]);
        $result = HookRunner::run(
            HookRunner::hook('block-service.sh'),
            $dir,
            ['tool_name' => 'Edit', 'tool_input' => ['file_path' => $dir . '/src/Service/LegacyFoo.php']],
        );
        $this->assertSame(0, $result['exit'], $result['stderr']);
    }

    public function testCreatingNewServiceMessageSaysCreating(): void
    {
        $result = $this->write('/src/Service/NewFoo.php');
        $this->assertSame(2, $result['exit']);
        $this->assertStringContainsString('Creating a *Service class is not allowed', $result['stderr']);
    }

    public function testPathOutsideProjectIsAllowed(): void
    {
        $result = $this->write(null, '/tmp/elsewhere/src/Service/X.php');
        $this->assertSame(0, $result['exit']);
    }

    /**
     * macOS: /tmp and /var are symlinks to /private/..., so the project dir and the file
     * path can reach the hook in different spellings of the same place.
     *
     * @return array<string, array{bool}>
     */
    public static function symlinkSides(): array
    {
        return ['project dir via symlink' => [true], 'file path via symlink' => [false]];
    }

    #[DataProvider('symlinkSides')]
    public function testSymlinkedSpellingOfProjectStillBlocks(bool $projectViaLink): void
    {
        $real = TempProject::create(['src/.keep' => '']);
        $link = $real . '-link';
        symlink($real, $link);
        try {
            [$projectDir, $fileRoot] = $projectViaLink ? [$link, $real] : [$real, $link];
            $result = HookRunner::run(
                HookRunner::hook('block-service.sh'),
                $projectDir,
                ['tool_name' => 'Write', 'tool_input' => ['file_path' => $fileRoot . '/src/Service/Foo.php']],
            );
            $this->assertSame(2, $result['exit'], $result['stderr']);
        } finally {
            unlink($link);
        }
    }

    public function testMissingFilePathIsAllowed(): void
    {
        $dir = TempProject::create([]);
        $result = HookRunner::run(HookRunner::hook('block-service.sh'), $dir, ['tool_name' => 'Write']);
        $this->assertSame(0, $result['exit']);
    }

    public function testPhpFallbackBlocksToo(): void
    {
        $result = $this->write('/src/Service/Foo.php', null, ['KIT_JSON_TOOL' => 'php']);
        $this->assertSame(2, $result['exit']);
    }

    public function testNoJsonToolMeansAllow(): void
    {
        $result = $this->write('/src/Service/Foo.php', null, ['KIT_JSON_TOOL' => 'none']);
        $this->assertSame(0, $result['exit']);
    }

    /**
     * @param array<string, string> $env
     * @return array{exit: int, stdout: string, stderr: string}
     */
    private function write(?string $relative, ?string $absolute = null, array $env = []): array
    {
        $dir = TempProject::create([]);
        $file = $absolute ?? $dir . $relative;

        return HookRunner::run(
            HookRunner::hook('block-service.sh'),
            $dir,
            ['tool_name' => 'Write', 'tool_input' => ['file_path' => $file]],
            $env,
        );
    }
}
