<?php

declare(strict_types=1);

namespace App\Repository;

use App\Database;
use Throwable;

final readonly class OrderRepository
{
    public function __construct(private Database $database, private ProductRepository $products)
    {
    }

    public function create(array $customer, array $items): ?array
    {
        $pdo = $this->database->connection();
        $pdo->prepare('PRAGMA foreign_keys = ON')->execute();
        $pdo->beginTransaction();

        try {
            $lines = [];
            $total = 0;
            foreach ($items as $item) {
                $product = $this->products->find($item['productId']);
                if ($product === null) {
                    $pdo->rollBack();
                    return null;
                }
                $total += $product['price'] * $item['quantity'];
                $lines[] = [
                    'product_id' => $product['id'],
                    'product_name' => $product['name'],
                    'unit_price' => $product['price'],
                    'quantity' => $item['quantity'],
                ];
            }

            $pdo->prepare(
                'INSERT INTO orders (customer_name, phone, email, total) VALUES (:name, :phone, :email, :total)',
            )->execute([...$customer, 'total' => $total]);
            $id = (int) $pdo->lastInsertId();
            $statement = $pdo->prepare(
                'INSERT INTO order_items (order_id, product_id, product_name, unit_price, quantity)
                 VALUES (:order_id, :product_id, :product_name, :unit_price, :quantity)',
            );
            foreach ($lines as $line) {
                $statement->execute(['order_id' => $id, ...$line]);
            }

            $pdo->commit();
            return ['id' => $id, 'total' => $total];
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }
}
