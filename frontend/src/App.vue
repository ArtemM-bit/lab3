<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import brandLogo from './assets/amazon-coffee.svg'
import heroCoffeeImage from './assets/hero-coffee.jpg'
import CartItem from './components/CartItem.vue'
import ProductCard from './components/ProductCard.vue'
import { fetchProducts } from './services/productsApi.js'
import { createOrder } from './services/ordersApi.js'

const CART_STORAGE_KEY = 'kava-kolo-cart'
const products = ref([])
const catalogLoading = ref(true)
const catalogReady = ref(false)
const catalogError = ref('')
const storageError = ref('')
const searchQuery = ref('')
const selectedCategory = ref('Усі')
const sortOrder = ref('featured')
const orderConfirmation = ref(null)
const isSubmitting = ref(false)
const fieldErrors = ref({})
const orderError = ref('')

function loadCart() {
  try {
    const savedCart = localStorage.getItem(CART_STORAGE_KEY)
    if (!savedCart) return []

    const parsedCart = JSON.parse(savedCart)
    if (!Array.isArray(parsedCart)) {
      throw new TypeError('Збережений кошик має неправильний формат.')
    }

    return parsedCart
      .filter(
        (item) =>
          typeof item?.productId === 'string' &&
          Number.isSafeInteger(item.quantity) &&
          item.quantity > 0,
      )
      .map(({ productId, quantity }) => ({ productId, quantity }))
  } catch (error) {
    console.error('Не вдалося прочитати кошик із localStorage.', error)
    storageError.value = 'Не вдалося відновити кошик. Починаємо з порожнього.'
    return []
  }
}

const cart = ref(loadCart())
const customer = ref({ name: '', phone: '', email: '' })
const categories = computed(() => ['Усі', ...new Set(products.value.map((product) => product.category))])

async function loadProducts() {
  catalogLoading.value = true
  catalogError.value = ''

  try {
    const loadedProducts = await fetchProducts()
    products.value = loadedProducts
    const knownIds = new Set(loadedProducts.map((product) => product.id))
    cart.value = cart.value.filter((item) => knownIds.has(item.productId))
    catalogReady.value = true
  } catch (error) {
    catalogError.value = error.message
    catalogReady.value = false
  } finally {
    catalogLoading.value = false
  }
}

onMounted(loadProducts)

const visibleProducts = computed(() => {
  const query = searchQuery.value.trim().toLocaleLowerCase('uk')
  const matchingProducts = products.value.filter((product) => {
    const matchesCategory =
      selectedCategory.value === 'Усі' || product.category === selectedCategory.value
    const matchesName = product.name.toLocaleLowerCase('uk').includes(query)
    return matchesCategory && matchesName
  })

  if (sortOrder.value === 'price-asc') {
    return [...matchingProducts].sort((a, b) => a.price - b.price)
  }
  if (sortOrder.value === 'price-desc') {
    return [...matchingProducts].sort((a, b) => b.price - a.price)
  }
  return matchingProducts
})

const cartItems = computed(() =>
  cart.value
    .map((item) => {
      const product = products.value.find((entry) => entry.id === item.productId)
      return product ? { ...product, quantity: item.quantity } : null
    })
    .filter(Boolean),
)
const cartCount = computed(() => cart.value.reduce((sum, item) => sum + item.quantity, 0))
const cartTotal = computed(() =>
  cartItems.value.reduce((sum, item) => sum + item.price * item.quantity, 0),
)
const formatPrice = (price) =>
  new Intl.NumberFormat('uk-UA', { style: 'currency', currency: 'UAH', maximumFractionDigits: 0 }).format(
    price,
  )

function addToCart(productId) {
  if (isSubmitting.value || !catalogReady.value || !products.value.some((product) => product.id === productId)) return

  const existingItem = cart.value.find((item) => item.productId === productId)
  if (existingItem?.quantity >= 99) {
    fieldErrors.value.items = 'Для одного товару можна замовити до 99 одиниць.'
    return
  }
  if (existingItem) {
    existingItem.quantity += 1
  } else {
    cart.value.push({ productId, quantity: 1 })
  }
  orderConfirmation.value = null
  orderError.value = ''
  fieldErrors.value.items = ''
}

