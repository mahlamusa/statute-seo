<template>
    <div class="tool-runner">
        <div class="tool-runner__head">
            <button type="button" class="btn btn--ghost btn--sm" @click="$emit('back')">
                {{ __( '← All tools', 'statute-seo' ) }}
            </button>
            <div>
                <h3 class="tool-runner__title">
                    {{ entry.name }}
                    <span v-if="entry.kind === 'custom'" class="pill">{{ __( 'Custom', 'statute-seo' ) }}</span>
                </h3>
                <p v-if="entry.description" class="dim tool-runner__desc">{{ entry.description }}</p>
            </div>
        </div>

        <form class="tool-runner__form" novalidate @submit.prevent>
            <div v-for="field in entry.fields" :key="field.name" class="tool-field">
                <label class="tool-field__label" :for="fieldId(field)">
                    {{ field.label }}<span v-if="field.required" aria-hidden="true"> *</span>
                </label>
                <textarea
                    v-if="field.type === 'textarea'"
                    :id="fieldId(field)"
                    v-model="values[field.name]"
                    class="input"
                    rows="4"
                    :maxlength="field.max_length || undefined"
                    :placeholder="field.placeholder"
                    :required="field.required"
                    :aria-describedby="field.help ? `${fieldId(field)}-help` : undefined"
                    :aria-invalid="problem && problem.field === field.name ? 'true' : 'false'"
                />
                <select
                    v-else-if="field.type === 'select'"
                    :id="fieldId(field)"
                    v-model="values[field.name]"
                    class="select"
                    :required="field.required"
                    :aria-describedby="field.help ? `${fieldId(field)}-help` : undefined"
                    :aria-invalid="problem && problem.field === field.name ? 'true' : 'false'"
                >
                    <option v-if="!field.required" value="">{{ __( 'Any', 'statute-seo' ) }}</option>
                    <option v-for="option in field.options" :key="option.value" :value="option.value">{{ option.label }}</option>
                </select>
                <input
                    v-else
                    :id="fieldId(field)"
                    v-model="values[field.name]"
                    type="text"
                    class="input"
                    :maxlength="field.max_length || undefined"
                    :placeholder="field.placeholder"
                    :required="field.required"
                    :aria-describedby="field.help ? `${fieldId(field)}-help` : undefined"
                    :aria-invalid="problem && problem.field === field.name ? 'true' : 'false'"
                />
                <span v-if="field.help" :id="`${fieldId(field)}-help`" class="dim tool-field__help">{{ field.help }}</span>
            </div>

            <div class="tool-runner__row">
                <label class="tool-field">
                    <span class="tool-field__label">{{ __( 'Quality', 'statute-seo' ) }}</span>
                    <select v-model="tier" class="select">
                        <option value="standard">{{ __( 'Standard (fast)', 'statute-seo' ) }}</option>
                        <option value="premium">{{ __( 'Premium (best quality)', 'statute-seo' ) }}</option>
                    </select>
                </label>
                <label class="tool-field">
                    <!-- translators: 1: fewest words, 2: most words -->
                    <span class="tool-field__label">{{ sprintf( __( 'Most words (%1$d to %2$d)', 'statute-seo' ), entry.minWords, maxAllowed ) }}</span>
                    <input v-model.number="maxWords" type="number" class="input" :min="entry.minWords" :max="maxAllowed" step="10" />
                </label>
                <VoicePicker v-model="voiceId" />
            </div>

            <CreditEstimate :tier="tier" :max-words="maxWords || entry.defaultWords" :input-words="inputWords" />

            <div class="row tool-runner__buttons">
                <AiActionButton
                    :label="__( 'Write', 'statute-seo' )"
                    :busy-label="__( 'Writing…', 'statute-seo' )"
                    icon="wand"
                    :action="tier === 'premium' ? 'write.premium' : ''"
                    :cost="estimate ? estimate.max : null"
                    :run="onWrite"
                    @error="onError"
                />
                <button v-if="writing || state.status === 'background'" type="button" class="btn" @click="run.stop()">
                    {{ __( 'Stop', 'statute-seo' ) }}
                </button>
            </div>
            <p v-if="message" class="dim tool-runner__message" role="alert">{{ message }}</p>
            <div v-if="state.canRunInBackground" class="tool-runner__message">
                <p class="dim">{{ __( 'The live stream did not work. You can run this in the background instead; the result will be in your history.', 'statute-seo' ) }}</p>
                <button type="button" class="btn btn--sm" @click="run.runInBackground()">{{ __( 'Run in the background', 'statute-seo' ) }}</button>
            </div>
            <p v-if="state.status === 'background'" class="dim tool-runner__message" role="status">
                {{ __( 'Writing in the background. This can take a minute.', 'statute-seo' ) }}
            </p>
        </form>

        <section v-if="showResult" class="tool-result" :aria-label="__( 'Result', 'statute-seo' )">
            <header class="tool-result__head">
                <span class="eyebrow">{{ tierLabel }}</span>
                <span v-if="creditsLabel" class="dim tool-result__meta">{{ creditsLabel }}</span>
            </header>
            <div class="tool-result__text" :aria-hidden="writing ? 'true' : 'false'">{{ state.text }}<span v-if="writing" class="tool-result__caret" /></div>
            <div class="tool-result__live" role="status" aria-live="polite" aria-atomic="false">{{ announcement }}</div>
            <div class="row tool-result__actions">
                <button type="button" class="btn btn--sm" :disabled="!canUse" @click="copy">
                    {{ copied ? __( 'Copied', 'statute-seo' ) : __( 'Copy', 'statute-seo' ) }}
                </button>
                <button v-if="canInsert" type="button" class="btn btn--accent btn--sm" :disabled="!canUse" @click="insert">
                    {{ __( 'Insert at cursor', 'statute-seo' ) }}
                </button>
                <button v-if="useAsMeta && entry.id === 'meta_description'" type="button" class="btn btn--sm" :disabled="!canUse" @click="setMeta">
                    {{ __( 'Use as meta description', 'statute-seo' ) }}
                </button>
                <button type="button" class="btn btn--sm" :disabled="writing" @click="run.tryAgain()">{{ __( 'Try again', 'statute-seo' ) }}</button>
                <button type="button" class="btn btn--sm" :disabled="!canUse" @click="refine('longer')">{{ __( 'Make longer', 'statute-seo' ) }}</button>
                <button type="button" class="btn btn--sm" :disabled="!canUse" @click="refine('shorter')">{{ __( 'Make shorter', 'statute-seo' ) }}</button>
            </div>
            <p v-if="state.historyId" class="dim tool-result__saved" role="status">{{ __( 'Saved to your history.', 'statute-seo' ) }}</p>
            <p v-else-if="state.saveError" class="dim tool-result__saved" role="status">{{ __( 'The text was written, but it could not be saved to your history.', 'statute-seo' ) }}</p>
        </section>
    </div>
