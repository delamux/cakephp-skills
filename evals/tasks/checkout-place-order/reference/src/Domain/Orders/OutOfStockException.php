<?php
declare(strict_types=1);

namespace App\Domain\Orders;

use RuntimeException;

final class OutOfStockException extends RuntimeException
{
}
