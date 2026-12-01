<?php
declare(strict_types=1);

namespace App\Controller;

/**
 * @property \App\Model\Table\ArticlesTable $Articles
 */
class ArticlesController extends AppController
{
    public function index(): void
    {
        $articles = $this->paginate($this->Articles->find('published'), ['limit' => 10]);

        $this->set(compact('articles'));
    }

    public function view(string $id): void
    {
        $article = $this->Articles->get($id);

        $this->set(compact('article'));
    }
}