</template>

<script setup>
/**
 * Statute SEO - Run one writing tool or custom template.
 *
 * The tool's form (built from its field definitions, prefilled with the
 * product facts on a product), quality, length and voice, the estimated
 * credits, and the result as it streams. The result has Copy, Insert at
 * cursor (when an editor is open), Use as meta description (for the Meta
 * description tool, where the screen has one), Try again, Make longer and
 * Make shorter;
 * every run is saved to the history on its own. Screen readers hear one
 * announcement per finished sentence.
 *
 * @since 1.0.0
 */
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { __, _n, sprintf } from '@wordpress/i18n'
import AiActionButton from '@/js/components/ai/AiActionButton.vue'
import CreditEstimate from './CreditEstimate.vue'
import VoicePicker from './VoicePicker.vue'
import { useCloudContext } from '@/js/cloud/cloudContext'
import { estimateFromContext } from '../estimate'
import { pickEditorAdapter } from '../pickEditorAdapter'
import { applyPreviewAction, createSentenceAnnouncer } from '../previewState'
import { firstProblem, initialValues, inputWordsOf, MAX_RUN_WORDS, refineRequest, toolRunRequest } from '../toolLibrary'
import { useWritingRun } from '../useWritingRun'

const props = defineProps({
    // Library entry, from `buildLibrary()`.
    entry: { type: Object, required: true },
    // Product facts that prefill the form, or null.
    facts: { type: Object, default: null },
    // Post the runs are for; 0 for none.
    postId: { type: Number, default: 0 },
    // Whether an editor is open to insert into.
    canInsert: { type: Boolean, default: false },
    // Sets the post's meta description, when the screen has one to set; the Meta description tool then offers it.
    useAsMeta: { type: Function, default: null },
})

