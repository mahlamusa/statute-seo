<script setup>
import { computed } from 'vue'

const props = defineProps({
  data: { type: Array, default: () => [] },
  w: { type: Number, default: 200 },
  h: { type: Number, default: 44 },
  tone: { type: String, default: 'var(--accent)' },
})

const safeData = computed(() => (props.data && props.data.length ? props.data : [0]))

const gradientId = computed(() => {
  const slug = String(props.tone || '').replace(/[^a-z]/gi, '')
  return `seo-spark-g-${slug || 'accent'}`
})

const paths = computed(() => {
  const data = safeData.value
  const max = Math.max(...data, 1)
  const min = Math.min(...data, 0)
  const span = max - min || 1
  const w = props.w
  const h = props.h
  const len = data.length === 1 ? 1 : data.length - 1
  const points = data.map((v, i) => [
    (i / len) * w,
    h - 4 - ((v - min) / span) * (h - 8),
  ])
  const line = points
    .map((p, i) => (i === 0 ? `M${p[0]},${p[1]}` : `L${p[0]},${p[1]}`))
    .join(' ')
  const area = `${line} L${w},${h} L0,${h} Z`
  return { line, area }
})
</script>

<template>
  <svg
    class="spark"
    :width="props.w"
    :height="props.h"
    :viewBox="`0 0 ${props.w} ${props.h}`"
  >
    <defs>
      <linearGradient :id="gradientId" x1="0" x2="0" y1="0" y2="1">
        <stop offset="0%" :stop-color="props.tone" stop-opacity="0.18" />
        <stop offset="100%" :stop-color="props.tone" stop-opacity="0" />
      </linearGradient>
    </defs>
    <path :d="paths.area" :fill="`url(#${gradientId})`" />
    <path
      :d="paths.line"
      fill="none"
      :stroke="props.tone"
      stroke-width="1.8"
      stroke-linecap="round"
      stroke-linejoin="round"
    />
  </svg>
</template>
