<script setup>
import { computed } from 'vue'

const props = defineProps({
  value: { type: Number, required: true },
  size: { type: Number, default: 140 },
  stroke: { type: Number, default: 10 },
  label: { type: String, default: 'Score' },
  tone: { type: String, default: '' },
})

const radius = computed(() => (props.size - props.stroke) / 2)
const circumference = computed(() => 2 * Math.PI * radius.value)
const clamped = computed(() => Math.max(0, Math.min(100, props.value || 0)))
const dashOffset = computed(() => circumference.value * (1 - clamped.value / 100))
const fillColor = computed(() => {
  if (props.tone) return props.tone
  if (clamped.value >= 70) return 'var(--green)'
  if (clamped.value >= 40) return 'var(--gold)'
  return 'var(--accent)'
})
const numFontSize = computed(() => `${props.size * 0.32}px`)
</script>

<template>
  <span class="ring" :style="{ width: `${props.size}px`, height: `${props.size}px` }">
    <svg :width="props.size" :height="props.size">
      <circle
        :cx="props.size / 2"
        :cy="props.size / 2"
        :r="radius"
        stroke="var(--line)"
        :stroke-width="props.stroke"
        fill="none"
      />
      <circle
        :cx="props.size / 2"
        :cy="props.size / 2"
        :r="radius"
        :stroke="fillColor"
        :stroke-width="props.stroke"
        fill="none"
        stroke-linecap="round"
        :stroke-dasharray="circumference"
        :stroke-dashoffset="dashOffset"
        style="transition: stroke-dashoffset 0.8s ease-out"
      />
    </svg>
    <span class="ring__num" :style="{ fontSize: numFontSize }">
      {{ clamped }}
      <small>{{ props.label }}</small>
    </span>
  </span>
</template>
