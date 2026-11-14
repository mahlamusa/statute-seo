<template>
    <div class="dtab">
        <section class="dcard">
            <div class="eyebrow">{{ __( 'Article wizard', 'statute-seo' ) }}</div>
            <h2 class="dh2">{{ __( 'Write a full article', 'statute-seo' ) }}</h2>
            <p class="dim" style="margin: 6px 0 10px; font-size: 13px; line-height: 1.5;">
                {{ __( 'From a keyword to a researched, SEO-ready draft: research, title, outline, the article, then SEO set-up, FAQ and internal links.', 'statute-seo' ) }}
            </p>
            <button type="button" class="btn btn--accent btn--sm" @click="openWizard">
                {{ __( 'Write an article', 'statute-seo' ) }}
            </button>
            <p v-if="wizardMessage" class="dim" role="alert" style="font-size: 12.5px; margin: 8px 0 0;">{{ wizardMessage }}</p>
        </section>

        <section class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Writing tools', 'statute-seo' ) }}</div>
                    <h2 class="dh2">{{ __( 'Pick a tool', 'statute-seo' ) }}</h2>
                </div>
            </div>
            <ToolsPanel :post-id="postId" :is-product="isProduct" :can-insert="canInsert" :use-as-meta="useAsMeta" @saved="toolHistoryId = $event" />
        </section>

        <section class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Write with AI', 'statute-seo' ) }}</div>
                    <h2 class="dh2">{{ __( 'Ask the AI to write', 'statute-seo' ) }}</h2>
                    <p class="dim" style="margin-top: 6px; font-size: 13px; line-height: 1.5;">
                        {{ __( 'Describe what you need. The text streams in below, and nothing changes in your post until you choose where it goes.', 'statute-seo' ) }}
                    </p>
                </div>
            </div>

            <label class="write-field">
                <span class="write-field__label">{{ __( 'What should it write?', 'statute-seo' ) }}</span>
                <textarea
                    v-model="instruction"
                    class="input"
                    rows="4"
                    maxlength="4000"
                    :placeholder="__( 'For example: a friendly introduction for a post about trail running shoes.', 'statute-seo' )"
                />
            </label>

            <div class="write-row">
                <label class="write-field">
                    <span class="write-field__label">{{ __( 'Quality', 'statute-seo' ) }}</span>
                    <select v-model="tier" class="select">
                        <option value="standard">{{ __( 'Standard (fast)', 'statute-seo' ) }}</option>
                        <option value="premium">{{ __( 'Premium (best quality)', 'statute-seo' ) }}</option>
                    </select>
                </label>
                <label class="write-field">
                    <span class="write-field__label">{{ __( 'Length', 'statute-seo' ) }}</span>
                    <select v-model.number="maxWords" class="select">
                        <option :value="150">{{ __( 'Short (about 150 words)', 'statute-seo' ) }}</option>
                        <option :value="400">{{ __( 'Medium (about 400 words)', 'statute-seo' ) }}</option>
                        <option :value="900">{{ __( 'Long (about 900 words)', 'statute-seo' ) }}</option>
                    </select>
                </label>
                <VoicePicker v-model="voiceId" />
            </div>

            <CreditEstimate :tier="tier" :max-words="maxWords" :input-words="inputWords" />

            <div class="row" style="gap: 8px; flex-wrap: wrap; margin-top: 12px;">
                <AiActionButton
                    :label="__( 'Write', 'statute-seo' )"
                    :busy-label="__( 'Writing…', 'statute-seo' )"
                    icon="wand"
                    :action="tier === 'premium' ? 'write.premium' : ''"
                    :cost="estimate ? estimate.max : null"
                    :run="onWrite"
                    :disabled="instruction.trim() === ''"
                    @error="onError"
                />
                <button v-if="writing || state.status === 'background'" type="button" class="btn" @click="run.stop()">
                    {{ __( 'Stop', 'statute-seo' ) }}
                </button>
            </div>
            <p v-if="message" class="dim" role="alert" style="font-size: 12.5px; margin: 8px 0 0;">{{ message }}</p>
            <div v-if="state.canRunInBackground" style="margin-top: 8px;">
                <p class="dim" style="font-size: 12.5px; margin: 0 0 6px;">
                    {{ __( 'The live stream did not work. You can run this in the background instead; the result will be in your history.', 'statute-seo' ) }}
                </p>
                <button type="button" class="btn btn--sm" @click="run.runInBackground()">
                    {{ __( 'Run in the background', 'statute-seo' ) }}
                </button>
            </div>
            <p v-if="state.status === 'background'" class="dim" role="status" style="font-size: 12.5px; margin-top: 8px;">
                {{ __( 'Writing in the background. This can take a minute.', 'statute-seo' ) }}
            </p>
        </section>

        <section v-if="canUploadFiles" class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Image', 'statute-seo' ) }}</div>
                    <h2 class="dh2">{{ __( 'Generate an image with AI', 'statute-seo' ) }}</h2>
                    <p class="dim" style="margin-top: 6px; font-size: 13px; line-height: 1.5;">
                        {{ __( 'Pick one of the options to add it to the Media Library. The others are never downloaded.', 'statute-seo' ) }}
                    </p>
                </div>
            </div>
            <ImageGenerator :post-id="postId" :initial-prompt="imagePrompt" @added="addedImage = $event" />
            <div v-if="addedImage" style="margin-top: 12px;">
                <p class="dim" role="status" style="font-size: 12.5px; margin: 0 0 6px;">
                    {{ __( 'The image is in the Media Library.', 'statute-seo' ) }}
                </p>
                <div v-if="canInsert" class="row" style="gap: 8px; flex-wrap: wrap;">
                    <button type="button" class="btn btn--sm" @click="insertImage">{{ __( 'Insert into post', 'statute-seo' ) }}</button>
                    <button type="button" class="btn btn--sm" @click="featureImage">{{ __( 'Set as featured image', 'statute-seo' ) }}</button>
                </div>
                <p v-if="imageMessage" class="dim" role="alert" style="font-size: 12.5px; margin: 6px 0 0;">{{ imageMessage }}</p>
            </div>
        </section>

        <section v-if="showPreview" class="dcard">
            <PreviewPopover
                :text="state.text"
                :streaming="writing"
                :tier="tier"
                :estimate="estimate"
                :credits="state.status === 'done' ? state.credits : null"
                @replace="apply('replace')"
                @insert-below="apply('insert')"
                @try-again="run.tryAgain()"
                @discard="discard"
            />
            <div class="row" style="gap: 8px; margin-top: 8px;">
                <button type="button" class="btn btn--ghost btn--sm" :disabled="state.text === ''" @click="copy">
                    {{ copied ? __( 'Copied', 'statute-seo' ) : __( 'Copy', 'statute-seo' ) }}
                </button>
            </div>
            <p v-if="state.saveError" class="dim" role="status" style="font-size: 12px; margin-top: 8px;">
                {{ __( 'The text was written, but it could not be saved to your history.', 'statute-seo' ) }}
            </p>
        </section>

        <PostHistory v-if="postId" :post-id="postId" :refresh-key="`${state.historyId}-${toolHistoryId}`" />
    </div>
