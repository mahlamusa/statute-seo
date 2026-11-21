<template>
    <div class="rank">
        <div class="rank__head">
            <div>
                <p class="dim rank__note" aria-live="polite">{{ usageLabel }}</p>
                <p v-if="priceLabel" class="dim rank__note">{{ priceLabel }}</p>
            </div>
            <div v-if="locale" class="rank__range">
                <span :id="`${uid}-locale`">{{ __( 'Google results in', 'statute-seo' ) }}</span>
                <select v-model="locale.country" class="input" :aria-label="__( 'Country', 'statute-seo' )" :aria-describedby="`${uid}-locale`" :disabled="savingLocale" @change="saveLocale">
                    <option v-for="option in countries" :key="option.value" :value="option.value">{{ option.label }}</option>
                </select>
                <select v-model="locale.language" class="input" :aria-label="__( 'Language', 'statute-seo' )" :aria-describedby="`${uid}-locale`" :disabled="savingLocale" @change="saveLocale">
                    <option v-for="option in languages" :key="option.value" :value="option.value">{{ option.label }}</option>
                </select>
            </div>
            <label class="rank__range">
                <span>{{ __( 'History', 'statute-seo' ) }}</span>
                <select v-model.number="days" class="input" @change="load">
                    <option v-for="range in RANK_RANGES" :key="range" :value="range">{{ rangeLabel(range) }}</option>
                </select>
            </label>
        </div>

        <form class="rank__form" @submit.prevent>
            <label class="rank__label" for="statute-seo-rank-keywords">{{ __( 'Keywords to track', 'statute-seo' ) }}</label>
            <textarea
                id="statute-seo-rank-keywords"
                v-model="input"
                class="input"
                rows="2"
                :placeholder="__( 'One per line, or separated by commas', 'statute-seo' )"
            />
            <div class="rank__actions">
                <AiActionButton
                    :label="__( 'Track keywords', 'statute-seo' )"
                    :busy-label="__( 'Adding…', 'statute-seo' )"
                    icon="plus"
                    action="rank_check"
                    :run="trackTyped"
                    :disabled="!parseKeywords(input).length"
                    @error="onError"
                />
                <button type="button" class="btn btn--sm" :aria-expanded="showCandidates ? 'true' : 'false'" @click="toggleCandidates">
                    {{ showCandidates ? __( 'Hide focus keywords', 'statute-seo' ) : __( 'Add from focus keywords', 'statute-seo' ) }}
                </button>
            </div>
        </form>

        <div v-if="showCandidates" class="rank__candidates">
            <p v-if="candidatesLoading" class="dim rank__note">{{ __( 'Loading focus keywords…', 'statute-seo' ) }}</p>
            <p v-else-if="!candidates.length" class="dim rank__note">
                {{ __( 'Every focus keyword of your published content is tracked, or none is set yet.', 'statute-seo' ) }}
            </p>
            <ul v-else class="rank__candidate-list">
                <li v-for="candidate in candidates" :key="candidate.keyword" class="rank__candidate">
                    <span>
                        {{ candidate.keyword }}
                        <span class="dim rank__post">{{ candidate.post_title }}</span>
                    </span>
                    <button
                        type="button"
                        class="btn btn--sm"
                        :disabled="busyKeyword !== ''"
                        @click="trackCandidate(candidate)"
                    >
                        <Icon name="plus" :size="11" />
                        {{ busyKeyword === candidate.keyword ? __( 'Adding…', 'statute-seo' ) : __( 'Track', 'statute-seo' ) }}
                    </button>
                </li>
            </ul>
        </div>

        <p v-if="errorText" class="rank__error" role="alert">{{ errorText }}</p>

        <div v-if="notice" class="rank__notice" role="status">
            <p>{{ noticeText }}</p>
            <button type="button" class="btn btn--sm btn--accent" @click="topUp">
                {{ __( 'Top up credits', 'statute-seo' ) }}
            </button>
        </div>

        <div v-if="!cloudError && showLimitReached" class="rank__notice" role="status">
            <p>{{ limitReached.text }}</p>
            <button type="button" class="btn btn--sm btn--accent" @click="openPlanDialog(limitReached.text)">
                {{ limitReached.button }}
            </button>
        </div>

        <div v-if="cloudError || limitState === 'none'" class="rank__notice" role="status">
            <p>{{ cloudErrorText }}</p>
            <button v-if="planGated" type="button" class="btn btn--sm btn--accent" @click="cloudError && cloudError.code === 'plan_required' ? handleCloudError(cloudError) : openPlanDialog(planGate.text)">
                {{ planGate.button }}
            </button>
            <button v-else-if="cloudError.code === 'not_connected' || cloudError.code === 'site_locked'" type="button" class="btn btn--sm btn--accent" @click="handleCloudError(cloudError)">
                {{ __( 'Connect to Statute Cloud', 'statute-seo' ) }}
            </button>
            <button v-else-if="cloudError.code !== 'not_available'" type="button" class="btn btn--sm" :disabled="loading" @click="load">
                {{ __( 'Try again', 'statute-seo' ) }}
            </button>
        </div>
        <p v-else-if="overview.count && !overview.data_available && !loading" class="rank__notice" role="status">
            {{ __( 'Rank data is not available yet. Statute Cloud checks positions once a day, so the first positions appear after the next daily check.', 'statute-seo' ) }}
        </p>

        <p v-if="loading && !overview.count" class="dim rank__note">{{ __( 'Loading tracked keywords…', 'statute-seo' ) }}</p>
        <p v-else-if="!overview.count" class="dim rank__note">
            {{ __( 'No keywords tracked yet. Add keywords above, or pick from the focus keywords of your content.', 'statute-seo' ) }}
        </p>

        <div v-else class="rank__results">
            <table class="rank__table">
                <thead>
                    <tr>
                        <th scope="col">{{ __( 'Keyword', 'statute-seo' ) }}</th>
                        <th scope="col" class="rank__num">{{ __( 'Position', 'statute-seo' ) }}</th>
                        <th scope="col" class="rank__num">{{ __( 'Change', 'statute-seo' ) }}</th>
                        <th scope="col">{{ __( 'History', 'statute-seo' ) }}</th>
                        <th scope="col"><span class="screen-reader-text">{{ __( 'Actions', 'statute-seo' ) }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in overview.keywords" :key="row.keyword">
                        <td>
                            <div>{{ row.keyword }}</div>
                            <div v-if="row.post_title" class="dim rank__post">{{ row.post_title }}</div>
                            <div v-if="rowLocaleLabel(row, savedLocale, languageTag)" class="dim rank__post">{{ rowLocaleLabel(row, savedLocale, languageTag) }}</div>
                            <a v-if="httpUrl(row.url)" class="rank__url" :href="httpUrl(row.url)" target="_blank" rel="noopener noreferrer">{{ row.url }}</a>
                        </td>
                        <td class="rank__num mono">{{ positionLabel(row.current_position) }}</td>
                        <td class="rank__num"><RankDelta :delta="row.delta" /></td>
                        <td>
                            <Spark v-if="row.history.length > 1" :data="historyPoints(row.history)" :w="120" :h="28" />
                            <span v-else class="dim">—</span>
                        </td>
                        <td class="rank__action">
                            <!-- The server refuses to remove keywords of posts the user may not edit, so the button is not offered. -->
                            <button
                                v-if="row.can_remove"
                                type="button"
                                class="btn btn--sm btn--ghost"
                                :disabled="busyKeyword !== ''"
                                :aria-label="removeLabel(row.keyword)"
                                @click="remove(row.keyword)"
                            >
                                <Icon name="trash" :size="11" />
                                {{ busyKeyword === row.keyword ? __( 'Removing…', 'statute-seo' ) : __( 'Stop tracking', 'statute-seo' ) }}
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>

<script setup>
/**
 * Statute SEO - Rank tracking panel on the AI page.
 *
 * Adds keywords to track on Statute Cloud, typed or picked from the focus
 * keywords of published content, and lists every tracked keyword with its
 * current position, change since the previous check and a history chart.
 * Shows the plan's keyword limit from the cloud context, which covers every
 * site of the account, and the keywords this site tracks, stated apart. A
 * notice with the plan dialog shows once the limit is reached: when this
 * site alone tracks as many keywords as the limit, or when Statute Cloud
 * refused keywords and reported the account at its limit. The plan gate
 * shows when the plan cannot track keywords (limit 0), before any keyword
 * is sent. Going over the limit anyway still opens the upgrade dialog, and
 * a plan below the one rank tracking needs opens the plan dialog before any
 * keyword is sent. The plan gate offers Subscribe or Upgrade the way that
 * dialog does, and reloads the overview once the plan changes. Statute
 * Cloud checks positions once a day, so until the first check the panel
 * says rank data is not available yet. Each daily check costs credits per
 * batch of keywords; the panel shows that price and the daily cost when
 * Statute Cloud reports them, and a notice with a top-up action when the
 * check is limited or paused for lack of credits. Topping up from that
 * notice reloads the overview once the credit balance rises, so the notice
 * clears without a page reload. Keywords are checked in the Google results
 * of the country and language chosen at the top, saved for the site; keywords
 * added before it changed keep theirs and say so. Each load first syncs the
 * list with the keywords Statute Cloud tracks, on the server.
 *
 * @since 1.0.0
 */
import { computed, onMounted, ref } from 'vue'
import { __, _n, sprintf } from '@wordpress/i18n'
import Icon from '@/js/components/ui/Icon.vue'
import Spark from '@/js/components/ui/Spark.vue'
import AiActionButton from '@/js/components/ai/AiActionButton.vue'
import RankDelta from './RankDelta.vue'
import { useCloudContext } from '@/js/cloud/cloudContext'
import { openCreditsDialog } from '@/js/cloud/cloudDialogs'
import { handleCloudError } from '@/js/cloud/handleCloudError'
import { httpUrl } from '@/js/cloud/urls'
import { useRankNoticeReload } from '@/js/cloud/rankNoticeReload'
import { countryOptions } from '@/js/cloud/contentBrief'
import {
    RANK_RANGES,
    accountAtKeywordLimit,
    fetchRankCandidates,
    fetchRankTracking,
    historyPoints,
    isKeywordLimitError,
    keywordLimit,
    keywordLimitReachedCopy,
    keywordLimitState,
    keywordUsageLabel,
    languageOptions,
    parseKeywords,
    rankCheckPrice,
    rankPlanGateCopy,
    rowLocaleLabel,
    saveRankLocale,
    trackKeywords,
    trackingNotice,
    untrackKeyword,
} from '@/js/cloud/rankTracking'

defineProps({
    // Tool definition from the AI page.
    tool: { type: Object, default: null },
})

const cloud = useCloudContext()

// Unique ids, since the panel can show on a page that already has one.
const uid = `statute-seo-rank-${Math.random().toString(36).slice(2, 8)}`
const languageTag = (typeof document !== 'undefined' && document.documentElement.lang) || 'en'
const countries = countryOptions(languageTag)
const languages = languageOptions(languageTag)
// Country and language chosen in the selects, and the saved setting; null until loaded.
const locale = ref(null)
const savedLocale = ref(null)
const savingLocale = ref(false)

const days = ref(RANK_RANGES[0])
const overview = ref({ keywords: [], count: 0, data_available: false, cloud_error: null, tracking: null })
const loading = ref(false)
const input = ref('')
const errorText = ref('')
const busyKeyword = ref('')
const showCandidates = ref(false)
const candidates = ref([])
const candidatesLoading = ref(false)

const cloudError = computed(() => overview.value.cloud_error || null)
const limit = computed(() => keywordLimit(cloud))
const limitState = computed(() => keywordLimitState(overview.value.count, limit.value))
const limitReached = computed(() => keywordLimitReachedCopy(cloud, limit.value))
// Statute Cloud refused keywords and said the account is at its limit across all sites.
const limitRefused = ref(false)
const showLimitReached = computed(() => limitState.value === 'reached' || (limitState.value === 'below' && limitRefused.value))
const planGated = computed(() => (Boolean(cloudError.value) && cloudError.value.code === 'plan_required') || limitState.value === 'none')
const planGate = computed(() => rankPlanGateCopy(cloud))

const cloudErrorText = computed(() => {
    if (planGated.value) return planGate.value.text
    if (!cloudError.value) return ''
    return cloudError.value.message || __( 'Statute Cloud could not load the positions. Try again in a few minutes.', 'statute-seo' )
})

const usageLabel = computed(() => {
    const count = overview.value.count
    if (limitState.value === 'below' || limitState.value === 'reached') {
        return `${keywordUsageLabel(count, limit.value)} ${__( 'Positions are checked once a day.', 'statute-seo' )}`
    }
    /* translators: %d: keywords tracked */
    return sprintf( _n( '%d keyword tracked. Positions are checked once a day.', '%d keywords tracked. Positions are checked once a day.', count, 'statute-seo' ), count )
})

const priceLabel = computed(() => {
    const price = rankCheckPrice(cloud)
    if (!price) return ''
    let rate
    if (price.per_keywords === 1) {
        /* translators: %d: credits per keyword */
        rate = sprintf( _n( 'Rank tracking costs %d credit per keyword per day.', 'Rank tracking costs %d credits per keyword per day.', price.credits, 'statute-seo' ), price.credits )
    } else {
        /* translators: 1: credits per batch, 2: keywords in a batch */
        rate = sprintf( _n( 'Rank tracking costs %1$d credit per %2$d keywords per day.', 'Rank tracking costs %1$d credits per %2$d keywords per day.', price.credits, 'statute-seo' ), price.credits, price.per_keywords )
    }
    const tracking = overview.value.tracking
    if (!tracking || typeof tracking.daily_cost !== 'number' || tracking.daily_cost < 1) return rate
    /* translators: 1: price sentence, 2: credits a day for every keyword tracked on the account */
    return sprintf( _n( '%1$s Your tracked keywords cost %2$d credit a day.', '%1$s Your tracked keywords cost %2$d credits a day.', tracking.daily_cost, 'statute-seo' ), rate, tracking.daily_cost )
})

const notice = computed(() => trackingNotice(overview.value.tracking))

const noticeText = computed(() => {
    if (!notice.value) return ''
    if (notice.value.status === 'paused') {
        return __( 'Rank tracking is paused: your credit balance does not cover a daily check, so positions are not updated. Top up credits to resume tracking.', 'statute-seo' )
    }
    if (notice.value.covered === null) {
        return __( 'Rank tracking is limited: your credit balance does not cover a daily check of every keyword, so only the oldest keywords are checked. Top up credits to check them all.', 'statute-seo' )
    }
    /* translators: %d: keywords the credit balance covers each day */
    return sprintf( _n( 'Rank tracking is limited: your credit balance covers %d keyword a day, so only the oldest keywords are checked. Top up credits to check them all.', 'Rank tracking is limited: your credit balance covers %d keywords a day, so only the oldest keywords are checked. Top up credits to check them all.', notice.value.covered, 'statute-seo' ), notice.value.covered )
})

/**
 * Open the credits dialog to top up.
 *
 * Prefers the live cloud balance as the dialog's snapshot: the overview's
 * balance can be older and lower, which would make the dialog confirm a
 * top-up that has not happened.
 *
 * @returns {void}
 */
function topUp() {
    openCreditsDialog({ code: 'insufficient_credits', credit_balance: typeof cloud.credit_balance === 'number' ? cloud.credit_balance : notice.value.balance })
}

/**
 * Label of a history range.
 *
 * @param {number} range Days.
 * @returns {string} For example "Last 30 days".
 */
function rangeLabel(range) {
    /* translators: %d: days of history */
    return sprintf( __( 'Last %d days', 'statute-seo' ), range )
}

/**
 * Position as shown in the table.
 *
 * @param {number|null} position Position, or null when not ranking or not checked yet.
 * @returns {string}
 */
function positionLabel(position) {
    return typeof position === 'number' ? String(position) : '—'
}

/**
 * Accessible label of a keyword's remove button.
 *
 * @param {string} keyword Keyword.
 * @returns {string}
 */
function removeLabel(keyword) {
    /* translators: %s: keyword */
    return sprintf( __( 'Stop tracking “%s”', 'statute-seo' ), keyword )
}

/**
 * Load the tracked keywords and their positions.
 *
 * @returns {Promise<void>}
 */
async function load() {
    loading.value = true
    errorText.value = ''
    try {
        const loaded = await fetchRankTracking(days.value)
        if (loaded.locale) {
            savedLocale.value = loaded.locale
            locale.value = { ...loaded.locale }
        }
        overview.value = loaded
    } catch (err) {
        errorText.value = (err && err.message) || __( 'Could not load the tracked keywords.', 'statute-seo' )
    } finally {
        loading.value = false
    }
}

/**
 * Save the country and language new keywords are checked for; a refused choice goes back to the saved one.
 *
 * @returns {Promise<void>}
 */
async function saveLocale() {
    savingLocale.value = true
    errorText.value = ''
    try {
        savedLocale.value = await saveRankLocale(locale.value.country, locale.value.language)
    } catch (err) {
        locale.value = { ...savedLocale.value }
        errorText.value = (err && err.message) || __( 'Could not save the country and language.', 'statute-seo' )
    } finally {
        savingLocale.value = false
    }
}

/**
 * Track keywords and show the new overview.
 *
 * @param {string[]} keywords Keywords.
 * @param {number}   postId   Post they are added for, 0 for none.
 * @returns {Promise<void>}
 * @throws {Error} The cloud error, for the caller to route.
 */
async function track(keywords, postId) {
    errorText.value = ''
    overview.value = await trackKeywords(keywords, postId, days.value)
    limitRefused.value = false
    candidates.value = candidates.value.filter((candidate) => !keywords.includes(candidate.keyword))
}

/**
 * Track the typed keywords.
 *
 * @returns {Promise<void>}
 */
async function trackTyped() {
    await track(parseKeywords(input.value), 0)
    input.value = ''
}

/**
 * Track one focus keyword for its post.
 *
 * @param {{keyword: string, post_id: number}} candidate Focus keyword.
 * @returns {Promise<void>}
 */
async function trackCandidate(candidate) {
    busyKeyword.value = candidate.keyword
    try {
        await track([candidate.keyword], candidate.post_id)
    } catch (err) {
        if (!handleCloudError(err)) onError(err)
    } finally {
        busyKeyword.value = ''
    }
}

/**
 * Stop tracking a keyword.
 *
 * @param {string} keyword Keyword.
 * @returns {Promise<void>}
 */
async function remove(keyword) {
    busyKeyword.value = keyword
    errorText.value = ''
    try {
        overview.value = await untrackKeyword(keyword, days.value)
        limitRefused.value = false
    } catch (err) {
        if (!handleCloudError(err)) onError(err)
    } finally {
        busyKeyword.value = ''
    }
}

/**
 * Show the candidates, loading them the first time.
 *
 * @returns {Promise<void>}
 */
async function toggleCandidates() {
    showCandidates.value = !showCandidates.value
    if (!showCandidates.value) return
    candidatesLoading.value = true
    try {
        const found = await fetchRankCandidates()
        candidates.value = Array.isArray(found.candidates) ? found.candidates : []
    } catch (err) {
        errorText.value = (err && err.message) || __( 'Could not load the focus keywords.', 'statute-seo' )
    } finally {
        candidatesLoading.value = false
    }
}

/**
 * Open the plan dialog to subscribe or upgrade, when the plan's keyword limit is reached or 0.
 *
 * @param {string} message Message of the error the dialog opens for.
 * @returns {void}
 */
function openPlanDialog(message) {
    openCreditsDialog({ code: 'plan_required', message, current_plan: cloud.plan || null })
}

/**
 * Show an error the dialogs did not handle; over the keyword limit opens the upgrade dialog.
 *
 * @param {Error} err Error from a request.
 * @returns {void}
 */
function onError(err) {
    errorText.value = (err && err.message) || __( 'Statute Cloud could not update the tracked keywords. Try again.', 'statute-seo' )
    if (!isKeywordLimitError(err)) return
    limitRefused.value = accountAtKeywordLimit(err)
    openPlanDialog(errorText.value)
}

useRankNoticeReload(cloud, notice, planGated, load)

onMounted(load)
</script>

<style scoped>
.rank__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 8px 16px;
    margin-bottom: 12px;
}
.rank__range {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-size: 12px;
    font-weight: 600;
}
.rank__range .input {
    width: auto;
}
.rank__form {
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.rank__label {
    font-size: 12px;
    font-weight: 600;
}
.rank__actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}
.rank__candidates {
    margin-top: 12px;
}
.rank__candidate-list {
    list-style: none;
    margin: 0;
    padding: 0;
    max-height: 260px;
    overflow-y: auto;
}
.rank__candidate {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding: 6px 0;
    border-bottom: 1px solid var(--line, #e4e4e7);
    font-size: 13px;
}
.rank__post,
.rank__url {
    display: block;
    font-size: 11.5px;
    overflow-wrap: anywhere;
}
.rank__note {
    font-size: 12px;
    margin: 10px 0 0;
}
.rank__head .rank__note {
    margin: 0;
}
.rank__head .rank__note + .rank__note {
    margin-top: 2px;
}
.rank__error {
    font-size: 12px;
    margin: 10px 0 0;
    color: var(--red);
}
.rank__notice {
    margin: 12px 0 0;
    padding: 10px 12px;
    border: 1px solid var(--line, #e4e4e7);
    border-radius: 6px;
    font-size: 12.5px;
}
.rank__notice p {
    margin: 0 0 8px;
}
.rank__results {
    overflow-x: auto;
    margin-top: 8px;
}
.rank__table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
}
.rank__table th,
.rank__table td {
    padding: 7px 8px;
    border-bottom: 1px solid var(--line, #e4e4e7);
    text-align: left;
    vertical-align: middle;
}
.rank__table th {
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.04em;
}
.rank__num,
.rank__action {
    text-align: right !important;
    white-space: nowrap;
}
</style>
