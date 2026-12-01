<?php
declare(strict_types=1);

namespace App\UseCase\Orders;

use App\Domain\Orders\OutOfStockException;
use App\Mailer\OrderMailer;
use App\Model\Entity\Order;
use App\Model\Table\OrdersTable;
use App\Model\Table\PaymentsTable;
use App\Model\Table\ProductsTable;

final class PlaceOrder
{
    public function __construct(
        private OrdersTable $orders,
        private ProductsTable $products,
        private PaymentsTable $payments,
        private OrderMailer $mailer,
    ) {
    }

    /**
     * @param list<array{product_id: int|string, quantity: int|string}> $items
     * @throws \App\Domain\Orders\OutOfStockException When a product lacks stock; nothing is saved.
     */
    public function execute(string $customerEmail, array $items): Order
    {
        $order = $this->orders->getConnection()->transactional(
            function () use ($customerEmail, $items): Order {
                $prices = $this->products->pricesFor(array_column($items, 'product_id'));
                $this->products->decrementStock($items);
                $order = $this->orders->createWithItems($customerEmail, $items, $prices);
                $this->payments->createFor($order);

                return $this->orders->markPaid($order);
            },
        );

        $this->mailer->send('confirmation', [$order]);

        return $order;
    }
}
