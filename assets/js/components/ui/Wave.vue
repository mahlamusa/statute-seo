<script setup>
import { computed } from 'vue'

const props = defineProps({
  data: { type: Array, default: () => [] },
  h: { type: Number, default: 64 },
  color: { type: String, default: 'var(--accent)' },
  muted: { type: String, default: 'var(--line-2)' },
})

const safeData = computed(() => (props.data && props.data.length ? props.data : [0]))

const bars = computed(() => {
  const data = safeData.value
  const max = Math.max(...data, 1)
  const barW = 100 / data.length
  const h = props.h
  return data.map((v, i) => {
    const bh = Math.max(2, (v / max) * (h - 4))
    return {
      x: i * barW + barW * 0.15,
      y: (h - bh) / 2,
      width: barW * 0.7,
      height: bh,
      fill: v > 0 ? props.color : props.muted,
    }
  })
})
</script>

<template>
  <svg
    class="wave"
    :viewBox="`0 0 100 ${props.h}`"
    preserveAspectRatio="none"
    :height="props.h"
  >
    <rect
      v-for="(bar, i) in bars"
      :key="i"
      :x="bar.x"
      :y="bar.y"
      :width="bar.width"
      :height="bar.height"
      :fill="bar.fill"
      rx="0.6"
    />
  </svg>
</template>
