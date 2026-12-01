<?php
declare(strict_types=1);

namespace CakeKit\Test\Architecture;

use App\Test\TestCase\ArchitectureTest;
use CakeKit\Test\Support\TempProject;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class NoServiceRuleTest extends TestCase
{
    protected function tearDown(): void
    {
        TempProject::cleanup();
    }

    public function testFlagsServiceFolder(): void
    {
        $root = TempProject::create(['src/Service/Foo.php' => "<?php\nnamespace App\\Service;\nclass Foo {}\n"]);

        $v = ArchitectureTest::findViolations('no-service', $root);

        self::assertCount(1, $v);
        self::assertSame('no-service', $v[0]['rule']);
        self::assertSame('src/Service/Foo.php', $v[0]['file']);
    }

    public function testFlagsServiceSuffixFileAndClass(): void
    {
        $root = TempProject::create([
            'src/Model/OrderTotalsService.php' => "<?php\nnamespace App\\Model;\n\nclass OrderTotalsService\n{\n}\n",
        ]);

        $v = ArchitectureTest::findViolations('no-service', $root);

        self::assertCount(1, $v);
        self::assertSame('src/Model/OrderTotalsService.php', $v[0]['file']);
        self::assertSame(4, $v[0]['line']);
    }

    public function testFlagsServiceClassInOtherFile(): void
    {
        $root = TempProject::create(['src/Model/Helpers.php' => "<?php\ninterface PaymentService {}\n"]);

        $v = ArchitectureTest::findViolations('no-service', $root);

        self::assertCount(1, $v);
        self::assertSame(2, $v[0]['line']);
    }

    public function testAllowsDomainConceptNamedService(): void
    {
        $root = TempProject::create([
            'src/Model/Entity/Service.php' => "<?php\nnamespace App\\Model\\Entity;\nclass Service extends Entity {}\n",
            'src/Model/Table/ServicesTable.php' => "<?php\nnamespace App\\Model\\Table;\nclass ServicesTable extends Table {}\n",
        ]);

        self::assertSame([], ArchitectureTest::findViolations('no-service', $root));
    }

    public function testIgnoresOutsideSrc(): void
    {
        $root = TempProject::create([
            'tests/TestCase/FooServiceTest.php' => "<?php\nclass FooServiceTest {}\n",
            'vendor/x/FooService.php' => "<?php\nclass FooService {}\n",
        ]);

        self::assertSame([], ArchitectureTest::findViolations('no-service', $root));
    }

    public function testAllowedListSkipsFile(): void
    {
        $root = TempProject::create(['src/Service/Legacy.php' => "<?php\nclass Legacy {}\n"]);

        $v = ArchitectureTest::findViolations('no-service', $root, ['src/Service/Legacy.php' => 'legacy']);

        self::assertSame([], $v);
    }

    public function testMissingSrcReturnsEmpty(): void
    {
        self::assertSame([], ArchitectureTest::findViolations('no-service', TempProject::create([])));
    }

    public function testUnknownRuleThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ArchitectureTest::findViolations('nope', TempProject::create([]));
    }

    public function testFormatViolations(): void
    {
        $out = ArchitectureTest::formatViolations([
            ['rule' => 'no-service', 'file' => 'src/A.php', 'line' => 3, 'message' => 'msg'],
        ]);

        self::assertSame(
            "[no-service] src/A.php:3 — msg\n"
            . 'See .claude/skills/guidelines/cakephp-mvc/SKILL.md ("Where does it go?").',
            $out,
        );
    }
}
