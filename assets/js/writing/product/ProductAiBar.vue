<template>
    <div class="statute-product-ai" role="group" :aria-label="groupLabel">
        <div class="statute-product-ai__bar">
            <span class="statute-product-ai__title">{{ __( 'Content AI', 'statute-seo' ) }}</span>
            <button type="button" class="button button-small" :disabled="busy" @click="start('write')">{{ __( 'Write', 'statute-seo' ) }}</button>
            <button type="button" class="button button-small" :disabled="busy" @click="start('improve')">{{ __( 'Improve', 'statute-seo' ) }}</button>
            <button type="button" class="button button-small" :disabled="busy" @click="start('shorten')">{{ __( 'Shorten', 'statute-seo' ) }}</button>
            <label class="statute-product-ai__tier">
                <span class="screen-reader-text">{{ __( 'Quality', 'statute-seo' ) }}</span>
                <select v-model="tier" :disabled="busy">
                    <option value="standard">{{ __( 'Standard', 'statute-seo' ) }}</option>
                    <option value="premium">{{ __( 'Premium', 'statute-seo' ) }}</option>
                </select>
            </label>
            <button v-if="busy" type="button" class="button-link" @click="run.stop()">{{ __( 'Stop', 'statute-seo' ) }}</button>
        </div>

        <p v-if="message" class="statute-product-ai__message" role="alert">{{ message }}</p>
        <div v-if="state.canRunInBackground" class="statute-product-ai__message">
            {{ __( 'The live stream did not work. You can run this in the background instead; the result will be in your history.', 'statute-seo' ) }}
            <button type="button" class="button button-small" @click="run.runInBackground()">{{ __( 'Run in the background', 'statute-seo' ) }}</button>
        </div>
        <p v-if="state.status === 'background'" class="statute-product-ai__message" role="status">
            {{ __( 'Writing in the background. This can take a minute.', 'statute-seo' ) }}
        </p>

        <PreviewPopover
            v-if="showPreview"
            :text="state.text"
            :streaming="busy"
            :tier="state.tier || tier"
            :estimate="estimate"
            :credits="state.status === 'done' ? state.credits : null"
            @replace="apply('replace')"
            @insert-below="apply('insert')"
            @try-again="run.tryAgain()"
            @discard="discard"
        />
    </div>
</template>

<script setup>
/**
 * Statute SEO - Content AI buttons above a product description editor.
 *
 * Write, Improve and Shorten for the description or the short description.
 * The text streams into a preview; Replace swaps the whole field for it and
 * Insert below adds it at the end, each one undo step, and nothing changes
 * before that. Pros and cons and feature lists go in as real lists.
 *
 * @since 1.0.0
 */
import { computed, ref, watch } from 'vue'
import { __ } from '@wordpress/i18n'
import PreviewPopover from '../components/PreviewPopover.vue'
import { useCloudContext } from '@/js/cloud/cloudContext'
import { initialRunState } from '../createWritingRun'
import { estimateFromContext } from '../estimate'
import { applyPreviewAction } from '../previewState'
import { useWritingRun } from '../useWritingRun'
import { productRunRequest } from './productRuns'

const props = defineProps({
    // `description` or `short_description`.
    field: { type: String, required: true },
    // The field as a target: `getText()`, `replaceAll(html)`, `append(html)`.
    target: { type: Object, required: true },
    // Returns a promise of `{ facts, library }`: the product facts (with the current name and field texts) and the flattened library entries.
    load: { type: Function, required: true },
    // Product ID.
    postId: { type: Number, required: true },
})

const cloud = useCloudContext()
const run = useWritingRun()
const state = run.state
const tier = ref('standard')
const message = ref('')
const request = ref(null)

const groupLabel = computed(() => (props.field === 'description' ? __( 'Content AI for the product description', 'statute-seo' ) : __( 'Content AI for the product short description', 'statute-seo' )))
const busy = computed(() => state.status === 'preparing' || state.status === 'streaming')
const showPreview = computed(() => state.text !== '' || busy.value)
const estimate = computed(() => (request.value ? estimateFromContext(cloud, { tier: request.value.tier, maxWords: request.value.max_words, inputWords: 0 }) : null))

// Show why a run failed. A connect, credits or plan problem opened its dialog and has no message of its own.
watch(
    () => state.error,
    (error) => {
        if (error) message.value = error.message || __( 'The AI could not finish writing. Try again.', 'statute-seo' )
    },
)

/**
 * Start a button's run.
 *
 * @since 1.0.0
 *
 * @param {string} button `write`, `improve` or `shorten`.
 * @returns {Promise<void>} Resolves when the run has ended.
 */
async function start(button) {
    message.value = ''
    let loaded
    try {
        loaded = await props.load()
    } catch (error) {
        message.value = __( 'The product details could not be loaded. Reload the page and try again.', 'statute-seo' )
        return
    }
    const text = props.target.getText()
    const next = productRunRequest({ button, field: props.field, facts: loaded.facts, text, library: loaded.library, tier: tier.value, postId: props.postId })
    if (!next) {
        message.value = __( 'There is no text to work on yet. Write some first, or use Write.', 'statute-seo' )
        return
    }
    request.value = next
    await run.start(next)
}

/**
 * Put the text into the field.
 *
 * @since 1.0.0
 *
 * @param {string} action `replace` swaps the whole field, `insert` adds to its end.
 * @returns {void}
 */
function apply(action) {
    message.value = ''
    const adapter = { replaceSelection: (html) => props.target.replaceAll(html), insertBelow: (html) => props.target.append(html) }
    try {
        applyPreviewAction(action, { adapter, text: state.text })
        discard()
    } catch (error) {
        message.value = __( 'The text could not be added to the editor. Copy it from the preview instead.', 'statute-seo' )
    }
}

/**
 * Close the preview.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function discard() {
    run.stop()
    Object.assign(state, initialRunState())
}
</script>

<style scoped>
.statute-product-ai {
    margin: 8px 0;
}
.statute-product-ai__bar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
}
.statute-product-ai__title {
    font-weight: 600;
    margin-right: 4px;
}
.statute-product-ai__message {
    margin: 6px 0;
}
.statute-product-ai :deep(.preview-popover) {
    margin-top: 8px;
    max-width: 760px;
}
/* The preview's buttons use the design system classes, which do not load on this core screen: look like WordPress buttons. */
.statute-product-ai :deep(.btn) {
    min-height: 30px;
    padding: 0 10px;
    border: 1px solid #2271b1;
    border-radius: 3px;
    background: #f6f7f7;
    color: #2271b1;
    font-size: 13px;
    cursor: pointer;
}
.statute-product-ai :deep(.btn--accent) {
    background: #2271b1;
    color: #fff;
}
.statute-product-ai :deep(.btn--ghost) {
    border-color: transparent;
    background: transparent;
}
.statute-product-ai :deep(.btn:disabled) {
    opacity: 0.6;
    cursor: default;
}
.statute-product-ai :deep(.dim) {
    color: #646970;
}
.statute-product-ai :deep(.eyebrow) {
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: #646970;
}
</style>
