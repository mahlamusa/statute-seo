<template>
    <div class="ai-images">
        <p v-if="isProduct" class="ai-images__note ai-images__notice" role="note">
            {{ __( 'AI images show the setting your product is used in, not the product itself. Use your own photos for the product.', 'statute-seo' ) }}
        </p>

        <label class="ai-images__field">
            <span class="ai-images__label">{{ __( 'Describe the image', 'statute-seo' ) }}</span>
            <textarea
                v-model="prompt"
                class="input"
                rows="3"
                :maxlength="PROMPT_MAX"
                :placeholder="hasContext
                    ? __( 'Optional. Leave empty for a picture of what the post is about, or describe what to show.', 'statute-seo' )
                    : __( 'For example: a pair of trail running shoes on a muddy forest path at sunrise.', 'statute-seo' )"
            />
        </label>
        <label class="check ai-images__check">
            <input v-model="exact" type="checkbox" :aria-describedby="`${uid}-exact`">
            {{ __( 'Use my words exactly', 'statute-seo' ) }}
        </label>

        <div class="ai-images__row">
            <label class="ai-images__field">
                <span class="ai-images__label">{{ __( 'Style', 'statute-seo' ) }}</span>
                <select v-model="style" class="select">
                    <option v-for="option in styles" :key="option.value" :value="option.value">{{ option.label }}</option>
                </select>
            </label>
            <label class="ai-images__field">
                <span class="ai-images__label">{{ __( 'Shape', 'statute-seo' ) }}</span>
                <select v-model="aspectRatio" class="select">
                    <option v-for="option in aspectRatios" :key="option.value" :value="option.value">{{ option.label }}</option>
                </select>
            </label>
            <label class="ai-images__field">
                <span class="ai-images__label">{{ __( 'Look', 'statute-seo' ) }}</span>
                <select v-model="mode" class="select">
                    <option v-for="option in modes" :key="option.value" :value="option.value">{{ option.label }}</option>
                </select>
            </label>
            <label class="ai-images__field">
                <span class="ai-images__label">{{ __( 'Options', 'statute-seo' ) }}</span>
                <select v-model.number="count" class="select">
                    <option v-for="n in MAX_IMAGES" :key="n" :value="n">{{ n }}</option>
                </select>
            </label>
        </div>

        <p class="ai-images__note dim" role="status">{{ costNote }}</p>
        <p :id="`${uid}-exact`" class="ai-images__note dim" role="status">{{ exact && !hasPrompt ? __( 'Use my words exactly needs a description of at least 3 characters.', 'statute-seo' ) : '' }}</p>

        <div class="ai-images__actions">
            <AiActionButton
                :label="__( 'Generate images', 'statute-seo' )"
                :busy-label="__( 'Generating…', 'statute-seo' )"
                icon="image"
                :cost="cost"
                :run="onGenerate"
                :disabled="!canGenerate || adding || generating"
                @error="onError"
            />
        </div>
        <p v-if="generating" class="ai-images__note dim" role="status">
            {{ __( 'Making the images. This can take up to a minute.', 'statute-seo' ) }}
        </p>

        <template v-if="options.length">
            <p class="ai-images__label" :id="`${uid}-pick`">{{ __( 'Pick one to add to the Media Library', 'statute-seo' ) }}</p>
            <div class="ai-images__grid" role="group" :aria-labelledby="`${uid}-pick`">
                <button
                    v-for="(option, index) in options"
                    :key="option.id"
                    type="button"
                    :aria-pressed="selectedId === option.id ? 'true' : 'false'"
                    :class="['ai-images__option', selectedId === option.id && 'is-selected']"
                    @click="select(option)"
                >
                    <img :src="option.url" :alt="option.alt || optionLabel(index)" loading="lazy">
                    <span v-if="mayBeMisspelt(option)" class="ai-images__badge">{{ __( 'Text may be misspelt', 'statute-seo' ) }}</span>
                </button>
            </div>
            <p v-if="shortNote" class="ai-images__note dim" role="status">{{ shortNote }}</p>
            <p class="ai-images__note ai-images__warning" role="status">
                {{ options.some(mayBeMisspelt) ? __( 'The text in this image may be misspelt. Try again or use Scene.', 'statute-seo' ) : '' }}
            </p>

            <details v-if="promptUsed" class="ai-images__prompt">
                <summary>{{ __( 'Prompt used', 'statute-seo' ) }}</summary>
                <textarea
                    v-model="editedPrompt"
                    class="input"
                    rows="4"
                    :maxlength="PROMPT_MAX"
                    :aria-label="__( 'Prompt used', 'statute-seo' )"
                />
                <p class="ai-images__note dim">{{ __( 'Edit the prompt and choose Try again to make images from your text exactly.', 'statute-seo' ) }}</p>
                <AiActionButton
                    :label="__( 'Try again', 'statute-seo' )"
                    :busy-label="__( 'Generating…', 'statute-seo' )"
                    icon="refresh"
                    small
                    :cost="cost"
                    :run="onTryAgain"
                    :disabled="adding || generating || editedPrompt.trim().length < PROMPT_MIN"
                    @error="onError"
                />
            </details>

            <template v-if="selected">
                <label class="ai-images__field">
                    <span class="ai-images__label">{{ __( 'Alt text', 'statute-seo' ) }}</span>
                    <input v-model="alt" class="input" type="text" :maxlength="ALT_MAX">
                </label>
                <button type="button" class="btn btn--accent" :disabled="adding || generating" :aria-busy="adding ? 'true' : 'false'" @click="onAdd">
                    {{ adding ? __( 'Adding…', 'statute-seo' ) : __( 'Add to Media Library', 'statute-seo' ) }}
                </button>
            </template>
        </template>

        <p v-if="message" class="ai-images__note ai-images__error" role="alert">{{ message }}</p>
    </div>
