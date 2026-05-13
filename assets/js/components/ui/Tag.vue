<script setup>
import Icon from './Icon.vue'

const props = defineProps({
  removable: { type: Boolean, default: false },
})

const emit = defineEmits(['remove'])
</script>

<template>
  <span class="seo-console-tag">
    <slot />
    <button
      v-if="props.removable"
      type="button"
      class="seo-console-tag__remove"
      aria-label="Remove"
      @click="emit('remove')"
    >
      <Icon name="x" :size="10" />
    </button>
  </span>
</template>
