<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\I18n\DateTime;
use Cake\ORM\Query\SelectQuery;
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
     * Articles whose publication date is set and not in the future, newest published first.
     */
    public function findPublished(SelectQuery $query): SelectQuery
    {
        return $query
            ->where([
                $this->aliasField('published_at') . ' IS NOT' => null,
                $this->aliasField('published_at') . ' <=' => DateTime::now(),
            ])
            ->orderBy([$this->aliasField('published_at') => 'DESC']);
    }
}
