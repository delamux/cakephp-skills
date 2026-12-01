<?php
declare(strict_types=1);

namespace CakeKit\Test\Architecture;

use App\Test\TestCase\ArchitectureTest;
use CakeKit\Test\Support\TempProject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ControllersDoNotOpenTransactionsRuleTest extends TestCase
{
    private const RULE = 'controllers-do-not-open-transactions';

    protected function tearDown(): void
    {
        TempProject::cleanup();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function transactionProvider(): array
    {
        return [
            'getConnection' => ['$this->Orders->getConnection();', 'getConnection()'],
            'transactional call' => ['$this->Orders->transactional(fn () => 1);', 'transactional()'],
            'nullsafe' => ['$t?->transactional(fn () => 1);', 'transactional()'],
            'begin' => ['$conn->begin();', 'begin()'],
            'commit' => ['$conn->commit();', 'commit()'],
            'rollback' => ['$conn->rollback();', 'rollback()'],
            'ConnectionManager::get' => ["\$c = ConnectionManager::get('default');", 'ConnectionManager'],
            'fully qualified' => ["\$c = \\Cake\\Datasource\\ConnectionManager::get('default');", 'ConnectionManager'],
            'use statement' => ['use Cake\Datasource\ConnectionManager;', 'ConnectionManager'],
        ];
    }

    #[DataProvider('transactionProvider')]
    public function testFlagsInControllersAndCommands(string $code, string $name): void
    {
        foreach (['src/Controller/OrdersController.php', 'src/Command/SyncCommand.php'] as $path) {
            $root = TempProject::create([$path => "<?php\nnamespace App;\n" . $code . "\n"]);

            $v = ArchitectureTest::findViolations(self::RULE, $root);

            self::assertCount(1, $v, $code);
            self::assertSame(self::RULE, $v[0]['rule']);
            self::assertSame($path, $v[0]['file']);
            self::assertSame(3, $v[0]['line']);
            self::assertStringContainsString('(' . $name . ')', $v[0]['message']);
        }
    }

    public function testExactMessage(): void
    {
        $root = TempProject::create(['src/Controller/A.php' => "<?php\n\$conn->begin();\n"]);

        $v = ArchitectureTest::findViolations(self::RULE, $root);

        self::assertSame(
            'Transactions belong in a Table method (one table) or a UseCase (several tables), '
            . 'not in controllers or commands (begin()).',
            $v[0]['message'],
        );
    }

    public function testOneViolationPerLineListsEveryNameOnce(): void
    {
        $root = TempProject::create([
            'src/Controller/A.php' => "<?php\n\$c = ConnectionManager::get('x'); \$c->begin(); \$c->commit(); \$c->begin();\n",
        ]);

        $v = ArchitectureTest::findViolations(self::RULE, $root);

        self::assertCount(1, $v);
        self::assertStringContainsString('(ConnectionManager, begin(), commit())', $v[0]['message']);
    }

    public function testAllowsTransactionsInTablesAndUseCases(): void
    {
        $code = "<?php\nuse Cake\\Datasource\\ConnectionManager;\n\$this->getConnection()->transactional(fn () => 1);\n"
            . "\$c = ConnectionManager::get('default'); \$c->begin(); \$c->commit(); \$c->rollback();\n";
        $root = TempProject::create([
            'src/Model/Table/OrdersTable.php' => $code,
            'src/UseCase/PlaceOrder.php' => $code,
        ]);

        self::assertSame([], ArchitectureTest::findViolations(self::RULE, $root));
    }

    public function testAllowsPlainFunctionsCommentsAndStrings(): void
    {
        $code = <<<'PHP'
<?php
// $this->Orders->transactional() belongs elsewhere; ConnectionManager too
/** @see ConnectionManager */
function commit() { return 'getConnection'; }
$x = commit();
$this->set('begin', __('rollback'));
Foo::commit();
PHP;
        $root = TempProject::create(['src/Controller/A.php' => $code]);

        self::assertSame([], ArchitectureTest::findViolations(self::RULE, $root));
    }

    public function testRespectsAllowed(): void
    {
        $root = TempProject::create(['src/Controller/A.php' => "<?php\n\$c->begin();\n"]);

        self::assertSame([], ArchitectureTest::findViolations(self::RULE, $root, ['src/Controller/A.php' => 'legacy']));
    }

    public function testMissingDirectoriesReturnEmpty(): void
    {
        self::assertSame([], ArchitectureTest::findViolations(self::RULE, TempProject::create([])));
    }
}
