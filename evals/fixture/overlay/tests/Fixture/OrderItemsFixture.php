<?php
declare(strict_types=1);

namespace App\Test\Fixture;

use Cake\TestSuite\Fixture\TestFixture;

class OrderItemsFixture extends TestFixture
{
    public string $table = 'order_items';

    public array $records = [
        ['id' => 1, 'order_id' => 1, 'product_id' => 1, 'quantity' => 2, 'unit_price' => '10.00'],
        ['id' => 2, 'order_id' => 1, 'product_id' => 2, 'quantity' => 1, 'unit_price' => '5.50'],
    ];
}
