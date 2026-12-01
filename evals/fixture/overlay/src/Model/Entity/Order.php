<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * @property int $id
 * @property string $customer_email
 * @property string $status
 * @property string $total
 * @property \Cake\I18n\DateTime $created
 * @property \Cake\I18n\DateTime $modified
 *
 * @property \App\Model\Entity\OrderItem[] $order_items
 * @property \App\Model\Entity\Payment[] $payments
 */
class Order extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'customer_email' => true,
        'status' => true,
        'total' => true,
        'created' => true,
        'modified' => true,
        'order_items' => true,
        'payments' => true,
    ];
}
