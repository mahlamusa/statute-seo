<script setup>
import { __ } from '@wordpress/i18n'
</script>

<template>
  <header class="rail__brand-banner">
    <div class="rail__brand">
      <div class="rail__logo" aria-hidden="true">§</div>
      <div>
        <div class="rail__name">{{ __( 'Statute', 'statute-seo' ) }}</div>
        <div class="rail__tag">{{ __( 'THE STANDARD OF SEARCH', 'statute-seo' ) }}</div>
      </div>
    </div>
    <div class="rail__brand-rule" aria-hidden="true" />
  </header>
</template>

<style>
.statute-seo-app-container .rail__brand-banner {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 0;
  padding: 16px 24px 0;
  background: var(--surface);
}
.statute-seo-app-container .rail__brand-banner .rail__brand {
  border-bottom: none;
  margin-bottom: 0;
  padding: 0;
}
</style>
