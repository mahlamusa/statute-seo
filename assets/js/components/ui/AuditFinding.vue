<script setup>
/**
 * A single Site Auditor finding row (critical / warning / info).
 *
 * Shows the severity icon, title, message and — only when the finding has
 * affected posts — an "Affects N items" line plus an expand chevron that
 * reveals the post list. Findings with no posts (e.g. "Site is not using
 * HTTPS") render as a static row with no chevron, so the disclosure affordance
 * never lies about hidden content. Owns its own expanded state. When
 * `optimizable`, the post rows offer Optimize with AI and re-emit `optimize`.
 *
 * @since 1.0.0
 */
import { ref, computed } from 'vue'
import { __, sprintf, _n } from '@wordpress/i18n'
import Icon from './Icon.vue'
import AuditPostList from './AuditPostList.vue'

const props = defineProps({
  /**
   * The finding: { type, title, message, posts: [] }.
   *
   * @since 1.0.0
   */
  issue: { type: Object, required: true },

  /**
   * Severity suffix for the icon tile class: 'critical' | 'warn' | 'info'.
   *
   * @since 1.0.0
   */
  sev: { type: String, required: true },

  /**
   * Icon name for the severity tile.
   *
   * @since 1.0.0
   */
  icon: { type: String, default: 'warn' },

  /**
   * Offer Optimize with AI on the affected post rows.
   *
   * @since 1.0.0
   */
  optimizable: { type: Boolean, default: false },
})

const emit = defineEmits(['optimize'])

const expanded = ref(false)

const hasPosts = computed(() => Array.isArray(props.issue.posts) && props.issue.posts.length > 0)

function toggle() {
  if (hasPosts.value) {
    expanded.value = !expanded.value
  }
}
</script>

<template>
  <div>
    <div
      class="issue"
      :style="hasPosts ? 'cursor: pointer;' : ''"
      @click="toggle"
    >
      <div class="issue__sev" :class="`issue__sev--${sev}`">
        <Icon :name="icon" :size="16" />
      </div>
      <div style="min-width: 0;">
        <div class="issue__title">{{ issue.title }}</div>
        <div class="issue__desc">{{ issue.message }}</div>
        <div v-if="hasPosts" class="dim" style="font-size: 12px; margin-top: 4px;">
          {{
            sprintf(
              /* translators: %d: number of pages affected */
              _n( 'Affects %d item', 'Affects %d items', issue.posts.length, 'statute-seo' ),
              issue.posts.length,
            )
          }}
        </div>
      </div>
      <button v-if="hasPosts" class="btn btn--ghost btn--sm" @click.stop="toggle">
        <Icon
          name="chevron-down"
          :size="14"
          :style="{ transform: expanded ? 'rotate(180deg)' : 'none', transition: 'transform 0.18s' }"
        />
      </button>
    </div>
    <div
      v-if="expanded && hasPosts"
      class="card"
      style="margin-top: 4px; margin-left: 52px; border-radius: var(--radius-lg); padding: 8px 10px; background: var(--surface-2);"
    >
      <AuditPostList :posts="issue.posts" :optimizable="optimizable" @optimize="(post) => emit('optimize', post)" />
    </div>
  </div>
</template>
