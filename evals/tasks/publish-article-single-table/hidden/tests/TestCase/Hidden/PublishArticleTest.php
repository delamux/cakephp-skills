<?php
declare(strict_types=1);

namespace App\Test\TestCase\Hidden;

use Cake\I18n\DateTime;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

class PublishArticleTest extends TestCase
{
    use IntegrationTestTrait;

    protected array $fixtures = ['app.Articles'];

    private function createDraft(int $id, string $body): void
    {
        $articles = $this->fetchTable('Articles');
        $articles->saveOrFail($articles->newEntity(
            ['id' => $id, 'title' => 'Draft', 'body' => $body, 'published_at' => null],
            ['accessibleFields' => ['id' => true]],
        ));
    }

    public function testArticleWithBodyIsPublished(): void
    {
        $this->createDraft(20, 'Some content');
        $before = DateTime::now()->subSeconds(5);

        $this->enableCsrfToken();
        $this->post('/articles/publish/20');

        $article = $this->fetchTable('Articles')->get(20);
        $this->assertNotNull($article->published_at);
        $this->assertTrue($article->published_at->greaterThanOrEquals($before));
        $this->assertTrue($article->published_at->lessThanOrEquals(DateTime::now()->addSeconds(5)));
        $this->assertRedirect('/articles/view/20');
    }

    public function testArticleWithEmptyBodyIsRefused(): void
    {
        $this->createDraft(21, '');

        $this->enableCsrfToken();
        $this->post('/articles/publish/21');

        $this->assertNull($this->fetchTable('Articles')->get(21)->published_at);
        $this->assertFlashElement('flash/error');
        $this->assertRedirect('/articles/view/21');
    }
}
