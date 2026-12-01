<?php
declare(strict_types=1);

namespace App\Mailer;

use App\Model\Entity\Order;
use Cake\Mailer\Mailer;

class OrderMailer extends Mailer
{
    public function confirmation(Order $order): void
    {
        $this
            ->setTo($order->customer_email)
            ->setSubject(sprintf('Order #%d confirmed', $order->id))
            ->setEmailFormat('text')
            ->setViewVars(['order' => $order]);
    }
}
