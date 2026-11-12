<template>
    <div class="bmf">
        <fieldset class="bmf__fieldset">
            <legend class="bmf__legend">{{ __( 'Fields', 'statute-seo' ) }}</legend>
            <label v-for="field in FIELD_OPTIONS" :key="field.key" class="bmf__option">
                <input v-model="fields" type="checkbox" :value="field.key">
                <span>{{ field.label }}</span>
            </label>
        </fieldset>

        <fieldset class="bmf__fieldset">
            <legend class="bmf__legend">{{ __( 'Which posts', 'statute-seo' ) }}</legend>
            <label class="bmf__option">
                <input v-model="mode" type="radio" :value="BULK_META_MODES.EMPTY">
                <span>{{ __( 'Only fill empty fields', 'statute-seo' ) }}</span>
            </label>
            <label class="bmf__option">
                <input v-model="mode" type="radio" :value="BULK_META_MODES.FAILING">
                <span>
                    {{ __( 'Also rewrite fields that fail the SEO audit', 'statute-seo' ) }}
                    <span class="bmf__hint">{{ __( 'New values for fields that already have one always wait for your review.', 'statute-seo' ) }}</span>
                </span>
            </label>
        </fieldset>

        <div class="bmf__summary" aria-live="polite">
            <div v-if="loading" class="bmf__muted">{{ __( 'Checking the posts…', 'statute-seo' ) }}</div>
            <div v-else-if="loadError" class="bmf__error" role="alert">{{ loadError }}</div>
            <template v-else-if="preview">
                <div>{{ postsLabel }}</div>
                <div v-if="preview.limited" class="bmf__muted">{{ limitLabel }}</div>
                <div v-if="preview.not_audited > 0" class="bmf__muted">{{ notAuditedLabel }}</div>
                <div v-if="cost !== null && postCount > 0" class="bmf__cost">{{ costLabel }}</div>
                <div v-else-if="cost === null" class="bmf__muted">{{ __( 'Credit estimate unavailable.', 'statute-seo' ) }}</div>
            </template>
        </div>

        <div v-if="submitError" class="bmf__error" role="alert">{{ submitError }}</div>

        <div class="bmf__foot">
            <slot name="secondary" />
            <AiActionButton
                :label="__( 'Generate', 'statute-seo' )"
                :busy-label="__( 'Queueing…', 'statute-seo' )"
                :cost="cost"
                icon="wand"
                :disabled="!canSubmit"
                :run="submit"
                @done="onDone"
                @error="onError"
            />
        </div>
    </div>
</template>

<script setup>
/**
 * Statute SEO - Options and cost estimate for a bulk titles and descriptions run.
 *
 * Takes the selected posts (Posts list) or a post type (AI page), lets the
 * user pick the fields and whether failing fields are rewritten too, shows
 * how many posts would be sent, how many have no SEO audit yet, and the
 * credit estimate from the cloud pricing, and queues the run with the shared AI button (which opens the
 * Connect or credits dialog when needed). Emits `queued` with the response.
 *
 * @since 1.0.0
 */
import { computed, onMounted, ref, watch } from 'vue'
import { __, _n, sprintf } from '@wordpress/i18n'
import AiActionButton from '@/js/components/ai/AiActionButton.vue'
import { ensureCloudContext, useCloudContext } from '@/js/cloud/cloudContext'
import { BULK_META_FIELDS, BULK_META_MODES, bulkMetaCost, bulkMetaFieldOptions, previewBulkMeta, queueBulkMeta } from '@/js/bulk-meta/bulkMeta'

const props = defineProps({
    // Selected post IDs; used when no post type is given.
    postIds: { type: Array, default: () => [] },
    // Post type whose recent posts are scanned.
    postType: { type: String, default: '' },
})

const emit = defineEmits(['queued'])

const FIELD_OPTIONS = bulkMetaFieldOptions()

const cloud = useCloudContext()

const fields = ref(BULK_META_FIELDS.slice())
const mode = ref(BULK_META_MODES.EMPTY)
const preview = ref(null)
const loading = ref(false)
const loadError = ref('')
const submitError = ref('')

let requestId = 0

const postCount = computed(() => (preview.value ? preview.value.post_ids.length : 0))

const cost = computed(() => bulkMetaCost(cloud, postCount.value))

