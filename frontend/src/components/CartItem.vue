<script setup>
import fallbackImage from '../assets/image-placeholder.svg'

defineProps({
  item: {
    type: Object,
    required: true,
  },
  disabled: { type: Boolean, default: false },
})

const emit = defineEmits(['increase', 'decrease', 'remove'])

function useFallbackImage(event) {
  event.target.onerror = null
  event.target.src = fallbackImage
}
</script>

<template>
  <article class="cart-item">
    <img :src="item.image" :alt="item.name" @error="useFallbackImage" />
    <div class="cart-item-details">
      <div class="cart-item-title">
        <h3>{{ item.name }}</h3>
        <button
          class="remove-button"
          :disabled="disabled"
          type="button"
          :aria-label="`Видалити ${item.name} з кошика`"
          @click="emit('remove')"
        >
          ×
        </button>
      </div>
      <span class="cart-item-price">{{ item.price }} ₴</span>
      <div class="quantity-control" :aria-label="`Кількість: ${item.quantity}`">
        <button
          type="button"
          :aria-label="`Зменшити кількість ${item.name}`"
          :disabled="disabled"
          @click="emit('decrease')"
        >
          −
        </button>
        <span>{{ item.quantity }}</span>
        <button
          type="button"
          :aria-label="`Збільшити кількість ${item.name}`"
          :disabled="disabled || item.quantity >= 99"
          @click="emit('increase')"
        >
          +
        </button>
      </div>
    </div>
  </article>
</template>