const emit = defineEmits(['back', 'saved'])

const cloud = useCloudContext()
const run = useWritingRun()
const state = run.state

const values = reactive(initialValues(props.entry, props.facts))
const tier = ref(props.entry.tier || 'standard')
const voiceId = ref(props.entry.voiceId || '')
const maxWords = ref(props.entry.defaultWords)
const message = ref('')
const problem = ref(null)
const copied = ref(false)
const announcement = ref('')
let announcer = createSentenceAnnouncer()

const maxAllowed = computed(() => Math.min(props.entry.maxWords || MAX_RUN_WORDS, MAX_RUN_WORDS))
const inputWords = computed(() => inputWordsOf(values))
const estimate = computed(() => estimateFromContext(cloud, { tier: tier.value, maxWords: maxWords.value || props.entry.defaultWords, inputWords: inputWords.value }))
const writing = computed(() => state.status === 'preparing' || state.status === 'streaming')
const showResult = computed(() => state.text !== '' || writing.value)
const canUse = computed(() => !writing.value && state.text.trim() !== '')
const tierLabel = computed(() => ((state.tier || tier.value) === 'premium' ? __( 'Premium', 'statute-seo' ) : __( 'Standard', 'statute-seo' )))
const creditsLabel = computed(() => {
    if (state.status === 'done') {
        /* translators: %d: credits the run cost */
        return sprintf( _n( '%d credit used', '%d credits used', state.credits, 'statute-seo' ), state.credits )
    }
    /* translators: 1: fewest credits, 2: most credits */
    return estimate.value ? sprintf( __( 'About %1$d to %2$d credits', 'statute-seo' ), estimate.value.min, estimate.value.max ) : ''
})

const PROBLEMS = {
    /* translators: %s: form field label */
    required: __( 'Fill in %s.', 'statute-seo' ),
    /* translators: %s: form field label */
    too_long: __( '%s is too long.', 'statute-seo' ),
    /* translators: %s: form field label */
    not_an_option: __( 'Choose one of the options for %s.', 'statute-seo' ),
}

// Announce each finished sentence, and the last unfinished one when the stream ends.
watch(
    () => state.text,
    (text) => {
        if (text === '') announcer = createSentenceAnnouncer()
        announcement.value = text === '' ? '' : announcer.next(text).join(' ') || announcement.value
    },
)
watch(writing, (now, was) => {
    if (was && !now) announcement.value = announcer.rest(state.text) || announcement.value
})

// Show why a run failed. A connect, credits or plan problem opened its dialog and has no message of its own.
watch(
    () => state.error,
    (error) => {
        if (error) message.value = error.message || __( 'The AI could not finish writing. Try again.', 'statute-seo' )
    },
)

// Tell the page when a run was saved to the history, so a history list can reload.
watch(
    () => state.historyId,
    (id) => {
        if (id) emit('saved', id)
    },
)

// Leaving the tool ends the run, so text is not written and paid for out of sight.
onBeforeUnmount(() => run.stop())

// Unique per runner, so two runners on a page never share field IDs.
const idPrefix = `statute-tool-${Math.random().toString(36).slice(2, 8)}`

/**
 * The element ID of a form field.
 *
 * @since 1.0.0
 *
 * @param {Object} field Field definition.
 * @returns {string} ID.
 */
function fieldId(field) {
    return `${idPrefix}-${field.name}`
}

/**
 * Check the form and start the run.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>} Resolves when the run has ended.
 */
