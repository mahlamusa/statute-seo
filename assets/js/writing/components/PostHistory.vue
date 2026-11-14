<template>
    <section class="dcard post-history">
        <div class="dcard__head">
            <div>
                <div class="eyebrow">{{ __( 'History', 'statute-seo' ) }}</div>
                <h2 class="dh2">{{ __( 'Written for this post', 'statute-seo' ) }}</h2>
            </div>
            <button type="button" class="btn btn--ghost btn--sm" :disabled="loading" @click="load(1)">
                {{ __( 'Refresh', 'statute-seo' ) }}
            </button>
        </div>

        <p v-if="error" class="post-history__error" role="alert">{{ error }}</p>
        <p v-else-if="loading && !items.length" class="dim post-history__note" role="status">{{ __( 'Loading history…', 'statute-seo' ) }}</p>
        <p v-else-if="!items.length" class="dim post-history__note">{{ __( 'Nothing written for this post yet.', 'statute-seo' ) }}</p>

        <ul v-else class="post-history__list">
            <li v-for="item in items" :key="item.id" class="post-history__item">
                <div class="post-history__meta">
                    <span>{{ toolLabel(item.tool) || kindLabel(item.kind) }}</span>
                    <span class="dim">{{ item.date }}</span>
                </div>
                <p class="post-history__excerpt">{{ item.excerpt || '—' }}</p>
                <div class="row post-history__actions">
                    <span v-if="manyUsers" class="dim">{{ item.user_name }}</span>
                    <span v-if="item.status !== 'done'" class="dim">{{ statusLabel(item.status) }}</span>
                    <button type="button" class="btn btn--ghost btn--sm" @click="openRun = item.id">{{ __( 'View', 'statute-seo' ) }}</button>
                </div>
            </li>
        </ul>

        <button v-if="page < pages" type="button" class="btn btn--ghost btn--sm" :disabled="loading" @click="load(page + 1)">
            {{ __( 'Show older runs', 'statute-seo' ) }}
        </button>

        <RunDetail :run-id="openRun" @close="openRun = 0" />
    </section>
</template>

<script setup>
/**
 * Statute SEO - The post's Content AI history in the drawer.
 *
 * Lists the runs saved for the open post, newest first: the user's own, or
 * everyone's for an administrator. View opens the run with its full text
 * and Copy. Older runs load 20 at a time, and the list reloads when the
 * Write tab saves a new run.
 *
 * @since 1.0.0
 */
import { computed, onMounted, ref, watch } from 'vue'
import { __ } from '@wordpress/i18n'
import RunDetail from '@/js/writing/components/RunDetail.vue'
import { kindLabel, listHistory, statusLabel, toolLabel } from '@/js/writing/historyApi'

const props = defineProps({
    /** Post whose history to show. */
    postId: { type: Number, required: true },
    /** Changes when a run was saved, to reload the list. */
    refreshKey: { type: [Number, String], default: 0 },
})

const items = ref([])
const page = ref(0)
const pages = ref(0)
const loading = ref(false)
const error = ref('')
const openRun = ref(0)

let requestId = 0

// An administrator sees everyone's runs; name the user only when the list has more than one.
const manyUsers = computed(() => new Set(items.value.map((item) => item.user_id)).size > 1)

/**
 * Load a page of the post's runs; page 1 replaces the list, later pages add to it.
 *
 * A slower answer to an older request (another post, or a reload) is ignored.
 *
 * @since 1.0.0
 *
 * @param {number} target Page number.
 * @returns {Promise<void>}
 */
async function load(target) {
    if (!props.postId) return
    const id = ++requestId
    loading.value = true
    error.value = ''
    try {
        const result = await listHistory({ post_id: props.postId }, target)
        if (id !== requestId) return
        items.value = target === 1 ? result.items || [] : items.value.concat(result.items || [])
        page.value = result.page || target
        pages.value = result.pages || 0
    } catch (e) {
        if (id === requestId) error.value = e.message || __( 'Could not load the history.', 'statute-seo' )
    } finally {
        if (id === requestId) loading.value = false
    }
}

onMounted(() => load(1))
watch(() => [props.postId, props.refreshKey], () => load(1))
</script>

<style scoped>
.post-history__note,
.post-history__error {
    font-size: 12.5px;
    margin: 8px 0 0;
}
.post-history__error {
    color: var(--red);
}
.post-history__list {
    margin: 8px 0;
    padding: 0;
    list-style: none;
}
.post-history__item {
    padding: 10px 0;
    border-top: 1px solid var(--line);
}
.post-history__meta {
    display: flex;
    justify-content: space-between;
    gap: 8px;
    font-size: 12.5px;
}
.post-history__excerpt {
    margin: 4px 0 6px;
    font-size: 12.5px;
    line-height: 1.5;
    color: var(--ink-2);
    overflow-wrap: anywhere;
}
.post-history__actions {
    gap: 8px;
    align-items: center;
    font-size: 12px;
}
</style>