function changeQuantity(productId, amount) {
  if (isSubmitting.value) return
  const item = cart.value.find((entry) => entry.productId === productId)
  if (!item || (amount > 0 && item.quantity >= 99)) return

  item.quantity += amount
  if (item.quantity <= 0) removeFromCart(productId)
  fieldErrors.value.items = ''
}

function removeFromCart(productId) {
  if (isSubmitting.value) return
  cart.value = cart.value.filter((item) => item.productId !== productId)
  fieldErrors.value.items = ''
}

async function submitOrder() {
  if (isSubmitting.value) return
  if (!catalogReady.value || catalogLoading.value) {
    orderError.value = 'Дочекайся завантаження меню, щоб оформити замовлення.'
    return
  }

  if (!cart.value.length) {
    orderError.value = 'Додайте товари до кошика, щоб оформити замовлення.'
    return
  }

  orderError.value = ''
  fieldErrors.value = {}
  orderConfirmation.value = null
  isSubmitting.value = true
  try {
    orderConfirmation.value = await createOrder(customer.value, cart.value)
    cart.value = []
    customer.value = { name: '', phone: '', email: '' }
  } catch (error) {
    orderError.value = error.message
    fieldErrors.value = error.errors ?? {}
  } finally {
    isSubmitting.value = false
  }
}

watch(
  cart,
  (updatedCart) => {
    try {
      localStorage.setItem(CART_STORAGE_KEY, JSON.stringify(updatedCart))
      storageError.value = ''
    } catch (error) {
      console.error('Не вдалося зберегти кошик у localStorage.', error)
      storageError.value = 'Кошик оновлено, але його не вдалося зберегти на цьому пристрої.'
    }
  },
  { deep: true },
)
</script>

