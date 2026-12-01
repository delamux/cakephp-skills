<?php
declare(strict_types=1);

namespace CakeKit\Test\Architecture;

use App\Test\TestCase\ArchitectureTest;
use CakeKit\Test\Support\TempProject;
use PHPUnit\Framework\TestCase;

final class ArchitectureTestOutputTest extends TestCase
{
    protected function tearDown(): void
    {
        TempProject::cleanup();
    }

    public function testFormatViolationsListsRuleFileLineAndGuideline(): void
    {
        $output = ArchitectureTest::formatViolations([
            ['rule' => 'no-service', 'file' => 'src/Service/A.php', 'line' => 3, 'message' => 'M'],
        ]);

        self::assertStringContainsString('[no-service] src/Service/A.php:3 — M', $output);
        self::assertStringEndsWith('See .claude/skills/guidelines/cakephp-mvc/SKILL.md ("Where does it go?").', $output);
    }

    public function testFormatViolationsIsEmptyWithoutViolations(): void
    {
        self::assertSame('', ArchitectureTest::formatViolations([]));
    }

    public function testCleanSkeletonShapeIsGreen(): void
    {
        $root = TempProject::create([
            'src/Application.php' => "<?php\nnamespace App;\nclass Application {}\n",
            'src/Controller/ArticlesController.php' => <<<'PHP'
<?php
declare(strict_types=1);

namespace App\Controller;

class ArticlesController extends AppController
{
    public function index()
    {
        $query = $this->Articles->find()->contain(['Users']);
        $articles = $this->paginate($query);
        $this->set(compact('articles'));
    }

    public function edit($id = null)
    {
        $article = $this->Articles->get($id, contain: ['Tags']);
        $tags = $this->Articles->Tags->find('list', limit: 200)->all();
        $this->set(compact('article', 'tags'));
    }
}
PHP,
            'src/Model/Table/ArticlesTable.php' => <<<'PHP'
<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Query\SelectQuery;
use Cake\ORM\Table;

class ArticlesTable extends Table
{
    public function findPublished(SelectQuery $query): SelectQuery
    {
        return $query->where(['Articles.published' => true])->orderBy(['Articles.created' => 'DESC']);
    }
}
PHP,
            'templates/Articles/index.php' => "<?php foreach (\$articles as \$article): ?>\n<p><?= h(\$article->title) ?></p>\n<?php endforeach; ?>\n",
        ]);

        foreach (ArchitectureTest::RULES as $rule) {
            self::assertSame([], ArchitectureTest::findViolations($rule, $root), $rule);
        }
    }
}