</template>

<script setup>
/**
 * Statute SEO - Drawer Write tab (shell).
 *
 * A freeform writing run: describe what to write, pick the quality, length
 * and voice, see the estimated credits, and watch the text stream in a
 * preview. Replace swaps the selected text in the editor, Insert below adds
 * the text after it, and Copy puts it on the clipboard; nothing changes in
 * the post before that. The tool library, inline commands and the article
 * wizard add their own screens on top of the same run, preview and editor
 * adapter. The Image tool generates AI images, adds the chosen one to the
 * Media Library and can insert it or make it the featured image. Above it,
 * the button that opens the article wizard; below it,
 * the post's Content AI history. Shown only when the
 * Content AI writer module is on and the user may use it.
 *
 * @since 1.0.0
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { __ } from '@wordpress/i18n'
import AiActionButton from '@/js/components/ai/AiActionButton.vue'
import CreditEstimate from '@/js/writing/components/CreditEstimate.vue'
import PreviewPopover from '@/js/writing/components/PreviewPopover.vue'
import VoicePicker from '@/js/writing/components/VoicePicker.vue'
import PostHistory from '@/js/writing/components/PostHistory.vue'
import ToolsPanel from '@/js/writing/components/ToolsPanel.vue'
import ImageGenerator from '@/js/writing/images/ImageGenerator.vue'
import { currentPostTitle, imageFigureHtml, setFeaturedImage } from '@/js/writing/images/imageOptions'
import { initialRunState } from '@/js/writing/createWritingRun'
import { countWords, estimateFromContext } from '@/js/writing/estimate'
import { pickEditorAdapter } from '@/js/writing/pickEditorAdapter'
import { applyPreviewAction } from '@/js/writing/previewState'
import { useWritingRun } from '@/js/writing/useWritingRun'
import { openArticleWizard } from '@/js/writing/wizard/wizardLauncher'
import { useCloudContext } from '@/js/cloud/cloudContext'
import { useDrawerStore } from '../store'

const store = useDrawerStore()
const cloud = useCloudContext()
const run = useWritingRun()
const state = run.state

const instruction = ref('')
const tier = ref('standard')
const maxWords = ref(400)
const voiceId = ref('')
const message = ref('')
const copied = ref(false)
const wizardMessage = ref('')
// AI images go into the Media Library, so the Image tool needs the right to upload.
const canUploadFiles = typeof window !== 'undefined' && Boolean((window.statuteSeoDrawer || {}).canUploadFiles)
const imagePrompt = ref('')
const addedImage = ref(null)
const imageMessage = ref('')

// The post title is the first suggestion for the image prompt.
onMounted(() => { imagePrompt.value = currentPostTitle() })

const postId = computed(() => Number(store.activeObject && store.activeObject.id) || 0)
// WordPress names the post type of the edit screen in `typenow`.
const isProduct = typeof window !== 'undefined' && window.typenow === 'product'
// The drawer also opens from the posts list, where there is no editor to insert into. The editor may load after the drawer, so this checks the screen, not the editor.
const canInsert = typeof window !== 'undefined' && ['post-php', 'post-new-php'].includes(window.adminpage)
// The Meta description tool's result can go straight into the drawer's meta description field.
// The last history entry a writing tool saved, so the post history reloads after tool runs too.
const toolHistoryId = ref(0)
const useAsMeta = (text) => store.update('_statute_seo_meta_description', text)
const inputWords = computed(() => countWords(instruction.value))
const estimate = computed(() => estimateFromContext(cloud, { tier: tier.value, maxWords: maxWords.value, inputWords: inputWords.value }))
const writing = computed(() => state.status === 'preparing' || state.status === 'streaming')
const showPreview = computed(() => state.text !== '' || writing.value)

/**
 * Start the run.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>} Resolves when the run has ended.
 */
