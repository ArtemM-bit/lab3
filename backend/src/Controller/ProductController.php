<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\Request;
use App\Http\Response;
use App\Repository\ProductRepository;

final readonly class ProductController
{
    public function __construct(private ProductRepository $products)
    {
    }

    public function index(Request $request): Response
    {
        $category = $request->query['category'] ?? null;

        if ($category !== null) {
            if (!is_string($category) || trim($category) === '') {
                return Response::json(['error' => 'Некоректний параметр category'], 400);
            }
            $category = trim($category);
        }

        return Response::json($this->products->all($category));
    }

    public function show(Request $request, string $id): Response
    {
        $product = preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $id)
            ? $this->products->find($id)
            : null;

        return $product === null
            ? Response::json(['error' => 'Товар не знайдено'], 404)
            : Response::json($product);
    }
}
