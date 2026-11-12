<template>
    <div class="cbrief">
        <form class="cbrief__form" @submit.prevent>
            <label class="cbrief__label" :for="`${uid}-keyword`">{{ __( 'Target keyword', 'statute-seo' ) }}</label>
            <input
                :id="`${uid}-keyword`"
                v-model="keyword"
                class="input"
                type="text"
                :maxlength="KEYWORD_MAX_LENGTH"
                :placeholder="__( 'For example: trail running shoes', 'statute-seo' )"
            >
            <label class="cbrief__label" :for="`${uid}-country`">{{ __( 'Search results from', 'statute-seo' ) }}</label>
            <select :id="`${uid}-country`" v-model="country" class="input">
                <option v-for="option in countries" :key="option.value" :value="option.value">{{ option.label }}</option>
            </select>
            <div>
                <AiActionButton
                    :label="__( 'Create brief', 'statute-seo' )"
                    :busy-label="__( 'Creating brief…', 'statute-seo' )"
                    :action="CONTENT_BRIEF_ACTION"
                    icon="log"
                    :run="run"
                    :loading="job.polling.value"
                    @error="onError"
                />
            </div>
        </form>

        <p v-if="job.polling.value" class="dim cbrief__note" role="status">
            {{ __( 'Reading the search results and writing the brief on Statute Cloud. It appears here when it is ready.', 'statute-seo' ) }}
        </p>
        <div v-if="notConfigured" class="cbrief__notice" role="status">
            <strong>{{ __( 'Live search data is not configured on Statute Cloud yet', 'statute-seo' ) }}</strong>
            <p>{{ __( 'Content briefs are written from the live search results, so they cannot run until Statute Cloud sets that up. No credits were charged.', 'statute-seo' ) }}</p>
        </div>
        <p v-if="errorText" class="cbrief__error" role="alert">{{ errorText }}</p>
        <p class="screen-reader-text" role="status" aria-live="polite">{{ announcement }}</p>

        <div v-if="hasBrief" class="cbrief__result">
            <p class="dim cbrief__note">{{ briefLabel }}</p>

            <div class="cbrief__actions">
                <button type="button" class="btn btn--primary btn--sm" :disabled="drafting" :aria-busy="drafting ? 'true' : 'false'" @click="createDraft">
                    <Icon name="plus" :size="11" />
                    {{ drafting ? __( 'Creating draft…', 'statute-seo' ) : __( 'Create draft post from brief', 'statute-seo' ) }}
                </button>
                <a v-if="draftUrl" :href="draftUrl" class="btn btn--sm">
                    <Icon name="external" :size="11" />
                    {{ __( 'Edit the draft', 'statute-seo' ) }}
                </a>
            </div>
            <p v-if="draftError" class="cbrief__error" role="alert">{{ draftError }}</p>

            <dl class="cbrief__facts">
                <div v-if="brief.target_word_count">
                    <dt>{{ __( 'Target length', 'statute-seo' ) }}</dt>
                    <dd>{{ wordsLabel }}</dd>
                </div>
            </dl>

            <h3 class="cbrief__heading">{{ __( 'Outline', 'statute-seo' ) }}</h3>
            <ul class="cbrief__outline">
                <li
                    v-for="(row, i) in brief.outline"
                    :key="`o-${i}`"
                    :class="{ 'cbrief__outline-sub': row.level === 3 }"
                >
                    <span class="cbrief__level mono">{{ row.level === 3 ? 'H3' : 'H2' }}</span>
                    {{ row.text }}
                </li>
            </ul>

            <template v-if="brief.questions.length">
                <h3 class="cbrief__heading">{{ __( 'Questions to answer', 'statute-seo' ) }}</h3>
                <ul class="cbrief__list">
                    <li v-for="(question, i) in brief.questions" :key="`q-${i}`">{{ question }}</li>
                </ul>
            </template>

            <template v-if="brief.related_terms.length">
                <h3 class="cbrief__heading">{{ __( 'Related terms', 'statute-seo' ) }}</h3>
                <ul class="cbrief__terms">
                    <li v-for="(term, i) in brief.related_terms" :key="`r-${i}`" class="cbrief__term">{{ term }}</li>
                </ul>
            </template>

            <template v-if="pages.length">
                <h3 class="cbrief__heading">{{ __( 'Competing pages', 'statute-seo' ) }}</h3>
                <ol class="cbrief__list">
                    <li v-for="(page, i) in pages" :key="`p-${i}`">
                        <a :href="page.url" target="_blank" rel="noopener noreferrer">{{ page.title || page.url }}</a>
                        <span class="dim"> · {{ page.domain }}</span>
                    </li>
                </ol>
            </template>
        </div>
        <p v-else-if="record.status === 'completed'" class="dim cbrief__note">
            {{ __( 'The brief came back without an outline. Try a broader keyword.', 'statute-seo' ) }}
        </p>
    </div>
