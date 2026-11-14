<script setup>
import { computed } from 'vue'
import { __, sprintf, _n } from '@wordpress/i18n'

const props = defineProps({
  title: { type: String, default: '' },
  description: { type: String, default: '' },
  url: { type: String, default: () => (window.statuteSeoConfig?.homeUrl || '') },
})

/**
 * Interpolate plugin template variables with realistic sample values so the
 * preview reads as a rendered SERP result instead of a literal template.
 *
 * @param {string} text Raw template with %placeholders%.
 * @returns {string} Text with placeholders replaced.
 */
function interpolateVariables(text) {
  if (!text) return ''
  const config = window.statuteSeoConfig || {}
  const homeUrl = config.homeUrl || ''
  let hostname = ''
  try {
    hostname = new URL(homeUrl).hostname
  } catch {
    hostname = 'example.com'
  }
  const siteName = hostname.split('.')[0].replace(/(^|\s)\S/g, (l) => l.toUpperCase()) || 'Your Site'
  const samples = {
    '%site_name%':        siteName,
    '%sitename%':         siteName,
    '%title%':            'Sample post title',
    '%page_title%':       'Sample post title',
    '%page%':             'Sample post',
    '%tagline%':          'Tagline goes here',
    '%sitedesc%':         'Site tagline goes here',
    '%site_description%': 'Site tagline goes here',
    '%excerpt%':          'A short excerpt of the post content, trimmed to a sensible length.',
    '%category%':         'Category',
    '%primary_category%': 'Category',
    '%tag%':              'Tag',
    '%author%':           'Author',
    '%date%':             new Date().toLocaleDateString(),
    '%sep%':              '-',
  }
  return text.replace(/%[a-z_]+%/gi, (m) => (m in samples ? samples[m] : m))
}

/**
 * Measure rendered pixel width of a string using a canvas context.
 *
 * Accuracy is within ±5% of real browser rendering at equivalent font size.
 *
 * @param {string} text The string to measure.
 * @param {string} font A CSS font shorthand, e.g. "20px Arial, sans-serif".
 * @returns {number} Pixel width.
 */
function measureText(text, font) {
  const canvas = document.createElement('canvas')
  const ctx = canvas.getContext('2d')
  ctx.font = font
  return ctx.measureText(text).width
}

/**
 * Truncate a string so its rendered width fits within maxWidth pixels.
 *
 * @param {string} text   The string to truncate.
 * @param {string} font   Canvas font string.
 * @param {number} maxPx  Maximum pixel width.
 * @returns {string} The original string or a truncated string ending with "…".
 */
function truncateToPx(text, font, maxPx) {
  if (measureText(text, font) <= maxPx) return text
  let result = ''
  for (let i = 0; i < text.length; i++) {
    const candidate = text.slice(0, i + 1) + '…'
    if (measureText(candidate, font) > maxPx) {
      return text.slice(0, i) + '…'
    }
    result = candidate
  }
  return result
}

/**
 * Derive a Google-style breadcrumb URL string from a full URL.
 *
 * @param {string} raw The raw URL string.
 * @returns {string} Breadcrumb formatted URL.
 */
function formatBreadcrumbUrl(raw) {
  if (!raw) return ''
  try {
    const u = new URL(raw)
    const parts = [u.hostname, ...u.pathname.split('/').filter(Boolean)]
    return parts.join(' › ')
  } catch {
    return raw
  }
}

const TITLE_FONT = '20px Arial, sans-serif'
const TITLE_MAX_PX = 600

// Description is rendered across 2 lines; we approximate 2 × single-line width.
const DESC_FONT = '13px Arial, sans-serif'
const DESC_MAX_PX = 990

const interpolatedTitle = computed(() => interpolateVariables(props.title))
const interpolatedDesc = computed(() => interpolateVariables(props.description))

const displayTitle = computed(() => truncateToPx(interpolatedTitle.value, TITLE_FONT, TITLE_MAX_PX))
const displayDesc = computed(() => truncateToPx(interpolatedDesc.value, DESC_FONT, DESC_MAX_PX))
const displayUrl = computed(() => formatBreadcrumbUrl(props.url))

const titleLen = computed(() => interpolatedTitle.value.length)
const descLen = computed(() => interpolatedDesc.value.length)

/**
 * Return a CSS color token based on character count relative to target range.
 *
 * @param {number} len     Current character count.
 * @param {number} target  Ideal upper limit.
 * @param {number} max     Hard upper limit (red zone threshold).
 * @returns {string} CSS custom property string.
 */
function countColor(len, target, max) {
  if (len > max) return 'var(--red)'
  if (len > target) return 'var(--gold)'
  return 'var(--green)'
}

const titleCountColor = computed(() => countColor(titleLen.value, 60, 70))
const descCountColor = computed(() => countColor(descLen.value, 160, 200))

const titlePlaceholder = computed(() => __( 'Page title will appear here', 'statute-seo' ))
const descPlaceholder = computed(() => __( 'Meta description will appear here…', 'statute-seo' ))

const titleCounterLabel = computed(() =>
  sprintf(
    /* translators: %d: character count, e.g. "Title: 42/60" */
    __( 'Title: %d/60', 'statute-seo' ),
    titleLen.value,
  )
)

const descCounterLabel = computed(() =>
  sprintf(
    /* translators: %d: character count, e.g. "Description: 120/160" */
    __( 'Description: %d/160', 'statute-seo' ),
    descLen.value,
  )
)
</script>

<template>
  <div class="card serp-preview-card">
    <div class="eyebrow" style="margin-bottom: 12px;">{{ __( 'SERP preview', 'statute-seo' ) }}</div>

    <div class="serp-preview">
      <div class="serp-preview__url">{{ displayUrl }}</div>
      <div class="serp-preview__title">{{ displayTitle || titlePlaceholder }}</div>
      <div class="serp-preview__desc">{{ displayDesc || descPlaceholder }}</div>
    </div>

    <div class="serp-preview__counters">
      <span :style="{ color: titleCountColor }">
        {{ titleCounterLabel }}
      </span>
      <span :style="{ color: descCountColor }">
        {{ descCounterLabel }}
      </span>
    </div>
  </div>
</template>

<style scoped>
.serp-preview-card {
  background: var(--surface-2);
  border: 1px solid var(--line);
}

.serp-preview {
  background: var(--surface);
  border: 1px solid var(--line);
  border-radius: var(--radius-sm);
  padding: 16px;
  font-family: Arial, sans-serif;
}

.serp-preview__url {
  font-size: 13px;
  color: var(--ink-3);
  margin-bottom: 4px;
}

.serp-preview__title {
  font-size: 20px;
  color: #1a0dab;
  font-weight: 400;
  line-height: 1.3;
  margin-bottom: 4px;
  font-family: Arial, sans-serif;
}

.serp-preview__desc {
  font-size: 13px;
  color: var(--ink-2);
  line-height: 1.4;
}

.serp-preview__counters {
  display: flex;
  gap: 18px;
  margin-top: 10px;
  font-size: 12px;
  font-weight: 600;
  font-variant-numeric: tabular-nums;
}
</style>
