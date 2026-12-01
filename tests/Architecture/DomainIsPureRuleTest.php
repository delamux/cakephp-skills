<?php
declare(strict_types=1);

namespace CakeKit\Test\Architecture;

use App\Test\TestCase\ArchitectureTest;
use CakeKit\Test\Support\TempProject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DomainIsPureRuleTest extends TestCase
{
    protected function tearDown(): void
    {
        TempProject::cleanup();
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function impureProvider(): array
    {
        return [
            'ORM import' => ["use Cake\\ORM\\Table;\n", 3],
            'http type hint' => ["function f(\\Cake\\Http\\ServerRequest \$r) {}\n", 3],
            'table registry' => ["\$t = TableRegistry::getTableLocator();\n", 3],
            'fetchTable' => ["\$t = \$this->fetchTable('Orders');\n", 3],
            'save' => ["\$this->repo->save(\$order);\n", 3],
            'delete' => ["\$repo?->delete(\$order);\n", 3],
        ];
    }

    #[DataProvider('impureProvider')]
    public function testFlags(string $code, int $line): void
    {
        $root = TempProject::create(['src/Domain/Pricing.php' => "<?php\nnamespace App\\Domain;\n" . $code]);

        $v = ArchitectureTest::findViolations('domain-is-pure', $root);

        self::assertCount(1, $v);
        self::assertSame('domain-is-pure', $v[0]['rule']);
        self::assertSame('src/Domain/Pricing.php', $v[0]['file']);
        self::assertSame($line, $v[0]['line']);
    }

    public function testOneViolationPerLineListsEveryName(): void
    {
        $root = TempProject::create([
            'src/Domain/A.php' => "<?php\nnamespace App\\Domain;\n\$this->fetchTable('X')->save(\$e);\n",
        ]);

        $v = ArchitectureTest::findViolations('domain-is-pure', $root);

        self::assertCount(1, $v);
        self::assertStringContainsString('fetchTable(), save()', $v[0]['message']);
    }

    public function testMultipleBannedImportsOnOneLineYieldOneViolation(): void
    {
        $root = TempProject::create([
            'src/Domain/A.php' => "<?php\nuse Cake\\ORM\\Table, Cake\\Http\\Response;\n",
            'src/Domain/B.php' => "<?php\nuse Cake\\ORM\\{Table, Query};\n",
        ]);

        $v = ArchitectureTest::findViolations('domain-is-pure', $root);

        self::assertCount(2, $v);
        self::assertStringContainsString('Cake\\ORM\\Table, Cake\\Http\\Response', $v[0]['message']);
    }

    public function testViolationsAreSortedByFileThenLine(): void
    {
        $root = TempProject::create([
            'src/Domain/B.php' => "<?php\n\$a->save(1);\n",
            'src/Domain/A.php' => "<?php\n\$a->save(1);\n\n\$a->delete(2);\n",
        ]);

        $v = ArchitectureTest::findViolations('domain-is-pure', $root);

        self::assertSame(
            [['src/Domain/A.php', 2], ['src/Domain/A.php', 4], ['src/Domain/B.php', 2]],
            array_map(static fn (array $x): array => [$x['file'], $x['line']], $v),
        );
    }

    public function testAllowsEntitiesAndDateTime(): void
    {
        $root = TempProject::create([
            'src/Domain/Pricing.php' => <<<'PHP'
<?php
namespace App\Domain;

use App\Model\Entity\Order;
use Cake\I18n\DateTime;

final class Pricing
{
    public function total(Order $order, DateTime $at): float
    {
        // $this->save($x) in a comment and 'fetchTable' in a string are ignored
        return $order->total * 1.2;
    }
}
PHP,
        ]);

        self::assertSame([], ArchitectureTest::findViolations('domain-is-pure', $root));
    }

    public function testIgnoresCodeOutsideDomain(): void
    {
        $root = TempProject::create(['src/Model/Table/OrdersTable.php' => "<?php\nuse Cake\\ORM\\Table;\n"]);

        self::assertSame([], ArchitectureTest::findViolations('domain-is-pure', $root));
    }

    public function testMissingDomainReturnsEmpty(): void
    {
        self::assertSame([], ArchitectureTest::findViolations('domain-is-pure', TempProject::create([])));
    }
}
