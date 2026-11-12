<script setup>
/**
 * Affected-posts list for an audit finding.
 *
 * Renders the list of posts/pages impacted by a single audit issue. Shows the
 * first `previewCount` items by default with a "Show all / Show less" toggle so
 * large lists stay compact. Each row links to the post editor (new tab) when an
 * edit URL is available, exposes an optional secondary detail line, and reveals
 * a trailing affordance on hover. When `optimizable`, each row also gets an
 * Optimize with AI button that emits `optimize` with the post.
 *
 * @since 1.0.0
 */
import { ref, computed } from 'vue'
import { __, sprintf } from '@wordpress/i18n'
import Icon from './Icon.vue'

const props = defineProps({
  /**
   * Affected posts. Each entry: { id, title, edit?, detail? }.
   *
   * @since 1.0.0
   */
  posts: { type: Array, required: true },

  /**
   * Number of rows shown before the "Show all" toggle is offered.
   *
   * @since 1.0.0
   */
  previewCount: { type: Number, default: 10 },

  /**
   * Show an Optimize with AI button on each row.
   *
   * @since 1.0.0
   */
  optimizable: { type: Boolean, default: false },
})

const emit = defineEmits(['optimize'])

const showAll = ref(false)

const visiblePosts = computed(() =>
  showAll.value ? props.posts : props.posts.slice(0, props.previewCount),
)

const hasOverflow = computed(() => props.posts.length > props.previewCount)
</script>

<template>
  <div class="audit-posts">
    <div v-for="post in visiblePosts" :key="post.id" class="audit-posts__item">
      <component
        :is="post.edit ? 'a' : 'div'"
        class="audit-posts__row"
        :class="{ 'audit-posts__row--link': post.edit }"
        :href="post.edit || null"
        :target="post.edit ? '_blank' : null"
        :rel="post.edit ? 'noopener' : null"
      >
        <span class="audit-posts__mark" aria-hidden="true">
          <Icon name="link" :size="12" />
        </span>
        <span class="audit-posts__body">
          <span class="audit-posts__title">{{ post.title || __( '(no title)', 'statute-seo' ) }}</span>
          <span v-if="post.detail" class="audit-posts__detail">{{ post.detail }}</span>
        </span>
        <Icon v-if="post.edit" name="external" :size="13" class="audit-posts__go" />
      </component>
      <button
        v-if="optimizable"
        type="button"
        class="btn btn--sm audit-posts__ai"
        :aria-label="sprintf(
          /* translators: %s: post title */
          __( 'Optimize with AI: %s', 'statute-seo' ),
          post.title || __( '(no title)', 'statute-seo' ),
        )"
        @click="emit('optimize', post)"
      >
        <Icon name="wand" :size="11" /> {{ __( 'Optimize with AI', 'statute-seo' ) }}
      </button>
    </div>

    <button
      v-if="hasOverflow"
      type="button"
      class="btn btn--ghost btn--sm audit-posts__toggle"
      @click="showAll = !showAll"
    >
      {{
        showAll
          ? __( 'Show less', 'statute-seo' )
          : sprintf(
              /* translators: %d: total number of affected pages */
              __( 'Show all (%d)', 'statute-seo' ),
              posts.length,
            )
      }}
    </button>
  </div>
</template>