<template>
  <div class="page-shell">
    <header class="site-header">
      <a class="brand" href="#" aria-label="Amazon Coffee — на головну">
        <img class="brand-mark" :src="brandLogo" alt="" aria-hidden="true" />
        <span class="brand-name">Amazon <span class="brand-subtitle">Coffee</span></span>
      </a>
      <nav class="main-nav" aria-label="Головна навігація">
        <a href="#catalog">Меню</a>
        <a href="#about">Наша історія</a>
      </nav>
      <a class="header-cart" href="#cart" aria-label="Перейти до кошика">
        <span aria-hidden="true">Кошик</span>
        <span class="cart-badge">{{ cartCount }}</span>
      </a>
    </header>

    <main>
      <section id="about" class="hero">
        <div class="hero-copy">
          <p class="eyebrow"><span class="eyebrow-line"></span> КАВА, ЩО ОБ’ЄДНУЄ</p>
          <h1>Твоя маленька<br />пауза <em>посеред дня.</em></h1>
          <p class="hero-description">
            Від зерна до останнього ковтка — добираємо найкраще, щоб кожна зустріч була особливою.
          </p>
          <a class="button button-dark" href="#catalog">Обрати щось смачне <span aria-hidden="true">↗</span></a>
          <div class="hero-note"><span class="note-stars" aria-hidden="true">★★★★★</span> 4.9 — нас обирають щодня</div>
        </div>
        <div class="hero-visual">
          <img
            :src="heroCoffeeImage"
            alt="Свіжозварена кава у затишній кав'ярні"
          />
          <div class="hero-sticker"><span>свіже</span><strong>щодня</strong></div>
          <div class="hero-caption">Добра кава —<br />добрий привід.</div>
        </div>
      </section>

      <section id="catalog" class="shop-section">
        <div class="section-heading">
          <div>
            <p class="eyebrow"><span class="eyebrow-line"></span> ТРОХИ ТЕПЛА В ТВОЄМУ ДНІ</p>
            <h2>Що сьогодні <em>до смаку?</em></h2>
          </div>
          <p class="section-intro">Обирай улюблене — ми вже готуємо.</p>
        </div>

        <div class="shop-layout">
          <div class="catalog" :aria-busy="catalogLoading">
            <div class="catalog-tools">
              <label class="search-field">
                <span class="search-icon" aria-hidden="true">⌕</span>
                <input
                  v-model="searchQuery"
                  type="search"
                  :disabled="!catalogReady || catalogLoading"
                  aria-label="Пошук за назвою"
                  placeholder="Знайти у меню..."
                />
              </label>
              <label class="sort-field">
                <select
                  v-model="sortOrder"
                  aria-label="Сортувати товари"
                  :disabled="!catalogReady || catalogLoading"
                >
                  <option value="featured">Спочатку популярне</option>
                  <option value="price-asc">Від дешевших</option>
                  <option value="price-desc">Від дорожчих</option>
                </select>
              </label>
            </div>

            <div class="category-list" aria-label="Фільтр за категорією">
              <button
                v-for="category in categories"
                :key="category"
                class="category-chip"
                :class="{ 'is-active': selectedCategory === category }"
                type="button"
                :disabled="!catalogReady || catalogLoading"
                :aria-pressed="selectedCategory === category"
                @click="selectedCategory = category"
              >
                {{ category }}
              </button>
            </div>

            <div v-if="catalogLoading" class="empty-state" role="status">
              <h3>Завантажуємо меню…</h3>
            </div>
            <div v-else-if="catalogError" class="empty-state" role="alert">
              <h3>Меню тимчасово недоступне</h3>
              <p>{{ catalogError }}</p>
              <button class="button button-dark" type="button" @click="loadProducts">
                Спробувати ще раз
              </button>
            </div>
            <template v-else>
              <p class="result-count">Знайшли для тебе: <strong>{{ visibleProducts.length }} позицій</strong></p>
              <div v-if="visibleProducts.length" class="product-grid">
                <ProductCard
                  v-for="product in visibleProducts"
                  :key="product.id"
                  :product="product"
                  :disabled="isSubmitting"
                  @add="addToCart"
                />
              </div>
              <div v-else-if="!products.length" class="empty-state">
                <h3>Меню поки порожнє</h3>
                <p>Товари з’являться згодом.</p>
              </div>
              <div v-else class="empty-state search-empty">
                <span class="empty-icon" aria-hidden="true">⌕</span>
                <h3>Нічого не знайшлося</h3>
                <p>Спробуй іншу назву або обери іншу категорію.</p>
                <button
                  class="text-button"
                  type="button"
                  @click="searchQuery = ''; selectedCategory = 'Усі'"
                >
                  Скинути фільтри
                </button>
              </div>
            </template>
          </div>

          <aside id="cart" class="cart-panel">
            <div class="cart-heading">
              <div>
                <p class="eyebrow">ТВОЄ ЗАМОВЛЕННЯ</p>
                <h2>Кошик <span>({{ cartCount }})</span></h2>
              </div>
              <span class="cart-bag" aria-hidden="true">⌑</span>
            </div>

            <div v-if="storageError" class="notice notice-error" role="status">{{ storageError }}</div>
            <div v-if="orderConfirmation" class="notice notice-success" role="status">
              Дякуємо! Замовлення № {{ orderConfirmation.id }} прийнято.
              Сума: {{ formatPrice(orderConfirmation.total) }}.
            </div>
            <div v-if="orderError" class="notice notice-error" role="alert">{{ orderError }}</div>

            <div v-if="!catalogReady || catalogLoading" class="empty-state" role="status">
              <h3>{{ catalogError ? 'Кошик збережено' : 'Відновлюємо кошик…' }}</h3>
              <p>Товари кошика стануть доступними після завантаження меню.</p>
            </div>
            <div v-else-if="cartItems.length" class="cart-items">
              <CartItem
                v-for="item in cartItems"
                :key="item.id"
                :item="item"
                :disabled="isSubmitting"
                @increase="changeQuantity(item.id, 1)"
                @decrease="changeQuantity(item.id, -1)"
                @remove="removeFromCart(item.id)"
              />
            </div>
            <div v-else class="empty-state cart-empty">
              <span class="empty-icon" aria-hidden="true">♡</span>
              <h3>Тут поки порожньо</h3>
              <p>Додай щось смачненьке — і ми подбаємо про решту.</p>
            </div>

            <div class="cart-total">
              <span>Разом</span>
              <strong>{{ catalogReady && !catalogLoading ? formatPrice(cartTotal) : '—' }}</strong>
            </div>

            <form class="checkout-form" :aria-busy="isSubmitting" @submit.prevent="submitOrder">
              <p class="form-title">Оформити замовлення</p>
              <p v-if="fieldErrors.items" class="field-error" role="alert">{{ fieldErrors.items }}</p>
              <label>
                <span>Твоє ім’я</span>
                <input
                  v-model.trim="customer.name"
                  type="text"
                  name="name"
                  autocomplete="name"
                  placeholder="Наприклад, Олена"
                  required
                  minlength="2"
                  maxlength="100"
                  :disabled="isSubmitting"
                  :aria-invalid="Boolean(fieldErrors.name)"
                  :aria-describedby="fieldErrors.name ? 'order-name-error' : undefined"
                  @input="fieldErrors.name = ''"
                />
              </label>
              <p v-if="fieldErrors.name" id="order-name-error" class="field-error">{{ fieldErrors.name }}</p>
              <label>
                <span>Номер телефону</span>
                <input
                  v-model.trim="customer.phone"
                  type="tel"
                  name="phone"
                  autocomplete="tel"
                  placeholder="+380 00 000 00 00"
                  pattern="\+?[\s\(\)\-]*(?:[0-9][\s\(\)\-]*){10,15}"
                  title="Введи номер телефону від 10 до 15 цифр"
                  required
                  maxlength="64"
                  :disabled="isSubmitting"
                  :aria-invalid="Boolean(fieldErrors.phone)"
                  :aria-describedby="fieldErrors.phone ? 'order-phone-error' : undefined"
                  @input="fieldErrors.phone = ''"
                />
              </label>
              <p v-if="fieldErrors.phone" id="order-phone-error" class="field-error">{{ fieldErrors.phone }}</p>
              <label>
                <span>Електронна пошта</span>
                <input
                  v-model.trim="customer.email"
                  type="email"
                  name="email"
                  autocomplete="email"
                  placeholder="name@example.com"
                  required
                  maxlength="254"
                  :disabled="isSubmitting"
                  :aria-invalid="Boolean(fieldErrors.email)"
                  :aria-describedby="fieldErrors.email ? 'order-email-error' : undefined"
                  @input="fieldErrors.email = ''"
                />
              </label>
              <p v-if="fieldErrors.email" id="order-email-error" class="field-error">{{ fieldErrors.email }}</p>
              <button
                class="button button-dark checkout-button"
                type="submit"
                :disabled="!cartCount || !catalogReady || catalogLoading || isSubmitting"
              >
                {{ isSubmitting ? 'Надсилаємо…' : 'Замовити' }} <span aria-hidden="true">↗</span>
              </button>
            </form>
          </aside>
        </div>
      </section>
    </main>

    <footer class="site-footer">
      <a class="brand footer-brand" href="#" aria-label="Amazon Coffee — на головну">
        <img class="brand-mark" :src="brandLogo" alt="" aria-hidden="true" />
        <span class="brand-name">Amazon <span class="brand-subtitle">Coffee</span></span>
      </a>
      <p>Місце, де кава стає приводом бути ближче.</p>
      <span>© 2026 Amazon Coffee. З теплом, для тебе.</span>
    </footer>
  </div>
</template>
