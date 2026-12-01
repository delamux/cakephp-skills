<?php
declare(strict_types=1);

namespace App\Domain\Orders;

use App\Model\Entity\Order;

/**
 * Subtotal, tax and total of an order, computed in integer cents.
 */
final readonly class OrderTotals
{
    private const TAX_RATE_PERCENT = 7;

    private function __construct(
        public int $subtotalCents,
        public int $taxCents,
    ) {
    }

    public static function forOrder(Order $order): self
    {
        $subtotal = 0;
        foreach ($order->order_items as $item) {
            $subtotal += $item->quantity * (int)round((float)$item->unit_price * 100);
        }

        // Half up on the exact product: (subtotal * 7 + 50) / 100, in integers.
        return new self($subtotal, intdiv($subtotal * self::TAX_RATE_PERCENT + 50, 100));
    }

    /**
     * @return array{subtotal: string, tax: string, total: string}
     */
    public function toArray(): array
    {
        return [
            'subtotal' => self::format($this->subtotalCents),
            'tax' => self::format($this->taxCents),
            'total' => self::format($this->subtotalCents + $this->taxCents),
        ];
    }

    private static function format(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
