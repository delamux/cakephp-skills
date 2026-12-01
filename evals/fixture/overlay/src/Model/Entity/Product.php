<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * @property int $id
 * @property string $sku
 * @property string $name
 * @property string $price
 * @property int $stock
 *
 * @property \App\Model\Entity\OrderItem[] $order_items
 */
class Product extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'sku' => true,
        'name' => true,
        'price' => true,
        'stock' => true,
        'order_items' => true,
    ];
}
