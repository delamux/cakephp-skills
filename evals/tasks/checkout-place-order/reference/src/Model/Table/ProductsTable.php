<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Domain\Orders\OutOfStockException;
use Cake\ORM\Table;
use Cake\Validation\Validator;

class ProductsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('products');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->hasMany('OrderItems', ['foreignKey' => 'product_id']);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->scalar('sku')
            ->maxLength('sku', 64)
            ->requirePresence('sku', 'create')
            ->notEmptyString('sku');
        $validator
            ->scalar('name')
            ->maxLength('name', 255)
            ->requirePresence('name', 'create')
            ->notEmptyString('name');
        $validator
            ->decimal('price')
            ->requirePresence('price', 'create')
            ->notEmptyString('price');
        $validator
            ->integer('stock')
            ->notEmptyString('stock');

        return $validator;
    }

    /**
     * Current price of each product, keyed by product id.
     *
     * @param list<int|string> $ids
     * @return array<int, string>
     */
    public function pricesFor(array $ids): array
    {
        return $this->find('list', keyField: 'id', valueField: 'price')
            ->where([$this->aliasField('id') . ' IN' => $ids ?: [0]])
            ->toArray();
    }

    /**
     * Takes the quantities out of stock; throws when any product lacks stock (the caller's transaction rolls back).
     *
     * @param list<array{product_id: int|string, quantity: int|string}> $items
     * @throws \App\Domain\Orders\OutOfStockException
     */
    public function decrementStock(array $items): void
    {
        foreach ($items as $item) {
            $quantity = (int)$item['quantity'];
            $updated = $this->updateQuery()
                ->set(['stock = stock - ' . $quantity])
                ->where(['id' => (int)$item['product_id'], 'stock >=' => $quantity])
                ->rowCountAndClose();
            if ($updated !== 1) {
                throw new OutOfStockException(sprintf('Product %d is out of stock', (int)$item['product_id']));
            }
        }
    }
}
