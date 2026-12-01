<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Order $order
 */
?>
<h1>Order #<?= h((string)$order->id) ?></h1>
<p><?= h($order->customer_email) ?> - <?= h($order->status) ?> - <?= h($order->total) ?></p>
<h2>Items</h2>
<ul>
    <?php foreach ($order->order_items as $item) : ?>
    <li><?= h((string)$item->quantity) ?> x <?= h($item->product->name) ?> @ <?= h($item->unit_price) ?></li>
    <?php endforeach; ?>
</ul>
<h2>Payments</h2>
<ul>
    <?php foreach ($order->payments as $payment) : ?>
    <li><?= h($payment->amount) ?></li>
    <?php endforeach; ?>
</ul>
