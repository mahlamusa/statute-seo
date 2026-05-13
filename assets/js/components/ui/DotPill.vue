<script setup>
import cx from './cx.js'

const props = defineProps({
  tone: { type: String, default: '' },
})
</script>

<template>
  <span :class="cx('pill', 'pill--dot', props.tone && `pill--${props.tone}`)">
    <slot />
  </span>
</template>
