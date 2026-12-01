<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\Order;
use InvalidArgumentException;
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
     * Saves a pending order with its items at the given prices and the resulting total.
     *
     * @param list<array{product_id: int|string, quantity: int|string}> $items
     * @param array<int, string> $prices Current price keyed by product id.
     */
    public function createWithItems(string $customerEmail, array $items, array $prices): Order
    {
        $cents = 0;
        $orderItems = [];
        foreach ($items as $item) {
            $unitPrice = $prices[(int)$item['product_id']] ?? throw new InvalidArgumentException('Unknown product');
            $quantity = (int)$item['quantity'];
            $cents += (int)round((float)$unitPrice * 100) * $quantity;
            $orderItems[] = ['product_id' => (int)$item['product_id'], 'quantity' => $quantity, 'unit_price' => $unitPrice];
        }

        $order = $this->newEntity([
            'customer_email' => $customerEmail,
            'status' => 'pending',
            'total' => number_format($cents / 100, 2, '.', ''),
            'order_items' => $orderItems,
        ], ['associated' => ['OrderItems']]);

        return $this->saveOrFail($order, ['associated' => ['OrderItems']]);
    }

    public function markPaid(Order $order): Order
    {
        $order->status = 'paid';

        return $this->saveOrFail($order);
    }
}