</template>

<script setup>
/**
 * Statute SEO - Content brief panel.
 *
 * Keyword and country in; an outline, questions to answer, a target length,
 * related terms and the competing pages out, written by Statute Cloud from
 * the live search results. One click turns the brief into a draft post with
 * the outline as its headings. The brief arrives by polling and stays saved
 * for the user, so a reload shows the last one.
 *
 * Shown as a tool on the AI page and as a section of the editor drawer AI
 * tab, where it starts from the post's first focus keyword.
 *
 * @since 1.0.0
 */
import { computed, onMounted, ref, watch } from 'vue'
import { __, _n, sprintf } from '@wordpress/i18n'
import Icon from '@/js/components/ui/Icon.vue'
import AiActionButton from '@/js/components/ai/AiActionButton.vue'
import { refreshCloudContext } from '@/js/cloud/cloudContext'
import { httpUrl } from '@/js/cloud/urls'
import { useJobResult } from '@/js/composables/useJobResult'
import {
    CONTENT_BRIEF_ACTION,
    countryOptions,
    createContentBriefDraft,
    defaultCountry,
    fetchContentBrief,
    isSerpNotConfigured,
    startContentBrief,
} from '@/js/cloud/contentBrief'

const props = defineProps({
    // Tool definition when shown on the AI page.
    tool: { type: Object, default: null },
    // Keyword to start from, for example the post's first focus keyword.
    initialKeyword: { type: String, default: '' },
})

const KEYWORD_MAX_LENGTH = 80

// Unique ids, since the panel can show on a page that already has one.
const uid = `statute-seo-cbrief-${Math.random().toString(36).slice(2, 8)}`
const languageTag = (typeof document !== 'undefined' && document.documentElement.lang) || 'en'
const countries = countryOptions(languageTag)

const job = useJobResult({ fetchStatus: fetchContentBrief, intervalMs: 4000, maxAttempts: 90 })

const keyword = ref(props.initialKeyword)
const country = ref(defaultCountry(languageTag))
const record = ref({ status: 'idle', brief: {}, message: '' })
const errorText = ref('')
const notConfigured = ref(false)
const drafting = ref(false)
const draftUrl = ref('')
const draftError = ref('')
// Spoken when a brief arrives, since it replaces the form's busy state.
const announcement = ref('')

const brief = computed(() => {
    const raw = (record.value && record.value.brief) || {}
    return {
        outline: Array.isArray(raw.outline) ? raw.outline : [],
        questions: Array.isArray(raw.questions) ? raw.questions : [],
        related_terms: Array.isArray(raw.related_terms) ? raw.related_terms : [],
        competing_urls: Array.isArray(raw.competing_urls) ? raw.competing_urls : [],
        target_word_count: Number(raw.target_word_count) || 0,
    }
})
const hasBrief = computed(() => record.value.status === 'completed' && brief.value.outline.length > 0)
// Links only to web pages, whatever the stored brief holds.
const pages = computed(() => brief.value.competing_urls.filter((page) => page && httpUrl(page.url)))
const countryName = computed(() => {
    const match = countries.find((option) => option.value === record.value.country)
    return match ? match.label : record.value.country
})
const briefLabel = computed(() => {
    /* translators: 1: keyword, 2: country name */
    return sprintf( __( 'Brief for “%1$s” from the search results in %2$s.', 'statute-seo' ), record.value.keyword, countryName.value )
})
const wordsLabel = computed(() => {
    const words = brief.value.target_word_count
    /* translators: %s: number of words */
    return sprintf( _n( 'About %s word', 'About %s words', words, 'statute-seo' ), words.toLocaleString() )
})

watch(() => props.initialKeyword, (value) => {
    if (!keyword.value.trim() && value) keyword.value = value
})

