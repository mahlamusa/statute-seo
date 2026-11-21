<script setup>
/**
 * Statute SEO - One Dashboard action item with its fix links.
 *
 * The pill shows the item's total over the tracked post types. When only
 * one type has matches, a single Fix button opens that type's list. When
 * several do, the item lists one Fix link per type, named with its count
 * and type label, so each number matches the list its link opens. Used by
 * the Dashboard page.
 *
 * @since 1.0.0
 */
import { computed } from 'vue'
import { __, sprintf } from '@wordpress/i18n'
import Pill from '@/js/components/ui/Pill.vue'
import Icon from '@/js/components/ui/Icon.vue'

const props = defineProps({
  // { sev, icon, title, desc, count, pill } of the action item.
  item: { type: Object, required: true },
  // Fix links from fixLinks(): one per post type with matches.
  links: { type: Array, required: true },
})

const split = computed(() => props.links.length > 1)
</script>

<template>
  <div class="issue">
    <div :class="`issue__sev issue__sev--${item.sev}`">
      <Icon :name="item.icon" :size="16" />
    </div>
    <div>
      <div class="issue__title">{{ item.title }}</div>
      <div class="issue__desc">{{ item.desc }}</div>
      <ul v-if="split" class="issue__split" :aria-label="__( 'Fix by post type', 'statute-seo' )">
        <li v-for="link in links" :key="link.type">
          <a class="btn btn--sm" :href="link.url">
            {{ sprintf(
              /* translators: 1: number of matching items, 2: post type label, e.g. "Posts" */
              __( 'Fix %1$d %2$s', 'statute-seo' ),
              link.count,
              link.label,
            ) }} <Icon name="arrow-right" :size="11" />
          </a>
        </li>
      </ul>
    </div>
    <div class="row">
      <Pill :tone="item.pill">{{ item.count }}</Pill>
      <a v-if="!split" class="btn btn--sm" :href="links[0]?.url || ''">
        {{ __( 'Fix', 'statute-seo' ) }} <Icon name="arrow-right" :size="11" />
      </a>
    </div>
  </div>
</template>
