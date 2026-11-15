<template>
    <div class="ilinks">
        <div class="ilinks__actions">
            <AiActionButton
                :label="suggestions.length ? __( 'Suggest again', 'statute-seo' ) : __( 'Suggest links', 'statute-seo' )"
                :busy-label="__( 'Finding links…', 'statute-seo' )"
                action="internal_links"
                icon="link"
                :loading="job.polling.value || requesting"
                :disabled="!postId || saveFirst.state.saving"
                small
                :run="suggest"
                @error="onRequestError"
            />
        </div>

        <div aria-live="polite">
            <p v-if="job.polling.value" class="dim ilinks__note">
                {{ __( 'Statute Cloud is reading your post and your published posts. Suggestions show up here in a moment.', 'statute-seo' ) }}
            </p>
            <p v-if="notice" class="ilinks__note">{{ notice }}</p>
        </div>
        <BusyProgress v-if="job.polling.value || requesting" :name="__( 'Finding links…', 'statute-seo' )" />
        <SaveFirstPrompt
            :action="saveFirst.state.action"
            :saving="saveFirst.state.saving"
            :error="saveFirst.state.error"
            :message="__( 'Save your changes first; links are suggested for and added to the saved post.', 'statute-seo' )"
            :manual-message="__( 'Save your changes first; links are suggested for and added to the saved post. Click Update to save the post, then try again.', 'statute-seo' )"
            @save="saveFirst.saveAndContinue"
        />
        <p v-if="error" class="ilinks__error" role="alert">{{ error }}</p>

        <ul v-if="suggestions.length" class="ilinks__list">
            <li v-for="item in suggestions" :key="item.target_post_id" class="ilinks__row">
                <div class="ilinks__main">
                    <div class="ilinks__anchor">“{{ item.anchor_text }}”</div>
                    <div class="ilinks__target">
                        <Icon name="arrow-right" :size="11" />
                        <a :href="item.target_url" target="_blank" rel="noopener noreferrer">{{ item.target_title || item.target_url }}</a>
                    </div>
                    <div v-if="item.context_excerpt" class="dim ilinks__excerpt">{{ item.context_excerpt }}</div>
                    <div class="ilinks__meta">
                        <DotPill :tone="IMPACT_TONES[item.impact] || 'neutral'">{{ impactLabel(item.impact) }}</DotPill>
                        <span v-if="confidenceLabel(item)" class="dim mono">{{ confidenceLabel(item) }}</span>
                    </div>
                    <p v-if="rowErrors[item.target_post_id]" class="ilinks__error" role="alert">{{ rowErrors[item.target_post_id] }}</p>
                </div>
                <div class="ilinks__buttons">
                    <button
                        type="button"
                        class="btn btn--sm btn--accent"
                        :disabled="busyId !== 0 || saveFirst.state.saving"
                        @click="insert(item)"
                    >
                        <Icon :name="busyId === item.target_post_id ? 'refresh' : 'check'" :size="12" />
                        {{ __( 'Insert', 'statute-seo' ) }}
                    </button>
                    <button
                        type="button"
                        class="btn btn--sm btn--ghost"
                        :disabled="busyId !== 0 || saveFirst.state.saving"
                        @click="dismiss(item)"
                    >
                        <Icon name="x" :size="12" />
                        {{ __( 'Dismiss', 'statute-seo' ) }}
                    </button>
                </div>
            </li>
        </ul>
        <p v-else-if="loaded && !job.polling.value && !error && !notice" class="dim ilinks__note">
            {{ __( 'Nothing is added to your post until you insert a suggestion.', 'statute-seo' ) }}
        </p>

        <template v-if="inserted.length">
            <h4 class="ilinks__heading">{{ __( 'Inserted links', 'statute-seo' ) }}</h4>
            <ul class="ilinks__list">
                <li v-for="item in inserted" :key="item.target_post_id" class="ilinks__row">
                    <div class="ilinks__main">
                        <div class="ilinks__anchor">“{{ item.anchor_text }}”</div>
                        <div class="ilinks__target">
                            <Icon name="arrow-right" :size="11" />
                            <a :href="item.url" target="_blank" rel="noopener noreferrer">{{ item.target_title || item.url }}</a>
                        </div>
                        <p v-if="rowErrors[item.target_post_id]" class="ilinks__error" role="alert">{{ rowErrors[item.target_post_id] }}</p>
                    </div>
                    <div class="ilinks__buttons">
                        <button
                            type="button"
                            class="btn btn--sm btn--ghost"
                            :disabled="busyId !== 0 || saveFirst.state.saving"
                            @click="undo(item)"
                        >
                            <Icon :name="busyId === item.target_post_id ? 'refresh' : 'x'" :size="12" />
                            {{ __( 'Undo', 'statute-seo' ) }}
                        </button>
                    </div>
                </li>
            </ul>
        </template>
    </div>
