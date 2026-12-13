<?php

declare(strict_types=1);

namespace App\Repository;

use App\Database;
use Throwable;

final readonly class ProductRepository
{
    public function __construct(private Database $database)
    {
    }

    public function all(?string $category = null): array
    {
        $sql = 'SELECT id, name, description, price, category, image FROM products';
        if ($category !== null) {
            $sql .= ' WHERE category = :category';
        }
        $sql .= ' ORDER BY sort_order ASC, id ASC';

        $statement = $this->database->connection()->prepare($sql);
        $statement->execute($category === null ? [] : ['category' => $category]);

        return array_map(self::hydrate(...), $statement->fetchAll());
    }

    public function find(string $id): ?array
    {
        $statement = $this->database->connection()->prepare(
            'SELECT id, name, description, price, category, image FROM products WHERE id = :id',
        );
        $statement->execute(['id' => $id]);
        $product = $statement->fetch();

        return $product === false ? null : self::hydrate($product);
    }

    public function seed(array $products): void
    {
        $pdo = $this->database->connection();
        $pdo->beginTransaction();

        try {
            $statement = $pdo->prepare(
                'INSERT INTO products (id, name, description, price, category, image, sort_order)
                 VALUES (:id, :name, :description, :price, :category, :image, :sort_order)
                 ON CONFLICT(id) DO NOTHING',
            );

            foreach ($products as $product) {
                $statement->execute($product);
            }

            $pdo->commit();
        } catch (Throwable $error) {
            $pdo->rollBack();
            throw $error;
        }
    }

    private static function hydrate(array $product): array
    {
        $product['id'] = (string) $product['id'];
        $product['price'] = (int) $product['price'];

        return $product;
    }
}
