<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

class ProductsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('products');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->hasMany('OrderItems', ['foreignKey' => 'product_id']);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->scalar('sku')
            ->maxLength('sku', 64)
            ->requirePresence('sku', 'create')
            ->notEmptyString('sku');
        $validator
            ->scalar('name')
            ->maxLength('name', 255)
            ->requirePresence('name', 'create')
            ->notEmptyString('name');
        $validator
            ->decimal('price')
            ->requirePresence('price', 'create')
            ->notEmptyString('price');
        $validator
            ->integer('stock')
            ->notEmptyString('stock');

        return $validator;
    }
}
