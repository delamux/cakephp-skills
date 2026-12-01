<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * @property int $id
 * @property int $order_id
 * @property string $amount
 * @property \Cake\I18n\DateTime $created
 *
 * @property \App\Model\Entity\Order $order
 */
class Payment extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'order_id' => true,
        'amount' => true,
        'created' => true,
        'order' => true,
    ];
}
