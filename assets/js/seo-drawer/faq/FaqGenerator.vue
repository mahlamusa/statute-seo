<template>
    <section class="dcard">
        <div class="dcard__head">
            <div>
                <div class="eyebrow">{{ __( 'FAQ', 'statute-seo' ) }}</div>
                <h2 class="dh2">{{ __( 'Generate a FAQ section', 'statute-seo' ) }}</h2>
                <p class="dim" style="margin-top: 6px; font-size: 13px; line-height: 1.5;">
                    {{ __( 'Write questions and answers from the saved post. Review and edit them, then insert them into the post; the page then outputs FAQPage schema.', 'statute-seo' ) }}
                </p>
            </div>
        </div>
        <div class="row" style="gap: 8px; flex-wrap: wrap;">
            <AiActionButton
                :label="__( 'Generate FAQ', 'statute-seo' )"
                :busy-label="__( 'Generating…', 'statute-seo' )"
                action="faq"
                :run="onGenerate"
                :loading="job.polling.value || requesting"
                :disabled="!postId || !canInsert || saveFirst.state.saving"
                @error="onError"
            />
        </div>
        <p v-if="postId && !canInsert" class="dim" style="font-size: 12px; margin-top: 8px;">
            {{ __( 'Open this post in the post editor to generate and insert a FAQ.', 'statute-seo' ) }}
        </p>
        <SaveFirstPrompt
            :action="saveFirst.state.action"
            :saving="saveFirst.state.saving"
            :error="saveFirst.state.error"
            :message="__( 'Save your changes first; the FAQ is written from the saved post.', 'statute-seo' )"
            :manual-message="__( 'Save your changes first; the FAQ is written from the saved post. Click Update to save the post, then generate the FAQ again.', 'statute-seo' )"
            @save="saveFirst.saveAndContinue"
        />
        <div v-if="error" class="dim" role="alert" style="font-size: 12px; margin-top: 8px; color: var(--red);">
            {{ error }}
        </div>
        <div v-if="message" class="dim" role="status" style="font-size: 12px; margin-top: 8px;">
            {{ message }}
        </div>

        <div v-if="pairs.length" style="margin-top: 14px;">
            <ul class="faq-list">
                <li v-for="(pair, i) in pairs" :key="pair.key" class="faq-list__row">
                    <label class="faq-list__label" :for="`faq-q-${pair.key}`">
                        {{ questionLabel( i ) }}
                    </label>
                    <input :id="`faq-q-${pair.key}`" v-model="pair.question" type="text" class="input" maxlength="200" />
                    <label class="faq-list__label" :for="`faq-a-${pair.key}`">{{ __( 'Answer', 'statute-seo' ) }}</label>
                    <textarea :id="`faq-a-${pair.key}`" v-model="pair.answer" class="input" rows="3" maxlength="1000" />
                    <button type="button" class="btn btn--sm btn--ghost" style="align-self: flex-start;" :aria-label="removeLabel( i )" @click="removePair(i)">
                        <Icon name="x" :size="11" />
                        {{ __( 'Remove', 'statute-seo' ) }}
                    </button>
                </li>
            </ul>
            <div class="row" style="gap: 8px; flex-wrap: wrap; margin-top: 10px;">
                <button type="button" class="btn btn--accent" :disabled="!canInsert || !insertable" @click="onInsert">
                    <Icon name="check" :size="12" />
                    {{ __( 'Insert FAQ', 'statute-seo' ) }}
                </button>
            </div>
        </div>
    </section>
</template>

<script setup>
/**
 * Statute SEO - FAQ generator card of the SEO drawer AI tab.
 *
 * Starts a FAQ job, polls the post's FAQ status, lets the user edit or remove
 * the question and answer pairs, and inserts the rest at the end of the
 * post in the block or classic editor, or in place of the FAQ the post
 * already has. Without an editor that can take the
 * FAQ, no FAQ is generated, so none is paid for that cannot be inserted. The
 * FAQ is written from the saved post, so unsaved post editor edits are saved
 * first.
 *
 * @since 1.0.0
 */
import { computed, ref, watch } from 'vue'
import { __, sprintf } from '@wordpress/i18n'
import AiActionButton from '@/js/components/ai/AiActionButton.vue'
import Icon from '@/js/components/ui/Icon.vue'
import SaveFirstPrompt from '../components/SaveFirstPrompt.vue'
import { useJobResult } from '@/js/composables/useJobResult'
import { useSaveFirst } from '../useSaveFirst'
import { refreshCloudContext } from '@/js/cloud/cloudContext'
import { runHeldAction } from '@/js/cloud/runHeldAction'
import { fetchFaqStatus, startFaq } from './faqApi'
import { canInsertFaq, cleanPairs, insertFaq } from './faqBlocks'

const props = defineProps({
    postId: { type: Number, default: 0 },
})

