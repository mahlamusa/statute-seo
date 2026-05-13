<script setup>
defineProps({
  label: { type: String, default: '' },
  hint: { type: String, default: '' },
})
</script>

<template>
  <div class="field">
    <div class="field__label">{{ label }}</div>
    <div class="field__control">
      <slot />
      <small v-if="hint" class="field__hint">{{ hint }}</small>
    </div>
  </div>
</template>
