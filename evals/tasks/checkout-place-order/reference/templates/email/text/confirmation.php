<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Order $order
 */
?>
Your order #<?= (int)$order->id ?> is confirmed. Total: <?= h($order->total) ?>
