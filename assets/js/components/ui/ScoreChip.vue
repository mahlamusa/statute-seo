<script setup>
import { computed } from 'vue'
import { __ } from '@wordpress/i18n'

const props = defineProps({
  value: { type: [Number, null], default: null },
  size: { type: String, default: 'sm' },
})

const SCORE_BANDS = [
  { min: 90, label: __( 'Excellent', 'statute-seo' ),  tone: 'var(--green)', soft: 'color-mix(in oklab, var(--green) 10%, transparent)' },
  { min: 70, label: __( 'Good', 'statute-seo' ),       tone: 'var(--green)', soft: 'color-mix(in oklab, var(--green) 8%, transparent)' },
  { min: 50, label: __( 'Needs work', 'statute-seo' ), tone: 'var(--gold)',  soft: 'color-mix(in oklab, var(--gold) 12%, transparent)' },
  { min: 30, label: __( 'Poor', 'statute-seo' ),       tone: '#b56a14',      soft: 'color-mix(in oklab, #b56a14 12%, transparent)' },
  { min: 0,  label: __( 'Critical', 'statute-seo' ),   tone: 'var(--red)',   soft: 'color-mix(in oklab, var(--red) 12%, transparent)' },
]

const NO_DATA = { label: __( 'No data', 'statute-seo' ), tone: 'var(--ink-3)', soft: 'var(--surface-2)' }

const dim = computed(() => (props.size === 'lg' ? 22 : props.size === 'md' ? 18 : 16))
const stroke = computed(() => (props.size === 'lg' ? 3 : 2.5))
const radius = computed(() => (dim.value - stroke.value) / 2)
const circumference = computed(() => 2 * Math.PI * radius.value)

const clamped = computed(() => {
  if (props.value == null) return 0
  return Math.max(0, Math.min(100, props.value))
})
const offset = computed(() => circumference.value * (1 - clamped.value / 100))

const band = computed(() => {
  if (props.value == null) return NO_DATA
  return SCORE_BANDS.find((b) => props.value >= b.min) || NO_DATA
})

const display = computed(() => (props.value == null ? '—' : props.value))

const chipStyle = computed(() => ({
  background: band.value.soft,
  color: band.value.tone,
  borderColor: `color-mix(in oklab, ${band.value.tone} 28%, transparent)`,
}))
</script>

<template>
  <span class="score-chip" :style="chipStyle">
    <span class="score-chip__ring" :style="{ width: `${dim}px`, height: `${dim}px` }">
      <svg :width="dim" :height="dim">
        <circle
          :cx="dim / 2"
          :cy="dim / 2"
          :r="radius"
          stroke="currentColor"
          stroke-opacity="0.18"
          :stroke-width="stroke"
          fill="none"
        />
        <circle
          :cx="dim / 2"
          :cy="dim / 2"
          :r="radius"
          stroke="currentColor"
          :stroke-width="stroke"
          fill="none"
          stroke-linecap="round"
          :stroke-dasharray="circumference"
          :stroke-dashoffset="offset"
          :transform="`rotate(-90 ${dim / 2} ${dim / 2})`"
          style="transition: stroke-dashoffset 0.6s ease-out"
        />
      </svg>
    </span>
    <span class="score-chip__num mono">{{ display }}</span>
    <span class="score-chip__lbl">{{ band.label }}</span>
  </span>
</template>

<style>
.statute-seo-app-container .score-chip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 3px 9px 3px 4px;
  border: 1px solid;
  border-radius: 999px;
  font-size: 11.5px;
  font-weight: 600;
  line-height: 1;
  white-space: nowrap;
  vertical-align: middle;
}
.statute-seo-app-container .score-chip__ring {
  display: inline-grid;
  place-items: center;
}
.statute-seo-app-container .score-chip__num {
  font-size: 11px;
  font-weight: 700;
  letter-spacing: -0.02em;
}
.statute-seo-app-container .score-chip__lbl {
  font-size: 11.5px;
  font-weight: 500;
  opacity: 0.92;
}
</style>
