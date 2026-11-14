<template>
    <section class="card ai-history">
        <div class="ai-history__head">
            <div>
                <div class="eyebrow">{{ __( 'Content AI history', 'statute-seo' ) }}</div>
                <p class="dim ai-history__lead">
                    {{ options.can_view_all
                        ? __( 'Everything the AI wrote on this site, newest first. You see every user’s runs because you can manage the site.', 'statute-seo' )
                        : __( 'Everything the AI wrote for you, newest first.', 'statute-seo' ) }}
                </p>
            </div>
        </div>

        <form class="ai-history__filters" role="search" @submit.prevent="search">
            <label class="ai-history__field ai-history__field--wide">
                <span>{{ __( 'Search', 'statute-seo' ) }}</span>
                <input v-model="filters.search" type="search" class="input" maxlength="100" :placeholder="__( 'Words in the text', 'statute-seo' )" />
            </label>
            <label class="ai-history__field">
                <span>{{ __( 'Type', 'statute-seo' ) }}</span>
                <select v-model="filters.kind" class="select" @change="search">
                    <option value="">{{ __( 'Any type', 'statute-seo' ) }}</option>
                    <option v-for="kind in options.kinds" :key="kind" :value="kind">{{ kindLabel(kind) }}</option>
                </select>
            </label>
            <label class="ai-history__field">
                <span>{{ __( 'Tool', 'statute-seo' ) }}</span>
                <select v-model="filters.tool" class="select" @change="search">
                    <option value="">{{ __( 'Any tool', 'statute-seo' ) }}</option>
                    <option v-for="tool in options.tools" :key="tool" :value="tool">{{ toolLabel(tool) }}</option>
                </select>
            </label>
            <label v-if="options.can_view_all" class="ai-history__field">
                <span>{{ __( 'User', 'statute-seo' ) }}</span>
                <select v-model.number="filters.user_id" class="select" @change="search">
                    <option :value="0">{{ __( 'Everyone', 'statute-seo' ) }}</option>
                    <option v-for="user in options.users" :key="user.id" :value="user.id">{{ user.name }}</option>
                </select>
            </label>
            <label class="ai-history__field">
                <span>{{ __( 'From', 'statute-seo' ) }}</span>
                <input v-model="filters.from" type="date" class="input" @change="search" />
            </label>
            <label class="ai-history__field">
                <span>{{ __( 'To', 'statute-seo' ) }}</span>
                <input v-model="filters.to" type="date" class="input" @change="search" />
            </label>
            <div class="ai-history__buttons">
                <button type="submit" class="btn btn--sm btn--primary">{{ __( 'Search', 'statute-seo' ) }}</button>
                <button v-if="filtered" type="button" class="btn btn--ghost btn--sm" @click="reset">{{ __( 'Clear filters', 'statute-seo' ) }}</button>
            </div>
        </form>

        <p v-if="filters.post_id" class="ai-history__post-filter">
            {{ sprintf( /* translators: %s: post title. */ __( 'Showing runs for: %s', 'statute-seo' ), postFilterLabel ) }}
            <button type="button" class="btn btn--ghost btn--sm" @click="filterByPost(0)">{{ __( 'Show all posts', 'statute-seo' ) }}</button>
        </p>

        <p v-if="error" class="ai-history__error" role="alert">
            {{ error }}
            <button type="button" class="btn btn--ghost btn--sm" @click="load(page)">{{ __( 'Retry', 'statute-seo' ) }}</button>
        </p>

        <p v-else-if="loading && !items.length" class="dim" role="status">{{ __( 'Loading history…', 'statute-seo' ) }}</p>

        <p v-else-if="!items.length" class="dim ai-history__empty">
            {{ filtered
                ? __( 'No runs match these filters.', 'statute-seo' )
                : __( 'Nothing yet. Text you write with Content AI is saved here, on this site.', 'statute-seo' ) }}
        </p>

        <div v-else class="ai-history__table-wrap" :aria-busy="loading ? 'true' : 'false'">
            <table class="table ai-history__table">
                <thead>
                    <tr>
                        <th scope="col">{{ __( 'Date', 'statute-seo' ) }}</th>
                        <th scope="col">{{ __( 'Tool', 'statute-seo' ) }}</th>
                        <th scope="col">{{ __( 'Text', 'statute-seo' ) }}</th>
                        <th scope="col">{{ __( 'Post', 'statute-seo' ) }}</th>
                        <th v-if="options.can_view_all" scope="col">{{ __( 'User', 'statute-seo' ) }}</th>
                        <th scope="col" class="ai-history__num">{{ __( 'Credits', 'statute-seo' ) }}</th>
                        <th scope="col"><span class="screen-reader-text">{{ __( 'Actions', 'statute-seo' ) }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="item in items" :key="item.id">
                        <td class="ai-history__date">{{ item.date }}</td>
                        <td>
                            <div>{{ toolLabel(item.tool) || kindLabel(item.kind) }}</div>
                            <div class="dim ai-history__small">
                                {{ kindLabel(item.kind) }}<template v-if="item.status !== 'done'"> · {{ statusLabel(item.status) }}</template>
                            </div>
                        </td>
                        <td class="ai-history__excerpt">{{ item.excerpt || '—' }}</td>
                        <td>
                            <template v-if="item.post_id">
                                <button type="button" class="ai-history__link" :title="__( 'Show only this post', 'statute-seo' )" @click="filterByPost(item.post_id, item.post_title)">
                                    {{ item.post_title || sprintf( /* translators: %d: post ID. */ __( 'Post #%d', 'statute-seo' ), item.post_id ) }}
                                </button>
                            </template>
                            <span v-else class="dim">—</span>
                        </td>
                        <td v-if="options.can_view_all">{{ item.user_name }}</td>
                        <td class="ai-history__num mono">{{ item.credits }}</td>
                        <td class="ai-history__actions">
                            <button type="button" class="btn btn--ghost btn--sm" @click="openRun = item.id">{{ __( 'View', 'statute-seo' ) }}</button>
                            <a v-if="item.edit_link" class="btn btn--ghost btn--sm" :href="item.edit_link">{{ __( 'Open post', 'statute-seo' ) }}</a>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-if="pages > 1" class="row ai-history__pager">
            <span class="dim">{{ sprintf( /* translators: %d: number of runs. */ _n( '%d run', '%d runs', total, 'statute-seo' ), total ) }}</span>
            <div class="row" style="gap: 6px;">
                <button type="button" class="btn btn--ghost btn--sm" :disabled="page <= 1 || loading" @click="load(page - 1)">{{ __( 'Previous', 'statute-seo' ) }}</button>
                <span class="dim">{{ sprintf( /* translators: 1: current page, 2: number of pages. */ __( 'Page %1$d of %2$d', 'statute-seo' ), page, pages ) }}</span>
                <button type="button" class="btn btn--ghost btn--sm" :disabled="page >= pages || loading" @click="load(page + 1)">{{ __( 'Next', 'statute-seo' ) }}</button>
            </div>
        </div>

        <RunDetail :run-id="openRun" @close="openRun = 0" />
    </section>
</template>

<script setup>
/**
 * Statute SEO - History tab on the AI page.
 *
 * Lists the Content AI runs saved on this site, newest first, 20 a page:
 * the user's own, or everyone's for an administrator. Filters by type,
 * tool, user (administrators), date and post, and searches the text. View
 * opens the run with its full text, Copy and Open the post. How long runs
 * are kept is the history retention setting in the AI settings.
 *
 * @since 1.0.0
 */
import { computed, onMounted, reactive, ref } from 'vue'
import { __, _n, sprintf } from '@wordpress/i18n'
import RunDetail from '@/js/writing/components/RunDetail.vue'
import { historyFilters, kindLabel, listHistory, statusLabel, toolLabel } from '@/js/writing/historyApi'

const EMPTY = { search: '', kind: '', tool: '', user_id: 0, post_id: 0, from: '', to: '' }

const filters = reactive({ ...EMPTY })
const options = reactive({ can_view_all: false, kinds: [], tools: [], users: [] })
const items = ref([])
const total = ref(0)
const page = ref(1)
const pages = ref(0)
const loading = ref(false)
const error = ref('')
const openRun = ref(0)
const postTitle = ref('')

let requestId = 0

const filtered = computed(() => Object.keys(EMPTY).some((key) => filters[key] !== EMPTY[key]))
const postFilterLabel = computed(() => postTitle.value || sprintf( /* translators: %d: post ID. */ __( 'Post #%d', 'statute-seo' ), filters.post_id ))

/**
 * Load a page of runs with the current filters.
 *
 * A slower answer to an older request is ignored.
 *
 * @since 1.0.0
 *
 * @param {number} target Page number.
 * @returns {Promise<void>}
 */
async function load(target) {
    const id = ++requestId
    loading.value = true
    error.value = ''
    try {
        const result = await listHistory(filters, target)
        if (id !== requestId) return
        items.value = result.items || []
        total.value = result.total || 0
        page.value = result.page || target
        pages.value = result.pages || 0
    } catch (e) {
        if (id === requestId) error.value = e.message || __( 'Could not load the history.', 'statute-seo' )
    } finally {
        if (id === requestId) loading.value = false
    }
}

/**
 * Run the search from the first page.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function search() {
    load(1)
}

/**
 * Clear every filter and reload.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function reset() {
    Object.assign(filters, EMPTY)
    postTitle.value = ''
    load(1)
}

/**
 * Show only the runs for one post, or for every post.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post ID, or 0 for every post.
 * @param {string} title  Post title shown in the filter note.
 * @returns {void}
 */
function filterByPost(postId, title = '') {
    filters.post_id = postId
    postTitle.value = title
    load(1)
}

onMounted(async () => {
    load(1)
    try {
        Object.assign(options, await historyFilters())
    } catch {
        /* The list still works without the filter options. */
    }
})
</script>

<style scoped>
.ai-history__lead {
    margin: 6px 0 14px;
    font-size: 13px;
}
.ai-history__filters {
    display: flex;
    flex-wrap: wrap;
    gap: 10px 12px;
    align-items: flex-end;
    margin-bottom: 16px;
}
.ai-history__field {
    display: flex;
    flex-direction: column;
    gap: 4px;
    min-width: 130px;
    font-size: 12px;
    color: var(--ink-2);
}
.ai-history__field--wide {
    flex: 1 1 220px;
}
.ai-history__buttons {
    display: flex;
    gap: 6px;
}
.ai-history__post-filter {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 13px;
}
.ai-history__table-wrap {
    overflow-x: auto;
}
.ai-history__table {
    width: 100%;
}
.ai-history__date {
    white-space: nowrap;
    font-size: 12.5px;
}
.ai-history__small {
    font-size: 11.5px;
}
.ai-history__excerpt {
    max-width: 380px;
    font-size: 13px;
    color: var(--ink-2);
}
.ai-history__num {
    text-align: right;
}
.ai-history__actions {
    white-space: nowrap;
}
.ai-history__link {
    padding: 0;
    border: 0;
    background: none;
    color: var(--accent);
    text-align: left;
    cursor: pointer;
    font: inherit;
}
.ai-history__link:hover,
.ai-history__link:focus-visible {
    text-decoration: underline;
}
.ai-history__pager {
    justify-content: space-between;
    align-items: center;
    margin-top: 14px;
    font-size: 12.5px;
}
.ai-history__error {
    color: var(--red);
    font-size: 13px;
}
.ai-history__empty {
    font-size: 13px;
}
</style>
