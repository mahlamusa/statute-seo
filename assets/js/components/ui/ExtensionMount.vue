<script setup>
/**
 * Empty element an extension renders into with plain JS.
 *
 * Calls `render( el, context )` once mounted and the cleanup function it
 * returns, if any, before unmounting. Give it a new `key` to render again
 * with a new context.
 *
 * @since 1.0.0
 */
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { reportExtensionError, runSafely } from '@/js/lib/redirectionExtensions'

const props = defineProps({
  render: { type: Function, required: true },
  context: { type: null, default: null },
  where: { type: String, default: 'render' },
})

const el = ref(null)
let cleanup = null

onMounted(() => {
  const result = runSafely(props.where, props.render, el.value, props.context)
  if (result && typeof result.catch === 'function') {
    result.catch((error) => reportExtensionError(props.where, error))
  }
  cleanup = typeof result === 'function' ? result : null
})

onBeforeUnmount(() => {
  if (cleanup) {
    runSafely(props.where + ' cleanup', cleanup)
    cleanup = null
  }
})
</script>

<template>
  <div ref="el" />
</template>
