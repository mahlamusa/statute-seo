<script setup>
/**
 * App-wide top bar.
 *
 * Two stacked rows inside one bordered surface:
 *   Row 1 — logo + Statute / THE STANDARD OF SEARCH on the left, action buttons
 *           (Search, Sync, Submit URLs) on the right.
 *   Row 2 — breadcrumb. Always starts at "Dashboard" (linked to the plugin
 *           home). Pages can either pass the legacy single `breadcrumbCurrent`
 *           string for a 2-segment trail (Dashboard > X) or pass a
 *           `breadcrumbTrail` array of `{ label, href? }` to render a deeper
 *           path (e.g. Dashboard > Titles & Settings > General). The last
 *           item in the trail is the active page and is not rendered as a
 *           link.
 *
 * @since 1.0.0 Folded BrandRail into the topbar so the logo and breadcrumb
 *              share one surface, with the breadcrumb on a row below the
 *              branding. Added breadcrumbTrail prop for multi-segment crumbs.
 */
import { computed, ref } from 'vue'
import { __ } from '@wordpress/i18n'
import { message } from 'ant-design-vue'
import Icon from './ui/Icon.vue'
import api from '@/js/api'

const props = defineProps({
  breadcrumbCurrent: { type: String, default: '' },
  breadcrumbTrail: { type: Array, default: () => [] },
})

const config = window.statuteSeoConfig || {}
const adminUrl = config.adminUrl || '/wp-admin/'
const logoUrl = `${config.pluginUrl || `${config.pluginsUrl || '/wp-content/plugins/'}statute-seo/`}assets/images/logo/statute-seo-icon.svg`
const instantIndexingEnabled = computed(() => Boolean(config.modules && config.modules.instantIndexing))

/**
 * Whether the site is connected to the SEO Hub. Gates the Sync button — there
 * is nothing to sync to until an account is linked.
 */
const cloudConnected = computed(() => Boolean(config.cloudConnected))

/** In-flight flag for the manual sync request. */
const syncing = ref(false)

const syncTitle = computed(() =>
  cloudConnected.value
    ? __( 'Sync your latest site data up to the SEO Hub', 'statute-seo' )
    : __( 'Connect to the SEO Hub to enable sync', 'statute-seo' ),
)

/**
 * Push the latest site telemetry up to the SEO Hub via POST /cloud/sync.
 *
 * No-ops while disconnected or already in flight. Surfaces success/failure
 * through the shared ant-design-vue message toaster.
 */
async function onSync() {
  if ( ! cloudConnected.value || syncing.value ) {
    return
  }
  syncing.value = true
  try {
    const { data } = await api.post('/cloud/sync')
    if ( data && data.synced ) {
      message.success( __( 'Synced to the SEO Hub.', 'statute-seo' ) )
    } else {
      message.error( ( data && data.message ) || __( 'Sync failed.', 'statute-seo' ) )
    }
  } catch ( e ) {
    message.error( e.response?.data?.message || __( 'Sync failed.', 'statute-seo' ) )
  } finally {
    syncing.value = false
  }
}

const submitUrlsHref = computed(() =>
  instantIndexingEnabled.value
    ? `${adminUrl}admin.php?page=statute-seo-status-tools&tab=instant-indexing`
    : null,
)

/**
 * Normalize the two prop forms into a single list of crumb segments after
 * the "Dashboard" home link. Empty/blank labels are dropped so callers can
 * pass a possibly-empty leaf (e.g. an in-flight active tab) without
 * producing dangling separators.
 */
const trailSegments = computed(() => {
  if ( Array.isArray( props.breadcrumbTrail ) && props.breadcrumbTrail.length > 0 ) {
    return props.breadcrumbTrail.filter( ( item ) => item && item.label )
  }
  if ( props.breadcrumbCurrent ) {
    return [ { label: props.breadcrumbCurrent } ]
  }
  return []
})
</script>

<template>
  <header class="topbar">
    <!-- Row 1: brand + actions -->
    <div class="topbar__brand-row">
      <a class="topbar__brand" :href="`${adminUrl}admin.php?page=statute-seo`">
        <img class="topbar__logo" :src="logoUrl" alt="" aria-hidden="true" />
        <span class="topbar__brand-text">
          <span class="topbar__name">{{ __( 'Statute', 'statute-seo' ) }}</span>
          <span class="topbar__tag">{{ __( 'THE STANDARD OF SEARCH', 'statute-seo' ) }}</span>
        </span>
      </a>

      <div class="topbar__actions">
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
            v-if="cloudConnected"
            type="button"
            class="topbar__btn"
            :disabled="syncing"
            :aria-disabled="syncing || null"
            :title="syncTitle"
            @click="onSync"
          >
            <a-spin v-if="syncing" :size="'small'" />
            <Icon v-else name="refresh" :size="14" />
            <span>{{ syncing ? __( 'Syncing…', 'statute-seo' ) : __( 'Sync', 'statute-seo' ) }}</span>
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
    </div>

    <!-- Row 2: breadcrumb only -->
    <nav class="topbar__crumb-row" aria-label="Breadcrumb">
      <a class="topbar__crumb-home" :href="`${adminUrl}admin.php?page=statute-seo`">
        {{ __( 'Dashboard', 'statute-seo' ) }}
      </a>
      <template v-for="(segment, idx) in trailSegments" :key="idx">
        <Icon name="chevron-right" :size="12" />
        <a
          v-if="segment.href && idx < trailSegments.length - 1"
          class="topbar__crumb-link"
          :href="segment.href"
        >{{ segment.label }}</a>
        <span
          v-else-if="idx < trailSegments.length - 1"
          class="topbar__crumb-link topbar__crumb-link--static"
        >{{ segment.label }}</span>
        <strong v-else class="topbar__crumb-current">{{ segment.label }}</strong>
      </template>
    </nav>
  </header>
</template>

