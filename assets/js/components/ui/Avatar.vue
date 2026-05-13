<script setup>
defineProps({
  initials: { type: String, default: 'AM' },
})
</script>

<template>
  <span class="rail__avatar">{{ initials }}</span>
</template>
