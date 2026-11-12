<template>
    <div class="kwr">
        <form class="kwr__form" @submit.prevent>
            <label class="kwr__label" for="statute-seo-kwr-seed">{{ __( 'Seed keyword', 'statute-seo' ) }}</label>
            <input
                id="statute-seo-kwr-seed"
                v-model="seed"
                class="input"
                type="text"
                :maxlength="SEED_MAX_LENGTH"
                :placeholder="__( 'For example: running shoes', 'statute-seo' )"
            >
            <fieldset v-if="liveOffered" class="kwr__sources">
                <legend class="kwr__label">{{ __( 'Data source', 'statute-seo' ) }}</legend>
                <label class="kwr__source">
                    <input v-model="source" type="radio" value="ai">
                    {{ __( 'AI estimates', 'statute-seo' ) }}
                </label>
                <label class="kwr__source">
                    <input v-model="source" type="radio" value="dataforseo">
                    {{ __( 'Live search data', 'statute-seo' ) }}
                    <span v-if="livePlanNote" class="dim kwr__plan">({{ livePlanNote }})</span>
                </label>
            </fieldset>
            <div>
                <AiActionButton
                    :label="__( 'Research keywords', 'statute-seo' )"
                    :busy-label="__( 'Researching…', 'statute-seo' )"
                    :action="action"
                    icon="search"
                    :run="run"
                    :loading="job.polling.value"
                    @error="onError"
                />
            </div>
        </form>

        <p v-if="job.polling.value" class="dim kwr__note" role="status">
            {{ __( 'Researching on Statute Cloud. Results appear here when they are ready.', 'statute-seo' ) }}
        </p>
        <p v-if="errorText" class="kwr__error" role="alert">{{ errorText }}</p>
        <p class="screen-reader-text" role="status" aria-live="polite">{{ announcement }}</p>

        <div v-if="rows.length" class="kwr__results">
            <p class="dim kwr__note">
                {{ resultsLabel }}
            </p>
            <table class="kwr__table">
                <thead>
                    <tr>
                        <th scope="col">{{ __( 'Keyword', 'statute-seo' ) }}</th>
                        <th scope="col" class="kwr__num">{{ __( 'Volume', 'statute-seo' ) }}</th>
                        <th scope="col" class="kwr__num">{{ __( 'Difficulty', 'statute-seo' ) }}</th>
                        <th scope="col">{{ __( 'Intent', 'statute-seo' ) }}</th>
                        <th scope="col"><span class="screen-reader-text">{{ __( 'Actions', 'statute-seo' ) }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in rows" :key="row.term">
                        <td>{{ row.term }}</td>
                        <td class="kwr__num mono">{{ formatNumber(row.search_volume) }}</td>
                        <td class="kwr__num mono">{{ row.difficulty }}</td>
                        <td>{{ intentLabel(row.intent) }}</td>
                        <td class="kwr__action">
                            <template v-if="canAdd">
                                <span v-if="isFocus(row.term)" class="dim">
                                    <Icon name="check" :size="11" />
                                    {{ __( 'Added', 'statute-seo' ) }}
                                </span>
                                <button
                                    v-else
                                    type="button"
                                    class="btn btn--sm"
                                    :disabled="focusFull"
                                    :title="focusFull ? fullHint : ''"
                                    @click="emit( 'add', row.term )"
                                >
                                    <Icon name="plus" :size="11" />
                                    {{ __( 'Add to focus keywords', 'statute-seo' ) }}
                                </button>
                            </template>
                            <button v-else type="button" class="btn btn--sm" @click="copy( row.term )">
                                {{ __( 'Copy', 'statute-seo' ) }}
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p v-else-if="record.status === 'completed'" class="dim kwr__note">
            {{ __( 'No keywords came back for this seed. Try a broader one.', 'statute-seo' ) }}
        </p>
    </div>
</template>

<script setup>
/**
 * Statute SEO - Keyword research panel.
 *
 * Seed keyword in, a table of keyword ideas out (keyword, search volume,
 * difficulty, intent). Runs AI keyword research on Statute Cloud, or live
 * DataForSEO keyword ideas when the cloud prices them, naming the plan the
 * live data needs when the current plan ranks too low. Results arrive by
 * polling and stay saved for the user, so a reload shows the last run.
 *
 * Shown as a tool on the AI page and as a section of the editor drawer AI
 * tab. With `focusKeywords` (the drawer) each row adds to the post's focus
 * keywords through the `add` event; without it (the AI page, which has no
 * post) each row can be copied.
 *
 * @since 1.0.0
 */
import { computed, onMounted, ref, watch } from 'vue'
import { __, _n, sprintf } from '@wordpress/i18n'
import { message } from 'ant-design-vue'
import Icon from '@/js/components/ui/Icon.vue'
import AiActionButton from '@/js/components/ai/AiActionButton.vue'
import { refreshCloudContext, useCloudContext } from '@/js/cloud/cloudContext'
import { useJobResult } from '@/js/composables/useJobResult'
import { planNote } from '@/js/pages/ai/aiCatalog'
import {
    DATAFORSEO_ACTION,
    MAX_FOCUS_KEYWORDS,
    fetchKeywordResearch,
    hasFocusKeyword,
    liveDataOffered,
    startKeywordResearch,
} from '@/js/cloud/keywordResearch'

const props = defineProps({
    // Tool definition when shown on the AI page.
    tool: { type: Object, default: null },
    // Seed to start from, for example the post's first focus keyword.
    initialSeed: { type: String, default: '' },
    // The post's focus keywords; null where there is no post.
    focusKeywords: { type: Array, default: null },
})

const emit = defineEmits(['add'])

const SEED_MAX_LENGTH = 80

const INTENTS = {
    informational: __( 'Informational', 'statute-seo' ),
    navigational: __( 'Navigational', 'statute-seo' ),
    commercial: __( 'Commercial', 'statute-seo' ),
    transactional: __( 'Transactional', 'statute-seo' ),
}

const cloud = useCloudContext()
const job = useJobResult({ fetchStatus: fetchKeywordResearch, intervalMs: 3000, maxAttempts: 100 })

const seed = ref(props.initialSeed)
const source = ref('ai')
const record = ref({ status: 'idle', keywords: [], message: '' })
const errorText = ref('')
// Spoken when a run finishes, since the results replace the form's busy state.
const announcement = ref('')

const liveOffered = computed(() => liveDataOffered(cloud))
const livePlanNote = computed(() => planNote(cloud, DATAFORSEO_ACTION))
const action = computed(() => (source.value === 'dataforseo' && liveOffered.value ? DATAFORSEO_ACTION : 'keyword_research'))
const rows = computed(() => (Array.isArray(record.value.keywords) ? record.value.keywords : []))
const canAdd = computed(() => Array.isArray(props.focusKeywords))
const focusFull = computed(() => canAdd.value && props.focusKeywords.length >= MAX_FOCUS_KEYWORDS)
/* translators: %d: most focus keywords a post can have */
const fullHint = sprintf( __( 'A post can have up to %d focus keywords.', 'statute-seo' ), MAX_FOCUS_KEYWORDS )

const resultsLabel = computed(() => {
    const from = record.value.source === 'dataforseo'
        ? __( 'live search data', 'statute-seo' )
        : __( 'AI estimates', 'statute-seo' )
    /* translators: 1: seed keyword, 2: data source, for example "AI estimates" */
    return sprintf( __( 'Ideas for “%1$s” from %2$s.', 'statute-seo' ), record.value.seed, from )
})

watch(() => props.initialSeed, (value) => {
    if (!seed.value.trim() && value) seed.value = value
})

watch(liveOffered, (offered) => {
    if (!offered) source.value = 'ai'
})

watch(job.status, (status) => {
    if (status === 'completed' || status === 'failed') {
        if (job.result.value) record.value = job.result.value
        if (status === 'completed') announceFound()
        // Statute Cloud charges nothing for a run it failed, but a run this site could not save was charged; show the balance as it is now.
        if (status === 'failed') refreshCloudContext(true)
        errorText.value = status === 'failed' ? (job.error.value || __( 'Keyword research failed. Try again.', 'statute-seo' )) : ''
    } else if (status === 'timeout') {
        errorText.value = __( 'Keyword research is taking longer than usual. Reload the page later to see the results.', 'statute-seo' )
    }
})

/**
 * Start a run and poll for its result.
 *
 * @returns {Promise<void>}
 */
async function run() {
    errorText.value = ''
    announcement.value = ''
    const started = await startKeywordResearch(seed.value.trim(), action.value === DATAFORSEO_ACTION ? 'dataforseo' : 'ai')
    show(started)
    if (started && started.status === 'completed') announceFound()
}

/**
 * Announce how many keyword ideas the run found.
 *
 * @returns {void}
 */
function announceFound() {
    /* translators: %d: keyword ideas found */
    announcement.value = sprintf( _n( '%d keyword idea found.', '%d keyword ideas found.', rows.value.length, 'statute-seo' ), rows.value.length )
}

/**
 * Show a run, polling while it is pending.
 *
 * @param {Object} found Run from the server.
 * @returns {void}
 */
function show(found) {
    if (!found || typeof found !== 'object') return
    if (found.status === 'pending') {
        job.start()
        return
    }
    record.value = found
    errorText.value = found.status === 'failed' ? found.message : ''
}

/**
 * Show an error the dialogs did not handle.
 *
 * @param {Error} err Error from the run.
 * @returns {void}
 */
function onError(err) {
    errorText.value = (err && err.message) || __( 'Keyword research failed. Try again.', 'statute-seo' )
}

/**
 * Whether a term is already a focus keyword.
 *
 * @param {string} term Keyword.
 * @returns {boolean}
 */
function isFocus(term) {
    return hasFocusKeyword(props.focusKeywords, term)
}

/**
 * Translated intent.
 *
 * @param {string} intent Intent slug.
 * @returns {string} Label, or a dash when unknown.
 */
function intentLabel(intent) {
    return INTENTS[intent] || '—'
}

/**
 * Format a count for the table.
 *
 * @param {number} value Count.
 * @returns {string}
 */
function formatNumber(value) {
    return Number(value || 0).toLocaleString()
}

/**
 * Copy a keyword to the clipboard.
 *
 * @param {string} term Keyword.
 * @returns {Promise<void>}
 */
async function copy(term) {
    try {
        await navigator.clipboard.writeText(term)
        message.success(__( 'Keyword copied.', 'statute-seo' ))
    } catch (err) {
        message.error(__( 'Could not copy the keyword.', 'statute-seo' ))
    }
}

onMounted(async () => {
    try {
        const found = await fetchKeywordResearch()
        if (!seed.value.trim() && found && found.seed) seed.value = found.seed
        show(found)
    } catch (err) {
        // No saved run to show; the form still works.
    }
})
</script>

<style scoped>
.kwr__form {
    display: flex;
    flex-direction: column;
    gap: 10px;
}
.kwr__label {
    font-size: 12px;
    font-weight: 600;
}
.kwr__sources {
    border: 0;
    margin: 0;
    padding: 0;
    display: flex;
    flex-wrap: wrap;
    gap: 6px 16px;
}
.kwr__sources legend {
    margin-bottom: 4px;
}
.kwr__source {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 13px;
}
.kwr__plan {
    font-size: 12px;
}
.kwr__note {
    font-size: 12px;
    margin: 10px 0 0;
}
.kwr__error {
    font-size: 12px;
    margin: 10px 0 0;
    color: var(--red);
}
.kwr__results {
    overflow-x: auto;
}
.kwr__table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 8px;
    font-size: 13px;
}
.kwr__table th,
.kwr__table td {
    padding: 7px 8px;
    border-bottom: 1px solid var(--line, #e4e4e7);
    text-align: left;
    vertical-align: middle;
}
.kwr__table th {
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.04em;
}
.kwr__num {
    text-align: right !important;
    white-space: nowrap;
}
.kwr__action {
    text-align: right !important;
    white-space: nowrap;
}
</style>