const pairs = ref([])
const error = ref('')
const message = ref('')
const canInsert = ref(false)
// Whether a FAQ request runs; also covers one held behind the save prompt, which runs outside the AI button.
const requesting = ref(false)
let nextKey = 0

const job = useJobResult({ fetchStatus: fetchFaqStatus })
const saveFirst = useSaveFirst()

const insertable = computed(() => cleanPairs(pairs.value).length > 0)

/**
 * Show generated pairs for review.
 *
 * @since 1.0.0
 *
 * @param {Array<{question: string, answer: string}>} faqs Pairs from the server.
 * @returns {void}
 */
function showPairs(faqs) {
    pairs.value = (Array.isArray(faqs) ? faqs : []).map((pair) => ({
        key: nextKey++,
        question: String(pair.question || ''),
        answer: String(pair.answer || ''),
    }))
}

/**
 * Queue a FAQ job, once the post editor's edits are saved; run by the AI button.
 *
 * The FAQ is written from the saved post, so unsaved block editor edits
 * wait behind the save prompt instead of being left out of a paid FAQ;
 * unsaved classic editor edits ask the user to click Update.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 * @throws {Error} When the request fails; the AI button handles it.
 */
async function onGenerate() {
    error.value = ''
    message.value = ''
    if (!saveFirst.guard(props.postId, () => runHeldAction(generate, onError))) return
    await generate()
}

/**
 * Queue a FAQ job and poll for the result.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 * @throws {Error} When the request fails.
 */
async function generate() {
    requesting.value = true
    try {
        await startFaq(props.postId)
        pairs.value = []
        job.start(props.postId)
    } finally {
        requesting.value = false
    }
}

/**
 * Show an error the AI button did not route to a dialog.
 *
 * @since 1.0.0
 *
 * @param {Error} err Error from the request.
 * @returns {void}
 */
function onError(err) {
    error.value = (err && err.message) || __( 'Request failed.', 'statute-seo' )
}

/**
 * Label of a question field.
 *
 * @since 1.0.0
 *
 * @param {number} index Pair index.
 * @returns {string} For example "Question 2".
 */
function questionLabel(index) {
    /* translators: %d: position of the question in the list */
    return sprintf( __( 'Question %d', 'statute-seo' ), index + 1 )
}

/**
 * Accessible name of a pair's remove button.
 *
 * @since 1.0.0
 *
 * @param {number} index Pair index.
 * @returns {string} For example "Remove question 2".
 */
function removeLabel(index) {
    /* translators: %d: position of the question in the list */
    return sprintf( __( 'Remove question %d', 'statute-seo' ), index + 1 )
}

/**
 * Drop one pair.
 *
 * @since 1.0.0
 *
 * @param {number} index Pair index.
 * @returns {void}
 */
function removePair(index) {
    pairs.value.splice(index, 1)
}

/**
 * Insert the reviewed pairs into the post in the editor, replacing the FAQ it already has.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function onInsert() {
    error.value = ''
    const result = insertFaq(props.postId, pairs.value, __( 'Frequently asked questions', 'statute-seo' ))
    if (!result) return
    pairs.value = []
    message.value = 'replaced' === result
        ? __( 'FAQ replaced the one already in the post. Save the post to keep it.', 'statute-seo' )
        : __( 'FAQ added at the end of the post. Save the post to keep it.', 'statute-seo' )
}

watch(job.status, (status) => {
    if (status === 'completed') {
        showPairs(job.result.value && job.result.value.faqs)
    } else if (status === 'failed') {
        error.value = job.error.value || __( 'The FAQ could not be generated.', 'statute-seo' )
    } else if (status === 'timeout') {
        message.value = __( 'The FAQ is still being generated. Check back in a few minutes.', 'statute-seo' )
    }
    // The run spent credits, or a failed one may have been refunded; show the balance as it is now.
    if (status === 'completed' || status === 'failed') refreshCloudContext(true)
})

watch(() => props.postId, async (id) => {
    job.stop()
    saveFirst.reset()
    pairs.value = []
    error.value = ''
    message.value = ''
    canInsert.value = canInsertFaq(id)
    if (!id) return
    try {
        const status = await fetchFaqStatus(id)
        if (id !== props.postId) return
        if (status.status === 'queued') {
            job.start(id)
        } else if (status.status === 'completed') {
            showPairs(status.faqs)
        }
    } catch (err) {
        // No earlier run to show.
    }
}, { immediate: true })
</script>

<style scoped>
.faq-list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 10px;
}
.faq-list__row {
    display: flex;
    flex-direction: column;
    gap: 4px;
    padding: 10px;
    background: var(--bg-soft, #f7f7f8);
    border: 1px solid var(--line, #e4e4e7);
    border-radius: 6px;
}
.faq-list__label {
    font-size: 12px;
    font-weight: 600;
}
.faq-list__row .input {
    width: 100%;
    box-sizing: border-box;
    font: inherit;
    font-size: 13px;
}
</style>
