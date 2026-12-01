<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\Article;
use Cake\I18n\DateTime;
use Cake\ORM\Table;
use Cake\Validation\Validator;

class ArticlesTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('articles');
        $this->setDisplayField('title');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->scalar('title')
            ->maxLength('title', 255)
            ->requirePresence('title', 'create')
            ->notEmptyString('title');
        $validator
            ->scalar('body')
            ->allowEmptyString('body');
        $validator
            ->dateTime('published_at')
            ->allowEmptyDateTime('published_at');

        return $validator;
    }

    /**
     * Publishes the article now; refuses (returns false) when its body is empty.
     */
    public function publish(Article $article): bool
    {
        if (trim((string)$article->body) === '') {
            return false;
        }
        $article->published_at = DateTime::now();

        return (bool)$this->save($article);
    }
}
