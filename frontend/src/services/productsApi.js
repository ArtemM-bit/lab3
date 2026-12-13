const apiBaseUrl = (import.meta.env?.VITE_API_BASE_URL || 'http://localhost:8000/api').replace(
  /\/+$/,
  '',
)

function isProduct(product) {
  return (
    product !== null &&
    typeof product === 'object' &&
    typeof product.id === 'string' &&
    /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(product.id) &&
    typeof product.name === 'string' &&
    product.name.trim() !== '' &&
    typeof product.description === 'string' &&
    Number.isSafeInteger(product.price) &&
    product.price >= 0 &&
    typeof product.category === 'string' &&
    product.category.trim() !== '' &&
    typeof product.image === 'string' &&
    /^\/images\/products\/[a-z0-9-]+\.jpg$/.test(product.image)
  )
}

export async function fetchProducts() {
  const controller = new AbortController()
  const timeout = setTimeout(() => controller.abort(), 10_000)

  try {
    let response
    try {
      response = await fetch(`${apiBaseUrl}/products`, {
        headers: { Accept: 'application/json' },
        signal: controller.signal,
      })
    } catch {
      throw new Error('Не вдалося з’єднатися з каталогом. Перевір, чи працює сервер.')
    }

    if (!response.ok) {
      throw new Error(`Не вдалося завантажити меню. Код відповіді сервера: ${response.status}.`)
    }

    let products
    try {
      products = await response.json()
    } catch {
      throw new Error('Сервер повернув некоректні дані каталогу.')
    }

    if (
      !Array.isArray(products) ||
      !products.every(isProduct) ||
      new Set(products.map((product) => product.id)).size !== products.length
    ) {
      throw new Error('Сервер повернув некоректні дані каталогу.')
    }

    return products.map((product) => ({
      ...product,
      image: new URL(product.image, apiBaseUrl).href,
    }))
  } finally {
    clearTimeout(timeout)
  }
}