watch(job.status, (status) => {
    if (status === 'completed' || status === 'failed') {
        if (job.result.value) show(job.result.value)
        if (status === 'completed') announcement.value = __( 'The content brief is ready.', 'statute-seo' )
        // Statute Cloud charges nothing for a brief it failed, but a brief this site could not save was charged; show the balance as it is now.
        if (status === 'failed') {
            refreshCloudContext(true)
            errorText.value = job.error.value || __( 'The content brief failed. Try again.', 'statute-seo' )
        }
    } else if (status === 'timeout') {
        errorText.value = __( 'The content brief is taking longer than usual. Reload the page later to see it.', 'statute-seo' )
    }
})

/**
 * Start a brief and poll for it.
 *
 * @returns {Promise<void>}
 */
async function run() {
    errorText.value = ''
    notConfigured.value = false
    announcement.value = ''
    draftUrl.value = ''
    draftError.value = ''
    const started = await startContentBrief(keyword.value.trim(), country.value)
    show(started)
    if (started && started.status === 'completed') announcement.value = __( 'The content brief is ready.', 'statute-seo' )
}

/**
 * Show a brief record, polling while it is pending.
 *
 * @param {Object} found Record from the server.
 * @returns {void}
 */
function show(found) {
    if (!found || typeof found !== 'object') return
    // A pending record replaces the old brief, so its draft button is not offered while the server has no brief to draft.
    record.value = found
    if (found.status === 'pending') {
        job.start()
        return
    }
    errorText.value = found.status === 'failed' ? found.message : ''
}

/**
 * Show an error the dialogs did not handle.
 *
 * Live search data that is not configured is not an outage, so it gets its
 * own notice instead of an error.
 *
 * @param {Error} err Error from the run.
 * @returns {void}
 */
function onError(err) {
    if (isSerpNotConfigured(err)) {
        notConfigured.value = true
        return
    }
    errorText.value = (err && err.message) || __( 'The content brief failed. Try again.', 'statute-seo' )
}

/**
 * Turn the brief into a draft post and offer a link to it.
 *
 * @returns {Promise<void>}
 */
async function createDraft() {
    drafting.value = true
    draftError.value = ''
    try {
        const draft = await createContentBriefDraft()
        draftUrl.value = (draft && draft.edit_url) || ''
        announcement.value = __( 'Draft post created.', 'statute-seo' )
    } catch (err) {
        draftError.value = (err && err.message) || __( 'Could not create the draft post.', 'statute-seo' )
    } finally {
        drafting.value = false
    }
}

onMounted(async () => {
    try {
        const found = await fetchContentBrief()
        if (found && found.keyword) {
            if (!keyword.value.trim()) keyword.value = found.keyword
            if (found.country) country.value = found.country
        }
        show(found)
    } catch (err) {
        // No saved brief to show; the form still works.
    }
})
</script>

<style scoped>
.cbrief__form {
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.cbrief__label {
    font-size: 12px;
    font-weight: 600;
}
.cbrief__note {
    font-size: 12px;
    margin: 10px 0 0;
}
.cbrief__error {
    font-size: 12px;
    margin: 10px 0 0;
    color: var(--red);
}
.cbrief__notice {
    margin-top: 12px;
    padding: 10px 12px;
    border: 1px solid var(--line, #e4e4e7);
    border-radius: 6px;
    font-size: 13px;
    line-height: 1.5;
}
.cbrief__notice p {
    margin: 4px 0 0;
}
.cbrief__actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 10px;
}
.cbrief__facts {
    margin: 12px 0 0;
    font-size: 13px;
}
.cbrief__facts dt {
    font-weight: 600;
    display: inline;
}
.cbrief__facts dt::after {
    content: ': ';
}
.cbrief__facts dd {
    display: inline;
    margin: 0;
}
.cbrief__heading {
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    margin: 16px 0 6px;
}
.cbrief__outline,
.cbrief__list {
    margin: 0;
    padding-left: 0;
    font-size: 13px;
    line-height: 1.6;
}
.cbrief__outline {
    list-style: none;
}
.cbrief__list {
    padding-left: 18px;
}
.cbrief__outline-sub {
    padding-left: 18px;
}
.cbrief__level {
    display: inline-block;
    min-width: 24px;
    font-size: 10px;
    opacity: 0.6;
}
.cbrief__terms {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}
.cbrief__term {
    font-size: 12px;
    padding: 2px 8px;
    border: 1px solid var(--line, #e4e4e7);
    border-radius: 999px;
}
</style>
