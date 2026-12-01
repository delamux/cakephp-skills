<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\Order;
use App\Model\Entity\Payment;
use Cake\ORM\Table;
use Cake\Validation\Validator;

class PaymentsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('payments');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->belongsTo('Orders', ['foreignKey' => 'order_id', 'joinType' => 'INNER']);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->decimal('amount')
            ->requirePresence('amount', 'create')
            ->notEmptyString('amount');

        return $validator;
    }

    public function createFor(Order $order): Payment
    {
        return $this->saveOrFail($this->newEntity(['order_id' => $order->id, 'amount' => $order->total]));
    }
}
