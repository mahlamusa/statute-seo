<script setup>
import cx from './cx.js'

const props = defineProps({
  tone: { type: String, default: '' },
})
</script>

<template>
  <span :class="cx('pill', props.tone && `pill--${props.tone}`)">
    <slot />
  </span>
</template>