</template>

<script setup>
/**
 * Statute SEO - Internal link suggestions the user approves.
 *
 * Asks Statute Cloud for links from a post to the site's own published posts
 * and lists them with the anchor phrase, target post and confidence. Nothing
 * changes in the post until the user clicks Insert on a suggestion; Dismiss
 * drops it. Each inserted link is listed with Undo, which removes exactly
 * that link while it is still in the post as inserted. Suggestions are
 * read from the saved post and Insert and Undo write into it, so unsaved
 * post editor edits are saved first. Shown in
 * the editor drawer Links tab and in the internal link suggestions tool on
 * the AI page. Needs ConnectDialog and CreditsDialog mounted in the app.
 * While suggestions are on their way, a progress bar shows the time it
 * has taken.
 *
 * @since 1.0.0
 */
import { reactive, ref, watch, onBeforeUnmount, onMounted } from 'vue'
import { __, sprintf } from '@wordpress/i18n'
import AiActionButton from '@/js/components/ai/AiActionButton.vue'
import BusyProgress from '@/js/components/ui/BusyProgress.vue'
import DotPill from '@/js/components/ui/DotPill.vue'
import Icon from '@/js/components/ui/Icon.vue'
import SaveFirstPrompt from '@/js/seo-drawer/components/SaveFirstPrompt.vue'
import { useSaveFirst } from '@/js/seo-drawer/useSaveFirst'
import { useJobResult } from '@/js/composables/useJobResult'
import { handleCloudError } from '@/js/cloud/handleCloudError'
import { refreshCloudContext } from '@/js/cloud/cloudContext'
import { runHeldAction } from '@/js/cloud/runHeldAction'
import {
    confidencePercent,
    dismissSuggestion,
    fetchSuggestions,
    insertSuggestion,
    isNotAvailable,
    requestSuggestions,
    undoInsertedLink,
    withoutTarget,
} from './api'

const props = defineProps({
    // Post to suggest links for.
    postId: { type: Number, required: true },
    // Skip the save-first prompt: the article wizard saves the draft itself before links, and the classic editor would still report the change it saved over REST.
    saved: { type: Boolean, default: false },
})

// `changed` after Insert or Undo changed the saved post; `requested` when a new, paid suggestions job was queued;
// `busy` with true while suggestions are on their way or a row action (Insert, Undo, Dismiss) runs, and false when that ends or the panel closes.
const emit = defineEmits(['changed', 'requested', 'busy'])

const IMPACT_TONES = { high: 'green', medium: 'blue', low: 'neutral' }

const suggestions = ref([])
// Inserted links that can still be undone.
const inserted = ref([])
const error = ref('')
const notice = ref('')
const loaded = ref(false)
const busyId = ref(0)
// Whether a suggestions request runs; also covers one held behind the save prompt, which runs outside the AI button.
const requesting = ref(false)
const rowErrors = reactive({})
const saveFirst = useSaveFirst()

/**
 * Whether an action may run now, asking to save the post first unless it is known to be saved.
 *
 * @since 1.0.0
 *
 * @param {function} resume Runs the action after the save.
 * @returns {boolean} True when the action may run now.
 */
function guarded(resume) {
    return props.saved || saveFirst.guard(props.postId, resume)
}

// About three minutes of polling; a failed job reports itself sooner.
const job = useJobResult({
    fetchStatus: (hash) => fetchSuggestions(props.postId, hash),
    maxAttempts: 36,
})

/**
 * Readable impact.
 *
 * @param {string} impact high, medium or low.
 * @returns {string} Label.
 */
