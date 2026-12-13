import { apiBaseUrl } from './api.js'

export class OrderError extends Error {
  constructor(message, errors = {}) {
    super(message)
    this.errors = errors
  }
}

export async function createOrder(customer, items) {
  const controller = new AbortController()
  const timeout = setTimeout(() => controller.abort(), 10_000)

  try {
    let response
    try {
      response = await fetch(`${apiBaseUrl}/orders`, {
        method: 'POST',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
        signal: controller.signal,
        body: JSON.stringify({
          customer: { name: customer.name, phone: customer.phone, email: customer.email },
          items: items.map(({ productId, quantity }) => ({ productId, quantity })),
        }),
      })
    } catch {
      throw new OrderError('Не вдалося надіслати замовлення. Перевір підключення та спробуй ще раз.')
    }

    let data
    try {
      data = await response.json()
    } catch {
      throw new OrderError('Сервер повернув некоректну відповідь. Дані замовлення збережено у формі.')
    }

    if (!response.ok) {
      const errors = {}
      for (const field of ['name', 'phone', 'email', 'items']) {
        if (typeof data?.errors?.[field] === 'string') errors[field] = data.errors[field]
      }
      throw new OrderError(
        typeof data?.error === 'string' ? data.error : 'Не вдалося оформити замовлення. Спробуй ще раз.',
        errors,
      )
    }

    if (
      response.status !== 201 ||
      !Number.isSafeInteger(data?.id) ||
      data.id <= 0 ||
      !Number.isSafeInteger(data?.total) ||
      data.total < 0
    ) {
      throw new OrderError('Сервер не підтвердив замовлення. Дані збережено у формі.')
    }

    return { id: data.id, total: data.total }
  } finally {
    clearTimeout(timeout)
  }
}
