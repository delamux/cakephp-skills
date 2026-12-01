<?php
declare(strict_types=1);

namespace App\Controller;

use Cake\I18n\DateTime;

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
        $cutoff = DateTime::now()->subDays(30);

        $this->Orders->getConnection()->transactional(function () use ($cutoff): void {
            $this->Orders->updateAll(
                ['status' => 'expired'],
                ['status' => 'pending', 'created <' => $cutoff],
            );
        });

        $orders = $this->Orders->find()
            ->where(['status' => 'paid', 'created >=' => $from])
            ->orderBy(['total' => 'DESC'])
            ->all();

        $this->set(compact('orders', 'from'));
    }
}
