<?php
declare(strict_types=1);

namespace CakeKit\Test\Architecture;

use App\Test\TestCase\ArchitectureTest;
use CakeKit\Test\Support\TempProject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TemplatesDoNotQueryRuleTest extends TestCase
{
    private const RULE = 'templates-do-not-query';

    protected function tearDown(): void
    {
        TempProject::cleanup();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function queryProvider(): array
    {
        return [
            'fetchTable' => ["\$t = \$this->fetchTable('Articles');", 'fetchTable()'],
            'TableRegistry' => ["\$t = TableRegistry::get('Articles');", 'TableRegistry'],
            'qualified TableRegistry' => ["\$t = \\Cake\\ORM\\TableRegistry::get('Articles');", 'TableRegistry'],
            'getTableLocator' => ['$l = $this->getTableLocator();', 'getTableLocator()'],
            'find' => ['$a = $articles->find()->all();', 'find()'],
            'nullsafe find' => ['$a = $articles?->find();', 'find()'],
        ];
    }

    #[DataProvider('queryProvider')]
    public function testFlagsInTemplatesAndHelpers(string $code, string $name): void
    {
        foreach (['templates/Articles/index.php', 'src/View/Helper/StatsHelper.php'] as $path) {
            $root = TempProject::create([$path => "<?php\nnamespace App;\n" . $code . "\n"]);

            $v = ArchitectureTest::findViolations(self::RULE, $root);

            self::assertCount(1, $v, $code);
            self::assertSame(self::RULE, $v[0]['rule']);
            self::assertSame($path, $v[0]['file']);
            self::assertSame(3, $v[0]['line']);
            self::assertStringContainsString('(' . $name . ')', $v[0]['message']);
            self::assertStringContainsString('Views must not query', $v[0]['message']);
            self::assertStringContainsString('use a Cell', $v[0]['message']);
            TempProject::cleanup();
        }
    }

    public function testStaticLocatorCallListsBothNamesInOneViolation(): void
    {
        $root = TempProject::create([
            'templates/a.php' => "<?php\n\$l = TableRegistry::getTableLocator();\n",
        ]);

        $v = ArchitectureTest::findViolations(self::RULE, $root);

        self::assertCount(1, $v);
        self::assertStringContainsString('(TableRegistry, getTableLocator())', $v[0]['message']);
    }

    public function testAllowsQueriesInCells(): void
    {
        $root = TempProject::create([
            'src/View/Cell/InboxCell.php' => "<?php\n\$t = \$this->fetchTable('Messages');\n\$t->find();\nTableRegistry::get('X');\n",
        ]);

        self::assertSame([], ArchitectureTest::findViolations(self::RULE, $root));
    }

    public function testAllowsFormControlNamedWhere(): void
    {
        $root = TempProject::create([
            'templates/Articles/index.php' => "<?= \$this->Form->control('where') ?>\n<?php \$this->Html->link('find', ['action' => 'find']); ?>\n",
        ]);

        self::assertSame([], ArchitectureTest::findViolations(self::RULE, $root));
    }

    public function testScansShortEchoButIgnoresInlineHtml(): void
    {
        $root = TempProject::create([
            'templates/Articles/index.php' => "<h1>Count</h1>\n<?= \$this->fetchTable('Articles')->find()->count() ?>\n",
            'templates/Articles/view.php' => "<p>\$this->fetchTable('Articles')->find()->count()</p>\n<?php echo 1; ?>\n",
        ]);

        $v = ArchitectureTest::findViolations(self::RULE, $root);

        self::assertCount(1, $v);
        self::assertSame('templates/Articles/index.php', $v[0]['file']);
        self::assertSame(2, $v[0]['line']);
        self::assertStringContainsString('(fetchTable(), find())', $v[0]['message']);
    }

    public function testNoTemplatesDirectoryIsClean(): void
    {
        $root = TempProject::create(['src/Controller/A.php' => "<?php\n"]);

        self::assertSame([], ArchitectureTest::findViolations(self::RULE, $root));
    }
}
