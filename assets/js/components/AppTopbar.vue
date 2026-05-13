<script setup>
import { computed } from 'vue'
import { __, sprintf, _n } from '@wordpress/i18n'
import Icon from './ui/Icon.vue'

const props = defineProps({
  breadcrumbCurrent: { type: String, required: true },
})

const config = window.statuteSeoConfig || {}
const adminUrl = config.adminUrl || '/wp-admin/'
const instantIndexingEnabled = computed(() => Boolean(config.modules && config.modules.instantIndexing))

const submitUrlsHref = computed(() =>
  instantIndexingEnabled.value
    ? `${adminUrl}admin.php?page=statute-seo-status-tools&tab=instant-indexing`
    : null,
)
</script>

<template>
  <div class="topbar">
    <nav class="topbar__crumbs" aria-label="Breadcrumb">
      <span>§ {{ __( 'Statute', 'statute-seo' ) }}</span>
      <Icon name="chevron-right" :size="12" />
      <strong>{{ props.breadcrumbCurrent }}</strong>
    </nav>

    <slot name="actions">
      <button
        type="button"
        class="topbar__search"
        aria-disabled="true"
        disabled
        :title="__( 'Global search — coming soon', 'statute-seo' )"
      >
        <Icon name="search" :size="14" />
        <span>{{ __( 'Search', 'statute-seo' ) }}</span>
        <kbd>⌘K</kbd>
      </button>

      <button
        type="button"
        class="topbar__btn"
        aria-disabled="true"
        disabled
        :title="__( 'Manual sync — coming soon', 'statute-seo' )"
      >
        <Icon name="refresh" :size="14" />
        <span>{{ __( 'Sync', 'statute-seo' ) }}</span>
      </button>

      <a
        v-if="instantIndexingEnabled"
        class="topbar__btn topbar__cta"
        :href="submitUrlsHref"
      >
        <Icon name="bolt" :size="14" />
        <span>{{ __( 'Submit URLs', 'statute-seo' ) }}</span>
      </a>
      <button
        v-else
        type="button"
        class="topbar__btn topbar__cta"
        aria-disabled="true"
        disabled
        :title="__( 'Enable the Instant Indexing module to submit URLs', 'statute-seo' )"
      >
        <Icon name="bolt" :size="14" />
        <span>{{ __( 'Submit URLs', 'statute-seo' ) }}</span>
      </button>
    </slot>
  </div>
</template>
