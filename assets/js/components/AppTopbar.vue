<script setup>
import { computed } from 'vue'
import { __, sprintf, _n } from '@wordpress/i18n'
import Icon from './ui/Icon.vue'

const props = defineProps({
  breadcrumbCurrent: { type: String, required: true },
})

const config = window.seoMaestroConfig || {}
const adminUrl = config.adminUrl || '/wp-admin/'
const instantIndexingEnabled = computed(() => Boolean(config.modules && config.modules.instantIndexing))

const submitUrlsHref = computed(() =>
  instantIndexingEnabled.value
    ? `${adminUrl}admin.php?page=seo-maestro-status-tools&tab=instant-indexing`
    : null,
)
</script>

<template>
  <div class="topbar">
    <nav class="topbar__crumbs" aria-label="Breadcrumb">
      <span>{{ __( 'SEO Maestro', 'seo-maestro' ) }}</span>
      <Icon name="chevron-right" :size="12" />
      <strong>{{ props.breadcrumbCurrent }}</strong>
    </nav>

    <slot name="actions">
      <button
        type="button"
        class="topbar__search"
        aria-disabled="true"
        disabled
        :title="__( 'Global search — coming soon', 'seo-maestro' )"
      >
        <Icon name="search" :size="14" />
        <span>{{ __( 'Search', 'seo-maestro' ) }}</span>
        <kbd>⌘K</kbd>
      </button>

      <button
        type="button"
        class="topbar__btn"
        aria-disabled="true"
        disabled
        :title="__( 'Manual sync — coming soon', 'seo-maestro' )"
      >
        <Icon name="refresh" :size="14" />
        <span>{{ __( 'Sync', 'seo-maestro' ) }}</span>
      </button>

      <a
        v-if="instantIndexingEnabled"
        class="topbar__btn topbar__cta"
        :href="submitUrlsHref"
      >
        <Icon name="bolt" :size="14" />
        <span>{{ __( 'Submit URLs', 'seo-maestro' ) }}</span>
      </a>
      <button
        v-else
        type="button"
        class="topbar__btn topbar__cta"
        aria-disabled="true"
        disabled
        :title="__( 'Enable the Instant Indexing module to submit URLs', 'seo-maestro' )"
      >
        <Icon name="bolt" :size="14" />
        <span>{{ __( 'Submit URLs', 'seo-maestro' ) }}</span>
      </button>
    </slot>
  </div>
</template>
