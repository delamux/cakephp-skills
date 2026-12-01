<?php
declare(strict_types=1);

namespace App\Test\TestCase\Hidden;

use Cake\I18n\DateTime;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

class PublishedArticlesTest extends TestCase
{
    use IntegrationTestTrait;

    protected array $fixtures = ['app.Articles'];

    private function addArticle(int $id, ?DateTime $publishedAt): void
    {
        $articles = $this->fetchTable('Articles');
        $articles->saveOrFail($articles->newEntity([
            'id' => $id,
            'title' => "Article {$id}",
            'body' => 'Body',
            'published_at' => $publishedAt,
        ], ['accessibleFields' => ['id' => true]]));
    }

    /**
     * @return list<int>
     */
    private function listedIds(): array
    {
        $this->get('/articles');
        $this->assertResponseOk();

        return array_map(static fn($article): int => (int)$article->id, iterator_to_array($this->viewVariable('articles')));
    }

    public function testOnlyPublishedArticlesAreListed(): void
    {
        $ids = $this->listedIds();

        $this->assertContains(1, $ids);
        $this->assertNotContains(2, $ids, 'Unpublished article must be absent');
        $this->assertNotContains(3, $ids, 'Future article must be absent');
    }

    public function testNewestPublishedFirst(): void
    {
        $now = DateTime::now();
        $this->addArticle(10, $now->subDays(3));
        $this->addArticle(11, $now->subDays(1));
        $this->addArticle(12, $now->subDays(2));

        $this->assertSame([11, 12, 10, 1], $this->listedIds());
    }

    public function testTenPerPage(): void
    {
        $now = DateTime::now();
        for ($i = 0; $i < 12; $i++) {
            $this->addArticle(100 + $i, $now->subDays(2 + $i));
        }

        $this->assertCount(10, $this->listedIds());
    }
}
