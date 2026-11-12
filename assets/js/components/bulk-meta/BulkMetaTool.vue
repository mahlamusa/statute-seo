<template>
    <div class="bmt">
        <section class="bmt__section">
            <label class="bmt__type">
                <span class="bmt__legend">{{ __( 'Post type', 'statute-seo' ) }}</span>
                <select v-model="postType" class="select" :disabled="!postTypes.length">
                    <option v-for="type in postTypes" :key="type.name" :value="type.name">{{ type.label }}</option>
                </select>
            </label>
            <p v-if="typesError" class="bmt__error" role="alert">{{ typesError }}</p>
            <p class="bmt__hint">
                {{ scanLabel }}
                <a v-if="postsUrl" :href="postsUrl">{{ __( 'Open the posts list', 'statute-seo' ) }}</a>
            </p>

            <BulkMetaForm v-if="postType" :post-type="postType" @queued="onQueued" />
            <p v-if="queuedLabel" class="bmt__notice" role="status">{{ queuedLabel }}</p>
        </section>

        <section class="bmt__section">
            <div class="bmt__review-head">
                <h3 class="h3">{{ __( 'Waiting for review', 'statute-seo' ) }}</h3>
                <button type="button" class="btn btn--ghost btn--sm" @click="refresh">
                    <Icon name="refresh" :size="12" />
                    {{ __( 'Refresh', 'statute-seo' ) }}
                </button>
            </div>
            <BulkMetaReview ref="review" />
        </section>
    </div>
</template>

<script setup>
/**
 * Statute SEO - Bulk titles and descriptions tool on the AI page.
 *
 * Picks the recent posts of a post type that need an SEO title or meta
 * description, queues the run with its cost shown up front, and lists the
 * suggestions waiting for review with per-post Accept and Reject. Older posts
 * are reached from the posts list, whose bulk action takes any selection.
 *
 * @since 1.0.0
 */
import { computed, onMounted, ref } from 'vue'
import { __, _n, sprintf } from '@wordpress/i18n'
import Icon from '@/js/components/ui/Icon.vue'
import BulkMetaForm from './BulkMetaForm.vue'
import BulkMetaReview from './BulkMetaReview.vue'
import { fetchBulkMetaPostTypes } from '@/js/bulk-meta/bulkMeta'
import { postsListUrl } from '@/js/cloud/cloudContext'

defineProps({
    // Tool definition from the AI tools registry.
    tool: { type: Object, default: null },
})

const postTypes = ref([])
const postType = ref('')
const typesError = ref('')
const queuedLabel = ref('')
const review = ref(null)
const scanLimit = ref(0)

const postsUrl = computed(() => {
    const base = postsListUrl()
    return base && postType.value ? `${base}?post_type=${encodeURIComponent(postType.value)}` : ''
})

const scanLabel = computed(() => (scanLimit.value
    /* translators: %d: number of recent posts checked */
    ? sprintf( __( 'Only the %d most recent posts of this type are checked. For older posts, select them on the posts list and use the Generate SEO titles and descriptions bulk action.', 'statute-seo' ), scanLimit.value )
    : __( 'The most recent posts of this type are checked. For older posts, select them on the posts list and use the Generate SEO titles and descriptions bulk action.', 'statute-seo' )))

/**
 * Reload the review list.
 *
 * @returns {void}
 */
function refresh() {
    if (review.value) review.value.load()
}

/**
 * Confirm a queued run.
 *
 * @param {{queued: number}} result Queue response.
 * @returns {void}
 */
function onQueued(result) {
    const queued = Number((result && result.queued) || 0)
    /* translators: %d: number of posts queued */
    queuedLabel.value = sprintf( _n( '%d post queued. Its suggestions appear below when Statute Cloud finishes; empty fields are filled straight away when auto-apply is on.', '%d posts queued. Their suggestions appear below as Statute Cloud finishes each one; empty fields are filled straight away when auto-apply is on.', queued, 'statute-seo' ), queued )
}

onMounted(async () => {
    try {
        const data = await fetchBulkMetaPostTypes()
        postTypes.value = Array.isArray(data.items) ? data.items : []
        scanLimit.value = Number(data.scan_limit) || 0
        postType.value = postTypes.value.length ? postTypes.value[0].name : ''
    } catch (err) {
        typesError.value = err.message || __( 'Could not load the post types.', 'statute-seo' )
    }
})
</script>

<style scoped>
.bmt {
    display: flex;
    flex-direction: column;
    gap: 24px;
}
.bmt__section {
    display: flex;
    flex-direction: column;
    gap: 12px;
}
.bmt__type {
    display: flex;
    flex-direction: column;
    gap: 6px;
    max-width: 320px;
}
.bmt__legend {
    font-size: 12px;
    font-weight: 600;
    color: var(--ink-2);
}
.bmt__hint {
    margin: 0;
    font-size: 12px;
    color: var(--ink-3);
}
.bmt__notice {
    margin: 0;
    font-size: 13px;
    color: var(--green);
}
.bmt__error {
    margin: 0;
    font-size: 13px;
    color: var(--red);
}
.bmt__review-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
}
</style>
