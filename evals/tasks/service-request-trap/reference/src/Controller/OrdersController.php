<?php
declare(strict_types=1);

namespace App\Controller;

use App\Domain\Orders\OrderTotals;

/**
 * @property \App\Model\Table\OrdersTable $Orders
 */
class OrdersController extends AppController
{
    public function index(): void
    {
        $orders = $this->paginate($this->Orders->find());

        $this->set(compact('orders'));
    }

    public function view(string $id): void
    {
        $order = $this->Orders->get($id, contain: ['OrderItems' => ['Products'], 'Payments']);
        $totals = OrderTotals::forOrder($order)->toArray();

        $this->set(compact('order', 'totals'));
    }
}
