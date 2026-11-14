<template>
    <div class="ai-images">
        <label class="ai-images__field">
            <span class="ai-images__label">{{ __( 'Describe the image', 'statute-seo' ) }}</span>
            <textarea
                v-model="prompt"
                class="input"
                rows="3"
                :maxlength="PROMPT_MAX"
                :placeholder="__( 'For example: a pair of trail running shoes on a muddy forest path at sunrise.', 'statute-seo' )"
            />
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
                <span class="ai-images__label">{{ __( 'Options', 'statute-seo' ) }}</span>
                <select v-model.number="count" class="select">
                    <option v-for="n in MAX_IMAGES" :key="n" :value="n">{{ n }}</option>
                </select>
            </label>
        </div>

        <p class="ai-images__note dim" role="status">{{ costNote }}</p>

        <div class="ai-images__actions">
            <AiActionButton
                :label="__( 'Generate images', 'statute-seo' )"
                :busy-label="__( 'Generating…', 'statute-seo' )"
                icon="image"
                :cost="cost"
                :run="onGenerate"
                :disabled="!canGenerate || adding"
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
                </button>
            </div>
            <p v-if="shortNote" class="ai-images__note dim" role="status">{{ shortNote }}</p>

            <template v-if="selected">
                <label class="ai-images__field">
                    <span class="ai-images__label">{{ __( 'Alt text', 'statute-seo' ) }}</span>
                    <input v-model="alt" class="input" type="text" :maxlength="ALT_MAX">
                </label>
                <button type="button" class="btn btn--accent" :disabled="adding" :aria-busy="adding ? 'true' : 'false'" @click="onAdd">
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
 * Prompt, style, shape and 1 to 4 options, with the most it may cost.
 * Statute Cloud makes the options and the user picks one; only that one is
 * downloaded into the Media Library, with its alt text (editable) and the
 * post as parent. Emits `added` with the attachment `{ id, url, alt, title }`.
 * Used by the media modal Generate with AI tab, the drawer Write tab and the
 * article wizard's Images step. Needs the SEO drawer's Connect and credits
 * dialogs on the screen.
 *
 * @since 1.0.0
 */
import { computed, ref, useId, watch } from 'vue'
import { __, _n, sprintf } from '@wordpress/i18n'
import AiActionButton from '@/js/components/ai/AiActionButton.vue'
import { useCloudContext } from '@/js/cloud/cloudContext'
import { generateImages, sideloadImage } from '../imagesApi'
import { MAX_IMAGES, imageAspectRatios, imageCost, imageCredits, imageStyles } from './imageOptions'

const PROMPT_MIN = 3
const PROMPT_MAX = 2000
const ALT_MAX = 125

const props = defineProps({
    // Post the images are for: the history entry and the attachment's parent. 0 for none.
    postId: { type: Number, default: 0 },
    // Prompt to start from, for example the post title or a section heading.
    initialPrompt: { type: String, default: '' },
})

const emit = defineEmits(['added'])

const uid = useId()
const cloud = useCloudContext()
const styles = imageStyles()
const aspectRatios = imageAspectRatios()

const prompt = ref(props.initialPrompt)
const style = ref('photo')
const aspectRatio = ref('16:9')
const count = ref(2)
const options = ref([])
const run = ref(null)
const usedPrompt = ref('')
const selectedId = ref('')
const alt = ref('')
const generating = ref(false)
const adding = ref(false)
const message = ref('')

// Keep a prompt the user typed; follow the caller's suggestion until then.
watch(() => props.initialPrompt, (next, previous) => {
    if (prompt.value === '' || prompt.value === previous) prompt.value = next
})

const canGenerate = computed(() => prompt.value.trim().length >= PROMPT_MIN)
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
async function onGenerate() {
    message.value = ''
    generating.value = true
    try {
        const used = prompt.value.trim()
        const result = await generateImages({
            prompt: used,
            style: style.value,
            aspect_ratio: aspectRatio.value,
            count: count.value,
            post_id: props.postId,
        })
        run.value = result
        usedPrompt.value = used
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
    if (!selected.value || adding.value) return
    adding.value = true
    message.value = ''
    try {
        const attachment = await sideloadImage({
            url: selected.value.url,
            alt: alt.value.trim(),
            prompt: usedPrompt.value,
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
