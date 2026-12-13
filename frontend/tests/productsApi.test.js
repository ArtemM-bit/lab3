import assert from 'node:assert/strict'
import { test } from 'node:test'
import { fetchProducts } from '../src/services/productsApi.js'

const product = {
  id: 'flat-white',
  name: 'Флет вайт',
  description: 'Подвійний еспресо, ніжне молоко',
  price: 95,
  category: 'Кава',
  image: '/images/products/flat-white.jpg',
}

test('loads the catalog and resolves photographs against the API origin', async (t) => {
  t.mock.method(globalThis, 'fetch', async (url, options) => {
    assert.equal(url, 'http://localhost:8000/api/products')
    assert.equal(options.headers.Accept, 'application/json')
    return Response.json([product])
  })
  assert.deepEqual(await fetchProducts(), [
    { ...product, image: 'http://localhost:8000/images/products/flat-white.jpg' },
  ])
})

test('accepts a successfully loaded empty catalog', async (t) => {
  t.mock.method(globalThis, 'fetch', async () => Response.json([]))
  assert.deepEqual(await fetchProducts(), [])
})

test('reports a network failure without substituting a local catalog', async (t) => {
  t.mock.method(globalThis, 'fetch', async () => {
    throw new TypeError('fetch failed')
  })
  await assert.rejects(fetchProducts, /Не вдалося з’єднатися/)
})

test('reports HTTP errors even if their body is valid JSON', async (t) => {
  t.mock.method(globalThis, 'fetch', async () => Response.json([], { status: 500 }))
  await assert.rejects(fetchProducts, /500/)
})

test('rejects an HTML response instead of treating it as an empty catalog', async (t) => {
  t.mock.method(globalThis, 'fetch', async () => new Response('<html>Error</html>'))
  await assert.rejects(fetchProducts, /некоректні дані/)
})

test('rejects an envelope, invalid products and duplicate IDs', async (t) => {
  for (const payload of [
    { products: [product] },
    [null],
    [{ ...product, price: '95' }],
    [{ ...product, price: -1 }],
    [{ ...product, image: 'javascript:alert(1)' }],
    [product, product],
  ]) {
    const mock = t.mock.method(globalThis, 'fetch', async () => Response.json(payload))
    await assert.rejects(fetchProducts, /некоректні дані/)
    mock.mock.restore()
  }
})
