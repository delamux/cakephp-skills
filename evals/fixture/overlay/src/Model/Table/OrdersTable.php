<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

class OrdersTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('orders');
        $this->setDisplayField('customer_email');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->hasMany('OrderItems', ['foreignKey' => 'order_id']);
        $this->hasMany('Payments', ['foreignKey' => 'order_id']);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->email('customer_email')
            ->requirePresence('customer_email', 'create')
            ->notEmptyString('customer_email');
        $validator
            ->scalar('status')
            ->maxLength('status', 20)
            ->notEmptyString('status');
        $validator
            ->decimal('total')
            ->notEmptyString('total');

        return $validator;
    }
}
