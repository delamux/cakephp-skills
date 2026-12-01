<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

class OrdersControllerTest extends TestCase
{
    use IntegrationTestTrait;

    protected array $fixtures = ['app.Orders', 'app.OrderItems', 'app.Products', 'app.Payments'];

    public function testIndex(): void
    {
        $this->get('/orders');

        $this->assertResponseOk();
        $this->assertResponseContains('ada@example.com');
    }

    public function testView(): void
    {
        $this->get('/orders/view/1');

        $this->assertResponseOk();
        $this->assertResponseContains('2 x Widget');
    }
}
