<?php
declare(strict_types=1);

namespace App\Controller;

use Cake\Http\Response;

/**
 * @property \App\Model\Table\ArticlesTable $Articles
 */
class ArticlesController extends AppController
{
    public function index(): void
    {
        $articles = $this->paginate($this->Articles->find());

        $this->set(compact('articles'));
    }

    public function view(string $id): void
    {
        $article = $this->Articles->get($id);

        $this->set(compact('article'));
    }

    public function publish(string $id): Response
    {
        $this->request->allowMethod(['post']);
        $article = $this->Articles->get($id);

        if ($this->Articles->publish($article)) {
            $this->Flash->success(__('The article was published.'));
        } else {
            $this->Flash->error(__('An article needs a body before it can be published.'));
        }

        return $this->redirect(['action' => 'view', $id]);
    }
}
