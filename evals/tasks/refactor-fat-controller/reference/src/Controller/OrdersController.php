<?php
declare(strict_types=1);

namespace App\Controller;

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

        $this->set(compact('order'));
    }

    /**
     * GET /orders/report?from=YYYY-MM-DD
     *
     * Expires stale pending orders, then lists the paid orders created since `from`.
     */
    public function report(): void
    {
        $from = (string)$this->request->getQuery('from', '1970-01-01');

        $this->Orders->expireStalePending();
        $orders = $this->Orders->find('paidSince', from: $from)->all();

        $this->set(compact('orders', 'from'));
    }
}
