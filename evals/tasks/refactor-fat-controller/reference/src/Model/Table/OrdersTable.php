<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\I18n\DateTime;
use Cake\ORM\Query\SelectQuery;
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

    /**
     * Paid orders created on or after `$from`, biggest total first.
     */
    public function findPaidSince(SelectQuery $query, DateTime|string $from): SelectQuery
    {
        return $query
            ->where([
                $this->aliasField('status') => 'paid',
                $this->aliasField('created') . ' >=' => $from,
            ])
            ->orderBy([$this->aliasField('total') => 'DESC']);
    }

    /**
     * Marks pending orders older than 30 days as expired; returns how many were expired.
     */
    public function expireStalePending(): int
    {
        $cutoff = DateTime::now()->subDays(30);

        return (int)$this->getConnection()->transactional(
            fn(): int => $this->updateQuery()
                ->set(['status' => 'expired'])
                ->where(['status' => 'pending', 'created <' => $cutoff])
                ->rowCountAndClose(),
        );
    }
}