</template>

<script setup>
/**
 * Statute SEO - Generate AI images and add the chosen one to the Media Library.
 *
 * Description, Use my words exactly, style (starting from the house style),
 * shape, look (Scene or Title poster) and 1 to 4 options, with the most it
 * may cost. With a post, the description is optional: the post title in
 * the editor goes as context and the site adds the rest of the post, so
 * Statute Cloud writes a brief of what the post is about. Statute Cloud
 * makes the options and the user picks one; only that one is downloaded
 * into the Media Library, with its alt text (editable) and the post as
 * parent. Under the options, the collapsed Prompt used shows the brief the
 * images were made from; Try again asks again, and an edited prompt is
 * drawn exactly as written. A poster whose text may be misspelt is marked.
 * On a product, a notice says the images show the setting, not the product.
 * Emits `added` with the attachment `{ id, url, alt, title }`. Used by the
 * media modal Generate with AI tab and the drawer Write tab. Needs the SEO
 * drawer's Connect and credits dialogs on the screen.
 *
 * @since 1.0.0
 */
import { computed, ref, useId } from 'vue'
import { __, _n, sprintf } from '@wordpress/i18n'
import AiActionButton from '@/js/components/ai/AiActionButton.vue'
import { useCloudContext } from '@/js/cloud/cloudContext'
import { generateImages, sideloadImage } from '../imagesApi'
import { MAX_IMAGES, currentPostTitle, houseStyle, imageAspectRatios, imageCost, imageCredits, imageModes, imageStyles, mayBeMisspelt, retryRequest } from './imageOptions'

const PROMPT_MIN = 3
const PROMPT_MAX = 2000
const ALT_MAX = 125

const props = defineProps({
    // Post the images are for: its context, the history entry and the attachment's parent. 0 for none.
    postId: { type: Number, default: 0 },
    // Whether the post is a WooCommerce product, which AI images show in use, never itself.
    isProduct: { type: Boolean, default: false },
})

const emit = defineEmits(['added'])

const uid = useId()
const cloud = useCloudContext()
const styles = imageStyles()
const aspectRatios = imageAspectRatios()

const modes = imageModes()

const prompt = ref('')
const exact = ref(false)
const style = ref(houseStyle())
const aspectRatio = ref('16:9')
const mode = ref('scene')
const count = ref(2)
const options = ref([])
const run = ref(null)
const lastRequest = ref(null)
const promptUsed = ref('')
const editedPrompt = ref('')
const selectedId = ref('')
const alt = ref('')
const generating = ref(false)
const adding = ref(false)
const message = ref('')

const hasContext = computed(() => props.postId > 0)
const hasPrompt = computed(() => prompt.value.trim().length >= PROMPT_MIN)
const canGenerate = computed(() => {
    const length = prompt.value.trim().length
    if (exact.value) return length >= PROMPT_MIN
    return length >= PROMPT_MIN || (length === 0 && hasContext.value)
})
const cost = computed(() => imageCost(cloud, count.value))
const selected = computed(() => options.value.find((option) => option.id === selectedId.value) || null)

const costNote = computed(() => {
    const each = imageCredits(cloud)
    if (each === null) return __( 'The cost of AI images is not available yet.', 'statute-seo' )
    /* translators: 1: most credits the request may cost, 2: credits per image */
    return sprintf( __( 'Up to %1$d credits (%2$d per image generated).', 'statute-seo' ), cost.value, each )
})

const shortNote = computed(() => {
    if (!run.value || run.value.generated >= run.value.requested) return ''
    /* translators: 1: images made, 2: images asked for */
    return sprintf( _n( '%1$d of %2$d image was made; you were charged only for the images made.', '%1$d of %2$d images were made; you were charged only for the images made.', run.value.generated, 'statute-seo' ), run.value.generated, run.value.requested )
})

/**
 * Generate the options.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>} Resolves when the options are shown; rejects with the error for the button to handle.
 */
function onGenerate() {
    // The title in the editor, which may be newer than the saved one.
    const title = currentPostTitle()
    return request({
        prompt: prompt.value.trim(),
        style: style.value,
        aspect_ratio: aspectRatio.value,
        count: count.value,
        mode: mode.value,
        exact: exact.value,
        post_id: props.postId,
        ...(title ? { context: { title } } : {}),
    })
}

