<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class CreateOrders extends BaseMigration
{
    public function change(): void
    {
        $this->table('orders')
            ->addColumn('customer_email', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('status', 'string', ['limit' => 20, 'default' => 'pending', 'null' => false])
            ->addColumn('total', 'decimal', ['precision' => 10, 'scale' => 2, 'default' => 0, 'null' => false])
            ->addColumn('created', 'datetime', ['null' => false])
            ->addColumn('modified', 'datetime', ['null' => false])
            ->create();
    }
}
