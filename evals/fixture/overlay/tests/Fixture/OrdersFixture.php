<?php
declare(strict_types=1);

namespace App\Test\Fixture;

use Cake\TestSuite\Fixture\TestFixture;

class OrdersFixture extends TestFixture
{
    public string $table = 'orders';

    public array $records = [
        [
            'id' => 1,
            'customer_email' => 'ada@example.com',
            'status' => 'pending',
            'total' => '25.50',
            'created' => '2026-01-01 10:00:00',
            'modified' => '2026-01-01 10:00:00',
        ],
    ];
}
