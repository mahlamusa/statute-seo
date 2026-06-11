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
import { computed } from 'vue'
import { __ } from '@wordpress/i18n'
import Icon from './ui/Icon.vue'

const props = defineProps({
  breadcrumbCurrent: { type: String, default: '' },
  breadcrumbTrail: { type: Array, default: () => [] },
})

const config = window.statuteSeoConfig || {}
const adminUrl = config.adminUrl || '/wp-admin/'
const logoUrl = `${config.pluginUrl || `${config.pluginsUrl || '/wp-content/plugins/'}statute-seo/`}assets/images/logo/statute-seo-icon.svg`
const instantIndexingEnabled = computed(() => Boolean(config.modules && config.modules.instantIndexing))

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