function impactLabel(impact) {
    if (impact === 'high') return __( 'High impact', 'statute-seo' )
    if (impact === 'low') return __( 'Low impact', 'statute-seo' )
    return __( 'Medium impact', 'statute-seo' )
}

/**
 * Readable confidence.
 *
 * @param {Object} item Suggestion.
 * @returns {string} For example "80% confidence", or empty when unknown.
 */
function confidenceLabel(item) {
    const percent = confidencePercent(item.confidence)
    /* translators: %d: how confident Statute Cloud is in the suggestion, as a percentage */
    return percent === null ? '' : sprintf( __( '%d%% confidence', 'statute-seo' ), percent )
}

/**
 * Show a status from the server.
 *
 * @param {Object} status Status with suggestions.
 * @returns {void}
 */
function show(status) {
    suggestions.value = (status && Array.isArray(status.suggestions)) ? status.suggestions : []
    if (status && Array.isArray(status.inserted)) inserted.value = status.inserted
    if (status && status.status === 'completed' && !suggestions.value.length) {
        notice.value = __( 'No new link suggestions for this post.', 'statute-seo' )
    }
}

/**
 * Ask for suggestions, once the post editor's edits are saved; run by the AI button.
 *
 * Suggestions are read from the saved post, so unsaved block editor edits
 * wait behind the save prompt instead of being left out of a paid request;
 * unsaved classic editor edits ask the user to click Update.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 * @throws {Error} When the request fails; the AI button handles it.
 */
async function suggest() {
    error.value = ''
    notice.value = ''
    if (!guarded(() => runHeldAction(requestAndShow, onRequestError))) return
    await requestAndShow()
}

/**
 * Ask for suggestions and show them, or poll a job that is still running.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 * @throws {Error} When the request fails.
 */
async function requestAndShow() {
    requesting.value = true
    try {
        const status = await requestSuggestions(props.postId, suggestions.value.length > 0)
        if (status.status === 'pending') {
            emit('requested')
            job.start(status.hash)
            return
        }
        show(status)
    } finally {
        requesting.value = false
    }
}

/**
 * Show a request error the AI button did not turn into a dialog.
 *
 * @param {*} err Error.
 * @returns {void}
 */
function onRequestError(err) {
    error.value = isNotAvailable(err)
        ? __( 'Internal link suggestions are not available yet.', 'statute-seo' )
        : (err && err.message) || __( 'Could not get link suggestions.', 'statute-seo' )
}

/**
 * Add one suggestion to the post, once the post editor's edits are saved.
 *
 * The link is written into the saved post, so unsaved block editor edits
 * wait behind the save prompt instead of being lost on the reload after
 * the insert; unsaved classic editor edits ask the user to click Update.
 *
 * @since 1.0.0
 *
 * @param {Object} item Suggestion.
 * @returns {Promise<void>}
 */
async function insert(item) {
    if (busyId.value) return
    if (!guarded(() => insert(item))) return
    busyId.value = item.target_post_id
    delete rowErrors[item.target_post_id]
    try {
        const result = await insertSuggestion(props.postId, item.target_post_id)
        suggestions.value = withoutTarget(suggestions.value, item.target_post_id)
        inserted.value = [
            ...withoutTarget(inserted.value, item.target_post_id),
            { target_post_id: item.target_post_id, url: result.url, anchor_text: result.anchor_text, target_title: item.target_title },
        ]
        /* translators: 1: anchor text, 2: title of the linked post */
        notice.value = sprintf( __( 'Linked “%1$s” to %2$s.', 'statute-seo' ), item.anchor_text, item.target_title || result.url )
        emit('changed')
    } catch (err) {
        if (!handleCloudError(err)) {
            rowErrors[item.target_post_id] = (err && err.message) || __( 'The link could not be added.', 'statute-seo' )
        }
    } finally {
        busyId.value = 0
    }
}

/**
 * Remove one inserted link from the post again, once the post editor's edits are saved.
 *
 * The server removes only that link, and only while the post still holds it
 * exactly as inserted; otherwise it explains why nothing changed.
 *
 * @since 1.0.0
 *
 * @param {Object} item Inserted link.
 * @returns {Promise<void>}
 */
