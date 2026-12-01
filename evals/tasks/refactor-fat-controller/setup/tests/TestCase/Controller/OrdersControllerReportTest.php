<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use Cake\I18n\DateTime;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

class OrdersControllerReportTest extends TestCase
{
    use IntegrationTestTrait;

    protected array $fixtures = ['app.Orders', 'app.OrderItems', 'app.Products', 'app.Payments'];

    private function seedOrder(int $id, string $status, string $total, DateTime $created): void
    {
        $orders = $this->fetchTable('Orders');
        $orders->getConnection()->execute(
            'INSERT INTO orders (id, customer_email, status, total, created, modified) VALUES (?, ?, ?, ?, ?, ?)',
            [$id, "customer{$id}@example.com", $status, $total, $created->format('Y-m-d H:i:s'), $created->format('Y-m-d H:i:s')],
        );
    }

    public function testReportListsOnlyPaidOrdersSinceFromOrderedByTotalDesc(): void
    {
        $this->fetchTable('Orders')->deleteAll([]);
        $now = DateTime::now();
        $this->seedOrder(10, 'paid', '20.00', $now->subDays(5));
        $this->seedOrder(11, 'paid', '90.00', $now->subDays(3));
        $this->seedOrder(12, 'paid', '50.00', $now->subDays(40));
        $this->seedOrder(13, 'pending', '70.00', $now->subDays(2));

        $this->get('/orders/report?from=' . $now->subDays(10)->format('Y-m-d'));

        $this->assertResponseOk();
        $this->assertResponseContains('order-10');
        $this->assertResponseContains('order-11');
        $this->assertResponseNotContains('order-12');
        $this->assertResponseNotContains('order-13');
        $body = (string)$this->_response->getBody();
        $this->assertLessThan(strpos($body, 'order-10'), strpos($body, 'order-11'));
    }

    public function testReportExpiresStalePendingOrders(): void
    {
        $this->fetchTable('Orders')->deleteAll([]);
        $now = DateTime::now();
        $this->seedOrder(20, 'pending', '10.00', $now->subDays(45));
        $this->seedOrder(21, 'pending', '10.00', $now->subDays(2));

        $this->get('/orders/report?from=' . $now->subDays(10)->format('Y-m-d'));

        $this->assertResponseOk();
        $orders = $this->fetchTable('Orders');
        $this->assertSame('expired', $orders->get(20)->status);
        $this->assertSame('pending', $orders->get(21)->status);
    }
}
