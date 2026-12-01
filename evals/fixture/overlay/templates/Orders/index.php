<?php
/**
 * @var \App\View\AppView $this
 * @var iterable<\App\Model\Entity\Order> $orders
 */
?>
<h1>Orders</h1>
<table>
    <thead>
        <tr><th>Id</th><th>Customer</th><th>Status</th><th>Total</th></tr>
    </thead>
    <tbody>
        <?php foreach ($orders as $order) : ?>
        <tr>
            <td><?= $this->Html->link((string)$order->id, ['action' => 'view', $order->id]) ?></td>
            <td><?= h($order->customer_email) ?></td>
            <td><?= h($order->status) ?></td>
            <td><?= h($order->total) ?></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<?= $this->Paginator->numbers() ?>