const canSubmit = computed(() => !loading.value && fields.value.length > 0 && postCount.value > 0)

const postsLabel = computed(() => {
    if (!fields.value.length) {
        return __( 'Pick at least one field.', 'statute-seo' )
    }
    if (!postCount.value) {
        return __( 'No post needs the chosen fields.', 'statute-seo' )
    }
    const counts = preview.value.counts || {}
    /* translators: 1: number of posts, 2: number of SEO titles, 3: number of meta descriptions */
    return sprintf( _n( '%1$d post will be sent: %2$d titles and %3$d descriptions to write.', '%1$d posts will be sent: %2$d titles and %3$d descriptions to write.', postCount.value, 'statute-seo' ), postCount.value, counts.title || 0, counts.description || 0 )
})

/* translators: %d: maximum number of posts in one run */
const limitLabel = computed(() => sprintf( __( 'Only the first %d posts that need it are sent; run it again for the rest.', 'statute-seo' ), preview.value.max_posts ))

/* translators: %d: number of posts with no SEO audit yet */
const notAuditedLabel = computed(() => sprintf( _n( '%d post has no SEO audit yet, so its filled-in fields were not checked. An audit is now running in the background; check again in a few minutes.', '%d posts have no SEO audit yet, so their filled-in fields were not checked. An audit is now running for them in the background; check again in a few minutes.', preview.value.not_audited, 'statute-seo' ), preview.value.not_audited ))

/* translators: %d: estimated number of credits */
const costLabel = computed(() => sprintf( _n( 'Estimated cost: %d credit', 'Estimated cost: %d credits', cost.value, 'statute-seo' ), cost.value ))

/**
 * Load the posts and field counts for the current options.
 *
 * Only the latest request updates the summary, so quick option changes
 * never show an older answer.
 *
 * @returns {Promise<void>}
 */
async function load() {
    const id = ++requestId
    submitError.value = ''
    if (!fields.value.length || (!props.postType && !props.postIds.length)) {
        preview.value = { post_ids: [], counts: {}, limited: false, max_posts: 50 }
        return
    }
    loading.value = true
    loadError.value = ''
    try {
        const data = await previewBulkMeta({ postIds: props.postIds, postType: props.postType, fields: fields.value, mode: mode.value })
        if (id === requestId) preview.value = data
    } catch (err) {
        if (id === requestId) loadError.value = err.message || __( 'Could not check the posts.', 'statute-seo' )
    } finally {
        if (id === requestId) loading.value = false
    }
}

/**
 * Queue the run for the previewed posts.
 *
 * @returns {Promise<Object>} Queue response.
 */
function submit() {
    submitError.value = ''
    return queueBulkMeta(preview.value.post_ids, fields.value, mode.value)
}

/**
 * Pass the queued run on.
 *
 * @param {Object} result Queue response.
 * @returns {void}
 */
function onDone(result) {
    emit('queued', result)
}

/**
 * Show an error the Connect and credits dialogs do not handle.
 *
 * @param {Error} err Error.
 * @returns {void}
 */
function onError(err) {
    submitError.value = (err && err.message) || __( 'The run could not be queued.', 'statute-seo' )
}

watch([fields, mode, () => props.postType, () => props.postIds], load, { deep: true })

onMounted(() => {
    ensureCloudContext()
    load()
})
</script>

<style scoped>
.bmf {
    display: flex;
    flex-direction: column;
    gap: 14px;
}
.bmf__fieldset {
    border: 0;
    margin: 0;
    padding: 0;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 6px;
}
.bmf__legend {
    font-size: 12px;
    font-weight: 600;
    color: var(--ink-2);
    margin-bottom: 6px;
    padding: 0;
}
.bmf__option {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 8px 10px;
    border: 1px solid var(--line);
    border-radius: var(--radius);
    font-size: 13px;
    cursor: pointer;
}
.bmf__hint {
    display: block;
    font-size: 12px;
    color: var(--ink-3);
    margin-top: 2px;
}
.bmf__summary {
    font-size: 13px;
    display: flex;
    flex-direction: column;
    gap: 4px;
}
.bmf__cost {
    font-weight: 600;
}
.bmf__muted {
    color: var(--ink-3);
}
.bmf__error {
    font-size: 13px;
    color: var(--red);
}
.bmf__foot {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
}
</style>
