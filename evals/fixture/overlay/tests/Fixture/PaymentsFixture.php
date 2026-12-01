<?php
declare(strict_types=1);

namespace App\Test\Fixture;

use Cake\TestSuite\Fixture\TestFixture;

class PaymentsFixture extends TestFixture
{
    public string $table = 'payments';

    public array $records = [
        ['id' => 1, 'order_id' => 1, 'amount' => '5.00', 'created' => '2026-01-01 11:00:00'],
    ];
}
