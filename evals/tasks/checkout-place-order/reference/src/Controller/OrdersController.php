<?php
declare(strict_types=1);

namespace App\Controller;

use App\Domain\Orders\OutOfStockException;
use App\UseCase\Orders\PlaceOrder;
use Cake\Http\Response;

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

    public function checkout(PlaceOrder $placeOrder): ?Response
    {
        $this->request->allowMethod(['post']);
        try {
            $order = $placeOrder->execute(
                (string)$this->request->getData('customer_email'),
                array_values((array)$this->request->getData('items')),
            );
        } catch (OutOfStockException) {
            $this->Flash->error(__('Some products are no longer in stock.'));

            return $this->redirect(['action' => 'index']);
        }
        $this->Flash->success(__('Order {0} placed.', $order->id));

        return $this->redirect(['action' => 'view', $order->id]);
    }
}
