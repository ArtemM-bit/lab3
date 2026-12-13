<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\Request;
use App\Http\Response;
use App\Repository\OrderRepository;
use JsonException;
use stdClass;

final readonly class OrderController
{
    public function __construct(private OrderRepository $orders)
    {
    }

    public function store(Request $request): Response
    {
        if (strtolower(trim(explode(';', $request->contentType)[0])) !== 'application/json') {
            return Response::json(['error' => 'Очікується application/json'], 415);
        }

        try {
            $payload = json_decode($request->body, flags: JSON_THROW_ON_ERROR, depth: 32);
        } catch (JsonException) {
            return Response::json(['error' => 'Некоректний JSON'], 400);
        }
        if (!$payload instanceof stdClass) {
            return Response::json(['error' => 'Некоректний JSON'], 400);
        }

        $contact = $payload->customer ?? null;
        $customer = [];
        foreach (['name', 'phone', 'email'] as $field) {
            $value = $contact instanceof stdClass ? ($contact->{$field} ?? null) : null;
            $customer[$field] = is_string($value) ? trim($value) : '';
        }
        $customer['phone'] = preg_replace('/[\s()\-]/u', '', $customer['phone']);
        $errors = [];
        if (!preg_match('/^[^\r\n]{2,100}$/uD', $customer['name'])) {
            $errors['name'] = 'Вкажи ім’я від 2 до 100 символів.';
        }
        if (!preg_match('/^\+?[0-9]{10,15}$/D', $customer['phone'])) {
            $errors['phone'] = 'Вкажи телефон із 10–15 цифрами.';
        }
        if (strlen($customer['email']) > 254 || !filter_var($customer['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Вкажи коректну електронну пошту.';
        }

        $items = $payload->items ?? null;
        $validatedItems = [];
        $seen = [];
        if (!is_array($items) || count($items) === 0) {
            $errors['items'] = 'Додай товари до кошика.';
        } elseif (count($items) > 100) {
            $errors['items'] = 'Замовлення може містити до 100 різних товарів.';
        } else {
            foreach ($items as $item) {
                if (!$item instanceof stdClass
                    || !is_string($item->productId ?? null)
                    || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $item->productId)
                    || !is_int($item->quantity ?? null)
                    || $item->quantity < 1
                    || $item->quantity > 99
                    || isset($seen[$item->productId])
                ) {
                    $errors['items'] = 'Перевір товари кошика: без повторів, кількість від 1 до 99.';
                    break;
                }
                $seen[$item->productId] = true;
                $validatedItems[] = ['productId' => $item->productId, 'quantity' => $item->quantity];
            }
        }

        if ($errors !== []) {
            return Response::json(['error' => 'Перевір дані замовлення', 'errors' => $errors], 422);
        }

        $order = $this->orders->create($customer, $validatedItems);
        return $order === null
            ? Response::json([
                'error' => 'Перевір дані замовлення',
                'errors' => ['items' => 'Деяких товарів уже немає в меню. Онови каталог.'],
            ], 422)
            : Response::json($order, 201);
    }
}
