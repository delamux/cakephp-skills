<?php
declare(strict_types=1);

namespace App\Test\TestCase\Hidden;

use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

class OrderTotalsTest extends TestCase
{
    use IntegrationTestTrait;

    protected array $fixtures = ['app.Orders', 'app.OrderItems', 'app.Products', 'app.Payments'];

    public function testViewExposesTotals(): void
    {
        $this->get('/orders/view/1');

        $this->assertResponseOk();
        // Order #1: 2 x 10.00 + 1 x 5.50 = 25.50; 7% tax = 1.785 rounds half up to 1.79.
        $this->assertSame(
            ['subtotal' => '25.50', 'tax' => '1.79', 'total' => '27.29'],
            $this->viewVariable('totals'),
        );
    }
}
