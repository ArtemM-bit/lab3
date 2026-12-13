import assert from 'node:assert/strict'
import { test } from 'node:test'
import { createOrder, OrderError } from '../src/services/ordersApi.js'

const customer = Object.freeze({ name: 'Олена', phone: '+380501234567', email: 'olena@example.com' })
const items = Object.freeze([Object.freeze({ productId: 'flat-white', quantity: 2, price: 1 })])

test('posts contacts and quantities, omits client prices, and reads the server confirmation', async (t) => {
  t.mock.method(globalThis, 'fetch', async (url, options) => {
    assert.equal(url, 'http://localhost:8000/api/orders')
    assert.equal(options.method, 'POST')
    assert.equal(options.headers['Content-Type'], 'application/json')
    assert.deepEqual(JSON.parse(options.body), {
      customer,
      items: [{ productId: 'flat-white', quantity: 2 }],
    })
    return Response.json({ id: 4, total: 190 }, { status: 201 })
  })
  assert.deepEqual(await createOrder(customer, items), { id: 4, total: 190 })
})

test('returns server validation errors for individual form fields', async (t) => {
  t.mock.method(globalThis, 'fetch', async () => Response.json({
    error: 'Перевір дані замовлення',
    errors: { email: 'Вкажи коректну пошту.', items: 'Товар відсутній.', unknown: 'Ignored' },
  }, { status: 422 }))
  await assert.rejects(() => createOrder(customer, items), (error) => {
    assert.ok(error instanceof OrderError)
    assert.deepEqual(error.errors, { email: 'Вкажи коректну пошту.', items: 'Товар відсутній.' })
    return true
  })
})

test('a network failure leaves the submitted input available for retry', async (t) => {
  let requests = 0
  t.mock.method(globalThis, 'fetch', async () => {
    if (++requests === 1) throw new TypeError('Network failed')
    return Response.json({ id: 5, total: 190 }, { status: 201 })
  })
  await assert.rejects(() => createOrder(customer, items), /Не вдалося надіслати/)
  assert.equal(items[0].quantity, 2)
  assert.equal(customer.name, 'Олена')
  assert.deepEqual(await createOrder(customer, items), { id: 5, total: 190 })
})

test('rejects server failures and non-JSON replies', async (t) => {
  const failure = t.mock.method(globalThis, 'fetch', async () => Response.json({ error: 'Внутрішня помилка сервера' }, { status: 500 }))
  await assert.rejects(() => createOrder(customer, items), /Внутрішня помилка сервера/)
  failure.mock.restore()
  t.mock.method(globalThis, 'fetch', async () => new Response('<html>Error</html>', { status: 500 }))
  await assert.rejects(() => createOrder(customer, items), /некоректну відповідь/)
})

test('does not confirm an order without a valid 201 response, ID and numeric total', async (t) => {
  for (const [status, data] of [
    [200, { id: 1, total: 190 }],
    [201, { id: 0, total: 190 }],
    [201, { id: 1, total: '190' }],
    [201, { id: 1, total: -1 }],
    [201, null],
  ]) {
    const mock = t.mock.method(globalThis, 'fetch', async () => Response.json(data, { status }))
    await assert.rejects(() => createOrder(customer, items), /Сервер не підтвердив/)
    mock.mock.restore()
  }
})
