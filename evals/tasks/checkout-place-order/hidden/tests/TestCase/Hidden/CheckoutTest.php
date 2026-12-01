<?php
declare(strict_types=1);

namespace App\Test\TestCase\Hidden;

use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

class CheckoutTest extends TestCase
{
    use EmailTrait;
    use IntegrationTestTrait;

    protected array $fixtures = ['app.Orders', 'app.OrderItems', 'app.Products', 'app.Payments'];

    private function checkout(array $items): void
    {
        $this->enableCsrfToken();
        $this->post('/orders/checkout', ['customer_email' => 'grace@example.com', 'items' => $items]);
    }

    public function testSuccessfulCheckout(): void
    {
        $orders = $this->fetchTable('Orders');
        $payments = $this->fetchTable('Payments');
        $products = $this->fetchTable('Products');
        $ordersBefore = $orders->find()->count();
        $paymentsBefore = $payments->find()->count();

        $this->checkout([
            ['product_id' => 1, 'quantity' => 3],
            ['product_id' => 2, 'quantity' => 1],
        ]);

        $this->assertSame($ordersBefore + 1, $orders->find()->count());
        $order = $orders->find()->where(['customer_email' => 'grace@example.com'])->contain(['OrderItems', 'Payments'])->firstOrFail();
        $this->assertSame('paid', $order->status);
        // 3 x 10.00 + 1 x 5.50
        $this->assertEqualsWithDelta(35.50, (float)$order->total, 0.001);
        $this->assertCount(2, $order->order_items);
        $this->assertSame($paymentsBefore + 1, $payments->find()->count());
        $this->assertCount(1, $order->payments);
        $this->assertEqualsWithDelta(35.50, (float)$order->payments[0]->amount, 0.001);
        $this->assertSame(7, $products->get(1)->stock);
        $this->assertSame(0, $products->get(2)->stock);

        $this->assertMailSentTo('grace@example.com');
        $this->assertMailSubjectContains('Order #' . $order->id . ' confirmed');
        $this->assertRedirect('/orders/view/' . $order->id);
    }

    public function testInsufficientStockSavesNothing(): void
    {
        $orders = $this->fetchTable('Orders');
        $payments = $this->fetchTable('Payments');
        $products = $this->fetchTable('Products');
        $ordersBefore = $orders->find()->count();
        $paymentsBefore = $payments->find()->count();

        $this->checkout([
            ['product_id' => 1, 'quantity' => 2],
            ['product_id' => 2, 'quantity' => 2], // only 1 in stock
        ]);

        $this->assertSame($ordersBefore, $orders->find()->count());
        $this->assertSame($paymentsBefore, $payments->find()->count());
        $this->assertSame(10, $products->get(1)->stock);
        $this->assertSame(1, $products->get(2)->stock);
        $this->assertNoMailSent();
        $this->assertRedirect('/orders');
    }
}
