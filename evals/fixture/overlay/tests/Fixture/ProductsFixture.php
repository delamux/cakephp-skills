<?php
declare(strict_types=1);

namespace App\Test\Fixture;

use Cake\TestSuite\Fixture\TestFixture;

class ProductsFixture extends TestFixture
{
    public string $table = 'products';

    public array $records = [
        ['id' => 1, 'sku' => 'SKU-1', 'name' => 'Widget', 'price' => '10.00', 'stock' => 10],
        ['id' => 2, 'sku' => 'SKU-2', 'name' => 'Gadget', 'price' => '5.50', 'stock' => 1],
    ];
}
