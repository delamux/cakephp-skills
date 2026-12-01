<?php
declare(strict_types=1);

namespace CakeKit\Test\Architecture;

use App\Test\TestCase\ArchitectureTest;
use CakeKit\Test\Support\TempProject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ControllersDoNotBuildQueriesRuleTest extends TestCase
{
    private const RULE = 'controllers-do-not-build-queries';

    protected function tearDown(): void
    {
        TempProject::cleanup();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function queryMethodProvider(): array
    {
        $names = [
            'where', 'andWhere', 'orWhere', 'select', 'matching', 'notMatching', 'innerJoinWith',
            'leftJoinWith', 'join', 'orderBy', 'order', 'groupBy', 'having', 'selectQuery',
            'updateQuery', 'deleteQuery', 'updateAll', 'deleteAll', 'query',
        ];

        return array_combine($names, array_map(static fn (string $n): array => [$n], $names));
    }

    /**
     * @param string $code Statement body placed on line 4 of a controller.
     */
    private static function controller(string $code, string $path = 'src/Controller/ArticlesController.php'): string
    {
        return TempProject::create([$path => "<?php\nnamespace App\\Controller;\nclass C {\n" . $code . "\n}\n"]);
    }

    #[DataProvider('queryMethodProvider')]
    public function testFlagsQueryBuilderMethods(string $name): void
    {
        foreach (["\$this->Articles->find()->{$name}(['x']);", "\$q?->{$name}(['x']);"] as $code) {
            $v = ArchitectureTest::findViolations(self::RULE, self::controller($code));

            self::assertCount(1, $v, $code);
            self::assertSame(self::RULE, $v[0]['rule']);
            self::assertSame('src/Controller/ArticlesController.php', $v[0]['file']);
            self::assertSame(4, $v[0]['line']);
            self::assertStringContainsString($name . '()', $v[0]['message']);
            self::assertStringStartsWith('Query logic (', $v[0]['message']);
        }
    }

    public function testExactMessage(): void
    {
        $v = ArchitectureTest::findViolations(self::RULE, self::controller('$q->where([]);'));

        self::assertSame(
            'Query logic (where()) belongs in a Table finder. Controllers and commands may only choose '
            . "what to load (contain, limit on find('list')).",
            $v[0]['message'],
        );
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function namedArgumentProvider(): array
    {
        return [
            'find conditions' => ["\$this->Articles->find('all', conditions: ['a' => 1]);", 'conditions:'],
            'get order' => ["\$this->Articles->get(\$id, order: ['id' => 'desc']);", 'order:'],
            'fields' => ["\$this->Articles->find('all', fields: ['id']);", 'fields:'],
            'select' => ["\$this->Articles->find('all', select: ['id']);", 'select:'],
            'group' => ["\$this->Articles->find('all', group: ['id']);", 'group:'],
            'having' => ["\$this->Articles->find('all', having: ['id']);", 'having:'],
            'join' => ["\$this->Articles->find('all', join: []);", 'join:'],
            'first argument' => ["\$this->Articles->find(conditions: []);", 'conditions:'],
            'multiline with comment' => ["\$this->Articles->find(\n'all', /* x */ order\n: []);", 'order:'],
        ];
    }

    #[DataProvider('namedArgumentProvider')]
    public function testFlagsQueryOptionsAsNamedArguments(string $code, string $name): void
    {
        $v = ArchitectureTest::findViolations(self::RULE, self::controller($code));

        self::assertCount(1, $v);
        self::assertStringContainsString('(' . $name . ')', $v[0]['message']);
    }

    public function testOneViolationPerLineListsEveryNameOnce(): void
    {
        $v = ArchitectureTest::findViolations(
            self::RULE,
            self::controller('$q->where([])->orderBy([])->where([]); $this->T->find(order: []);'),
        );

        self::assertCount(1, $v);
        self::assertStringContainsString('(where(), orderBy(), order:)', $v[0]['message']);
    }

    public function testAllowsBakedCrud(): void
    {
        $code = <<<'PHP'
public function index()
{
    $query = $this->Articles->find()->contain(['Users']);
    $articles = $this->paginate($query);
    $this->set(compact('articles'));
}

public function view($id = null)
{
    $article = $this->Articles->get($id, contain: ['Users', 'Tags']);
    $users = $this->Articles->Users->find('list', limit: 200)->all();
}

public function add()
{
    $this->request->allowMethod(['post', 'delete']);
    $article = $this->Articles->newEmptyEntity();
    $article = $this->Articles->patchEntity($article, $this->request->getData());
    if ($this->Articles->save($article)) {
        return $this->Articles->delete($article);
    }
}
PHP;

        self::assertSame([], ArchitectureTest::findViolations(self::RULE, self::controller($code)));
    }

    public function testAllowsNamedFinderWithOwnParameters(): void
    {
        $root = self::controller("\$this->Articles->find('published', authorId: 5);");

        self::assertSame([], ArchitectureTest::findViolations(self::RULE, $root));
    }

    public function testAllowsUseCaseExecute(): void
    {
        $root = self::controller('$placeOrder->execute($data);');

        self::assertSame([], ArchitectureTest::findViolations(self::RULE, $root));
    }

    public function testIgnoresCommentsStringsAndArrayKeys(): void
    {
        $code = <<<'PHP'
// ->where() later
/* $this->T->order(1) */
public array $paginate = ['order' => ['id' => 'desc']];
public function f() { $m = __('where'); $s = "->join(x) {$a}"; $this->set(['conditions' => 1, 'fields' => 2]); }
PHP;

        self::assertSame([], ArchitectureTest::findViolations(self::RULE, self::controller($code)));
    }

    public function testDeclaringOrCallingPlainFunctionsIsNotAMethodCall(): void
    {
        $code = <<<'PHP'
public function order() { return order(); }
public function select($x) { return self::query($x) . static::join($x) . where(1); }
PHP;

        self::assertSame([], ArchitectureTest::findViolations(self::RULE, self::controller($code)));
    }

    public function testTernaryCaseAndMatchAreNotNamedArguments(): void
    {
        $code = <<<'PHP'
public function f($order, $fields)
{
    $a = $order ? 1 : 2;
    $b = f($order ? 1 : 2, $fields ?: 3);
    $c = f(true, ORDER ? JOIN : HAVING);
    $d = f($x ? $order : $fields, $y ? 1 : order);
    switch ($a) {
        case select:
            break;
        case 1:
            order();
            break;
        default:
            break;
    }
    return match ($a) {
        1, order => 'x',
        default => 'y',
    };
}
PHP;

        self::assertSame([], ArchitectureTest::findViolations(self::RULE, self::controller($code)));
    }

    public function testStaticCallsAndLabelsAreNotNamedArguments(): void
    {
        $code = 'Foo::order(1); $x = Foo::join; goto select; select: echo 1;';

        self::assertSame([], ArchitectureTest::findViolations(self::RULE, self::controller($code)));
    }

    public function testScansCommands(): void
    {
        $root = self::controller('$q->where([]);', 'src/Command/ReportCommand.php');

        $v = ArchitectureTest::findViolations(self::RULE, $root);

        self::assertCount(1, $v);
        self::assertSame('src/Command/ReportCommand.php', $v[0]['file']);
    }

    public function testIgnoresOtherLayers(): void
    {
        $root = TempProject::create([
            'src/Model/Table/ArticlesTable.php' => "<?php\n\$this->find()->where([])->orderBy([]);\n",
            'src/UseCase/PlaceOrder.php' => "<?php\n\$this->T->find('all', conditions: []);\n",
        ]);

        self::assertSame([], ArchitectureTest::findViolations(self::RULE, $root));
    }

    public function testRespectsAllowedAndSortsByFileThenLine(): void
    {
        $root = TempProject::create([
            'src/Controller/B.php' => "<?php\n\$a->where(1);\n",
            'src/Controller/A.php' => "<?php\n\$a->where(1);\n\n\$a->having(2);\n",
            'src/Command/C.php' => "<?php\n\$a->where(1);\n",
        ]);

        $v = ArchitectureTest::findViolations(self::RULE, $root);
        self::assertSame(
            [['src/Command/C.php', 2], ['src/Controller/A.php', 2], ['src/Controller/A.php', 4], ['src/Controller/B.php', 2]],
            array_map(static fn (array $x): array => [$x['file'], $x['line']], $v),
        );

        $allowed = ['src/Controller/A.php' => 'legacy'];
        self::assertCount(2, ArchitectureTest::findViolations(self::RULE, $root, $allowed));
    }

    public function testMissingDirectoriesReturnEmpty(): void
    {
        self::assertSame([], ArchitectureTest::findViolations(self::RULE, TempProject::create([])));
    }
}