/**
 * Ask again with the style, shape, look and count now chosen: from the same
 * description and context, or from the edited prompt used, exactly.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>} Resolves when the new options are shown; rejects with the error for the button to handle.
 */
function onTryAgain() {
    const current = { style: style.value, aspect_ratio: aspectRatio.value, mode: mode.value, count: count.value }
    return request(retryRequest({ ...lastRequest.value, ...current }, promptUsed.value, editedPrompt.value))
}

/**
 * Send a generation request and show its options.
 *
 * @since 1.0.0
 *
 * @param {Object} body Request for `generateImages()`.
 * @returns {Promise<void>} Resolves when the options are shown; rejects with the error for the button to handle.
 */
async function request(body) {
    message.value = ''
    generating.value = true
    try {
        const result = await generateImages(body)
        run.value = result
        lastRequest.value = body
        promptUsed.value = typeof result.prompt_used === 'string' && result.prompt_used !== '' ? result.prompt_used : body.prompt
        editedPrompt.value = promptUsed.value
        options.value = Array.isArray(result.images) ? result.images : []
        selectedId.value = ''
        if (typeof result.credit_balance === 'number') cloud.credit_balance = result.credit_balance
    } finally {
        generating.value = false
    }
}

/**
 * Fallback alt text of an option.
 *
 * @since 1.0.0
 *
 * @param {number} index Option index, from 0.
 * @returns {string} Label.
 */
function optionLabel(index) {
    /* translators: %d: option number */
    return sprintf( __( 'Option %d', 'statute-seo' ), index + 1 )
}

/**
 * Pick an option.
 *
 * @since 1.0.0
 *
 * @param {Object} option Option.
 * @returns {void}
 */
function select(option) {
    selectedId.value = option.id
    alt.value = option.alt || ''
    message.value = ''
}

/**
 * Add the picked option to the Media Library.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function onAdd() {
    if (!selected.value || adding.value || generating.value) return
    adding.value = true
    message.value = ''
    try {
        const attachment = await sideloadImage({
            url: selected.value.url,
            alt: alt.value.trim(),
            // The description or the post title names the attachment; the long brief would not.
            title: (lastRequest.value.exact ? '' : lastRequest.value.prompt) || (lastRequest.value.context || {}).title || '',
            prompt: promptUsed.value,
            post_id: props.postId,
        })
        emit('added', attachment)
        options.value = options.value.filter((option) => option.id !== selectedId.value)
        selectedId.value = ''
    } catch (error) {
        onError(error)
    } finally {
        adding.value = false
    }
}

/**
 * Show an error the cloud dialogs did not handle.
 *
 * @since 1.0.0
 *
 * @param {Error} error Error.
 * @returns {void}
 */
function onError(error) {
    message.value = (error && error.message) || __( 'Something went wrong. Try again.', 'statute-seo' )
}
</script>

<style scoped>
.ai-images {
    display: flex;
    flex-direction: column;
    gap: 10px;
}
.ai-images__field {
    display: flex;
    flex-direction: column;
    gap: 4px;
    font-size: 12.5px;
    min-width: 0;
}
.ai-images__label {
    font-size: 12.5px;
    font-weight: 600;
    margin: 0;
}
.ai-images__row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(110px, 1fr));
    gap: 10px;
}
.ai-images__note {
    font-size: 12px;
    margin: 0;
}
.ai-images__error {
    color: #b32d2e;
}
.ai-images__warning {
    color: #8a4b00;
}
.ai-images__notice {
    padding: 8px 10px;
    border-left: 3px solid #2271b1;
    background: #f0f6fc;
}
.ai-images__check {
    font-size: 12.5px;
}
.ai-images__prompt {
    font-size: 12.5px;
}
.ai-images__prompt textarea {
    width: 100%;
}
.ai-images__prompt summary {
    cursor: pointer;
    font-weight: 600;
}
.ai-images__prompt[open] > * + * {
    margin-top: 6px;
}
.ai-images__option {
    position: relative;
}
.ai-images__badge {
    position: absolute;
    left: 4px;
    bottom: 4px;
    padding: 2px 4px;
    border-radius: 2px;
    background: #fcf0e3;
    color: #8a4b00;
    font-size: 11px;
    line-height: 1.3;
}
.ai-images__grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(120px, 1fr));
    gap: 8px;
}
.ai-images__option {
    padding: 0;
    border: 2px solid transparent;
    border-radius: 4px;
    background: #f0f0f1;
    cursor: pointer;
    line-height: 0;
}
.ai-images__option img {
    width: 100%;
    height: auto;
    border-radius: 2px;
}
.ai-images__option.is-selected {
    border-color: #2271b1;
    box-shadow: 0 0 0 1px #2271b1;
}
.ai-images__option:focus-visible {
    outline: 2px solid #2271b1;
    outline-offset: 2px;
}
</style>