async function onWrite() {
    message.value = ''
    problem.value = firstProblem(props.entry, values)
    if (problem.value) {
        const field = props.entry.fields.find((item) => item.name === problem.value.field)
        message.value = sprintf(PROBLEMS[problem.value.problem], field ? field.label : problem.value.field)
        return
    }
    await run.start(toolRunRequest(props.entry, { values, tier: tier.value, maxWords: maxWords.value, voiceId: voiceId.value, postId: props.postId }))
}

/**
 * Rewrite the result longer or shorter.
 *
 * @since 1.0.0
 *
 * @param {string} direction `longer` or `shorter`.
 * @returns {Promise<void>} Resolves when the run has ended.
 */
async function refine(direction) {
    message.value = ''
    const previous = toolRunRequest(props.entry, { values, tier: tier.value, maxWords: maxWords.value, voiceId: voiceId.value, postId: props.postId })
    await run.start(refineRequest(previous, state.text, direction))
}

/**
 * Show an error the dialogs did not handle.
 *
 * @since 1.0.0
 *
 * @param {Error} error Error.
 * @returns {void}
 */
function onError(error) {
    message.value = (error && error.message) || __( 'Something went wrong. Try again.', 'statute-seo' )
}

/**
 * Put the result into the editor after the cursor.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function insert() {
    message.value = ''
    try {
        if (!applyPreviewAction('insert', { adapter: pickEditorAdapter(), text: state.text })) {
            message.value = __( 'There is no editor open to put the text into. Copy it instead.', 'statute-seo' )
        }
    } catch (error) {
        message.value = __( 'The text could not be added to the editor. Copy it instead.', 'statute-seo' )
    }
}

/**
 * Make the result the post's meta description.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function setMeta() {
    props.useAsMeta(state.text.replace(/\s+/g, ' ').trim().replace(/^["“]|["”]$/g, ''))
    message.value = __( 'Set as the meta description. Save the SEO settings to keep it.', 'statute-seo' )
}

/**
 * Copy the result.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function copy() {
    try {
        await navigator.clipboard.writeText(state.text)
        copied.value = true
        setTimeout(() => { copied.value = false }, 1500)
    } catch (error) {
        message.value = __( 'Could not copy the text.', 'statute-seo' )
    }
}
</script>

<style scoped>
.tool-runner__head {
    display: flex;
    flex-direction: column;
    gap: 8px;
    margin-bottom: 12px;
}
.tool-runner__head .btn {
    align-self: flex-start;
}
.tool-runner__title {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 0;
    font-size: 15px;
}
.tool-runner__desc {
    margin: 4px 0 0;
    font-size: 12.5px;
}
.tool-field {
    display: flex;
    flex-direction: column;
    gap: 4px;
    margin-bottom: 10px;
    font-size: 12.5px;
    min-width: 0;
}
.tool-field__help {
    font-size: 11.5px;
}
.tool-runner__row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 10px;
}
.tool-runner__buttons,
.tool-result__actions {
    gap: 8px;
    flex-wrap: wrap;
    margin-top: 12px;
}
.tool-runner__message {
    font-size: 12.5px;
    margin: 8px 0 0;
}
.tool-result {
    margin-top: 16px;
    border: 1px solid var(--border, #d0d5dd);
    border-radius: 8px;
    padding: 12px;
}
.tool-result__head {
    display: flex;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 8px;
}
.tool-result__meta,
.tool-result__saved {
    font-size: 12px;
}
.tool-result__text {
    white-space: pre-wrap;
    overflow-wrap: anywhere;
    max-height: 360px;
    overflow-y: auto;
    font-size: 13.5px;
    line-height: 1.55;
}
.tool-result__caret {
    display: inline-block;
    width: 6px;
    height: 1em;
    margin-left: 2px;
    vertical-align: text-bottom;
    background: currentColor;
}
.tool-result__live {
    position: absolute;
    width: 1px;
    height: 1px;
    overflow: hidden;
    clip: rect(0 0 0 0);
    white-space: nowrap;
}
</style>
