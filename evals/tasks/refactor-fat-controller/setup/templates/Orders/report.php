<?php
/**
 * @var \App\View\AppView $this
 * @var iterable<\App\Model\Entity\Order> $orders
 * @var string $from
 */
?>
<h1>Paid orders since <?= h($from) ?></h1>
<ul>
    <?php foreach ($orders as $order) : ?>
    <li class="order-<?= h((string)$order->id) ?>"><?= h($order->customer_email) ?>: <?= h($order->total) ?></li>
    <?php endforeach; ?>
</ul>
