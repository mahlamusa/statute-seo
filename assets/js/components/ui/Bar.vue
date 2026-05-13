<script setup>
import { computed } from 'vue'

const props = defineProps({
  value: { type: Number, required: true },
  tone: { type: String, default: '' },
})

const clamped = computed(() => Math.max(0, Math.min(100, props.value || 0)))
const fillStyle = computed(() => ({
  width: `${clamped.value}%`,
  background: props.tone || 'var(--accent)',
}))
</script>

<template>
  <div class="bar">
    <div class="bar__fill" :style="fillStyle" />
  </div>
</template>