async function onWrite() {
    message.value = ''
    await run.start({
        action: 'freeform',
        kind: 'tool',
        tool: 'freeform',
        tier: tier.value,
        language: 'auto',
        max_words: maxWords.value,
        post_id: postId.value,
        voice_id: voiceId.value,
        input: { prompt: instruction.value.trim() },
    })
}

/**
 * Open the article wizard on the post in the editor.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function openWizard() {
    wizardMessage.value = openArticleWizard() ? '' : __( 'Open the post in the editor to write an article with the wizard.', 'statute-seo' )
}

// Show why a run failed, including a background job. A connect, credits or plan problem opened its dialog and has no message of its own.
watch(
    () => state.error,
    (error) => {
        if (error) message.value = error.message || __( 'The AI could not finish writing. Try again.', 'statute-seo' )
    },
)

// Leaving the tab ends the run, so text is not written and paid for out of sight.
onBeforeUnmount(() => run.stop())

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
 * Put the text into the editor.
 *
 * @since 1.0.0
 *
 * @param {string} action `replace` or `insert`.
 * @returns {void}
 */
function apply(action) {
    message.value = ''
    try {
        if (!applyPreviewAction(action, { adapter: pickEditorAdapter(), text: state.text })) {
            message.value = __( 'There is no editor open to put the text into. Copy it instead.', 'statute-seo' )
        }
    } catch (error) {
        message.value = action === 'replace' ? __( 'Select the text to replace in the editor first, or use Insert below.', 'statute-seo' ) : __( 'The text could not be added to the editor. Copy it instead.', 'statute-seo' )
    }
}

/**
 * Put the added image into the editor below the selection.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function insertImage() {
    imageMessage.value = ''
    const adapter = pickEditorAdapter()
    const html = imageFigureHtml(addedImage.value)
    try {
        if (!adapter || html === '') throw new Error('no editor')
        adapter.insertBelow(html)
    } catch (error) {
        imageMessage.value = __( 'The image could not be added to the editor. Add it from the Media Library instead.', 'statute-seo' )
    }
}

/**
 * Make the added image the featured image of the post.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function featureImage() {
    imageMessage.value = setFeaturedImage(addedImage.value.id) ? '' : __( 'The featured image could not be set here. Set it from the Featured image box instead.', 'statute-seo' )
}

/**
 * Copy the text.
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

/**
 * Throw the output away.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function discard() {
    run.stop()
    Object.assign(state, initialRunState())
    message.value = ''
}
</script>

<style scoped>
.write-field {
    display: flex;
    flex-direction: column;
    gap: 4px;
    margin-bottom: 10px;
    font-size: 12.5px;
    min-width: 0;
}
.write-row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 10px;
}
</style>