async function undo(item) {
    if (busyId.value) return
    if (!guarded(() => undo(item))) return
    busyId.value = item.target_post_id
    delete rowErrors[item.target_post_id]
    try {
        await undoInsertedLink(props.postId, item.target_post_id)
        inserted.value = withoutTarget(inserted.value, item.target_post_id)
        /* translators: %s: anchor text */
        notice.value = sprintf( __( 'Removed the link from “%s”.', 'statute-seo' ), item.anchor_text )
        emit('changed')
    } catch (err) {
        rowErrors[item.target_post_id] = (err && err.message) || __( 'The link could not be removed.', 'statute-seo' )
    } finally {
        busyId.value = 0
    }
}

/**
 * Drop one suggestion; the post is not changed.
 *
 * @param {Object} item Suggestion.
 * @returns {Promise<void>}
 */
async function dismiss(item) {
    if (busyId.value) return
    busyId.value = item.target_post_id
    delete rowErrors[item.target_post_id]
    try {
        await dismissSuggestion(props.postId, item.target_post_id)
        suggestions.value = withoutTarget(suggestions.value, item.target_post_id)
    } catch (err) {
        rowErrors[item.target_post_id] = (err && err.message) || __( 'The suggestion could not be dismissed.', 'statute-seo' )
    } finally {
        busyId.value = 0
    }
}

/**
 * Load the suggestions already stored for the post, or resume a job that still runs.
 *
 * @returns {Promise<void>}
 */
async function load() {
    job.stop()
    saveFirst.reset()
    suggestions.value = []
    inserted.value = []
    error.value = ''
    notice.value = ''
    loaded.value = false
    if (!props.postId) return
    try {
        const postId = props.postId
        const status = await fetchSuggestions(postId)
        if (postId !== props.postId) return
        suggestions.value = Array.isArray(status.suggestions) ? status.suggestions : []
        inserted.value = Array.isArray(status.inserted) ? status.inserted : []
        if (status.status === 'pending') {
            job.start(status.hash)
        }
    } catch (err) {
        // Nothing stored yet is not an error; a refused post is.
        if (err && err.status === 403) {
            error.value = __( 'You are not allowed to edit this post.', 'statute-seo' )
        }
    } finally {
        loaded.value = true
    }
}

watch(() => busyId.value !== 0 || requesting.value || job.polling.value, (working) => emit('busy', working))

watch(job.status, (status) => {
    if (status === 'completed') {
        show(job.result.value)
    } else if (status === 'failed') {
        error.value = job.error.value || __( 'Statute Cloud could not suggest internal links for this post.', 'statute-seo' )
    } else if (status === 'timeout') {
        error.value = __( 'Suggestions are taking longer than expected. Try again in a minute.', 'statute-seo' )
    }
    // The run spent credits, or a failed one may have been refunded; show the balance as it is now.
    if (status === 'completed' || status === 'failed') refreshCloudContext(true)
})

watch(() => props.postId, load)
onMounted(load)
onBeforeUnmount(() => emit('busy', false))
</script>

<style scoped>
.ilinks__actions {
    display: flex;
    gap: 8px;
}
.ilinks__note,
.ilinks__error {
    margin: 10px 0 0;
    font-size: 12.5px;
    line-height: 1.5;
}
.ilinks__error {
    color: var(--red, #b42318);
}
.ilinks__heading {
    margin: 16px 0 0;
    font-size: 12px;
    font-weight: 600;
}
.ilinks__list {
    list-style: none;
    margin: 12px 0 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 10px;
}
.ilinks__row {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    padding: 10px;
    border: 1px solid rgba(0, 0, 0, 0.08);
    border-radius: 6px;
}
.ilinks__main {
    flex: 1;
    min-width: 0;
}
.ilinks__anchor {
    font-weight: 600;
    font-size: 13px;
}
.ilinks__target {
    display: flex;
    align-items: center;
    gap: 6px;
    margin-top: 4px;
    font-size: 12.5px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.ilinks__excerpt {
    margin-top: 6px;
    font-size: 12px;
    line-height: 1.5;
}
.ilinks__meta {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 6px;
    font-size: 11px;
}
.ilinks__buttons {
    display: flex;
    flex-direction: column;
    gap: 6px;
}
</style>
