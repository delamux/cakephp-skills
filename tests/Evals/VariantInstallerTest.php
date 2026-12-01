<?php
declare(strict_types=1);

namespace CakeKit\Test\Evals;

use CakeKit\Evals\VariantInstaller;
use CakeKit\Test\Support\TempProject;
use PHPUnit\Framework\TestCase;

final class VariantInstallerTest extends TestCase
{
    protected function tearDown(): void
    {
        TempProject::cleanup();
    }

    private function kitRoot(): string
    {
        return dirname(__DIR__, 2);
    }

    private function project(): string
    {
        return TempProject::create(['composer.json' => '{"require":{"cakephp/cakephp":"^5.0"}}', 'config/app.php' => "<?php\nreturn [];\n"]);
    }

    public function testNoneInstallsNothing(): void
    {
        $dir = $this->project();

        VariantInstaller::install('none', $dir, $this->kitRoot());

        $this->assertDirectoryDoesNotExist($dir . '/.claude');
        $this->assertFileDoesNotExist($dir . '/CLAUDE.md');
    }

    public function testCpierceInstallsSingleSkill(): void
    {
        $dir = $this->project();

        VariantInstaller::install('cpierce', $dir, $this->kitRoot());

        $this->assertFileEquals(
            $this->kitRoot() . '/evals/variants/cpierce/cakephp.md',
            $dir . '/.claude/skills/cakephp/SKILL.md',
        );
        $this->assertFileDoesNotExist($dir . '/.claude/settings.json');
    }

    public function testKitInstallsSettingsWithHooks(): void
    {
        $dir = $this->project();

        VariantInstaller::install('kit', $dir, $this->kitRoot());

        $this->assertFileExists($dir . '/CLAUDE.md');
        $this->assertFileExists($dir . '/tests/TestCase/ArchitectureTest.php');
        $settings = json_decode((string)file_get_contents($dir . '/.claude/settings.json'), true);
        $this->assertArrayHasKey('hooks', $settings);
        $this->assertDirectoryDoesNotExist($dir . '/openspec/changes', 'openspec init must not run');
    }

    public function testKitNoHooksRemovesOnlyTheHooksKey(): void
    {
        $dir = $this->project();

        VariantInstaller::install('kit-no-hooks', $dir, $this->kitRoot());

        $settings = json_decode((string)file_get_contents($dir . '/.claude/settings.json'), true);
        $this->assertArrayNotHasKey('hooks', $settings);
        $this->assertArrayHasKey('permissions', $settings);
        $this->assertFileExists($dir . '/.claude/skills');
    }

    public function testUnknownVariantIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        VariantInstaller::install('bogus', $this->project(), $this->kitRoot());
    }

    public function testCpierceFailsLoudlyWhenTargetCannotBeCreated(): void
    {
        $dir = $this->project();
        file_put_contents($dir . '/.claude', 'a file where a directory is needed');

        $this->expectException(\RuntimeException::class);

        VariantInstaller::install('cpierce', $dir, $this->kitRoot());
    }

    public function testCpierceLicenseAndHeader(): void
    {
        $dir = $this->kitRoot() . '/evals/variants/cpierce';
        $this->assertStringContainsString('Permission is hereby granted', (string)file_get_contents($dir . '/LICENSE'));
        $this->assertStringContainsString('LICENSE', (string)file_get_contents($dir . '/cakephp.md'));
    }
}
