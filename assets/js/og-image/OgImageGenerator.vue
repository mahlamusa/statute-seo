<template>
    <section class="dcard og-gen">
        <div class="dcard__head">
            <div>
                <div class="eyebrow">{{ __( 'AI', 'statute-seo' ) }}</div>
                <h2 class="dh2">{{ __( 'Social image', 'statute-seo' ) }}</h2>
            </div>
        </div>
        <p class="hint og-gen__intro">
            {{ __( 'A free 1200 × 630 image with the saved post title, made by Statute Cloud with the template, colours and logo set on the AI page. It is added to the Media Library.', 'statute-seo' ) }}
        </p>

        <div class="og-gen__label" id="og-gen-background">{{ __( 'Background', 'statute-seo' ) }}</div>
        <div class="seg og-gen__backgrounds" role="group" aria-labelledby="og-gen-background">
            <button
                v-for="option in backgroundOptions"
                :key="option.value"
                type="button"
                :class="['seg__btn', background === option.value && 'is-active']"
                :aria-pressed="background === option.value ? 'true' : 'false'"
                :aria-describedby="option.value === 'featured' && !featuredUrl ? 'og-gen-featured-hint' : undefined"
                :disabled="option.disabled || busy"
                @click="background = option.value"
            >{{ option.label }}</button>
        </div>
        <p v-if="!featuredUrl" id="og-gen-featured-hint" class="hint og-gen__hint">{{ __( 'Set a featured image to use it as the background.', 'statute-seo' ) }}</p>

        <div v-if="background === 'ai'" class="og-gen__ai">
            <img v-if="aiBackground" class="og-gen__thumb" :src="aiBackground.url" alt="" />
            <p class="hint og-gen__hint">
                {{ aiBackground
                    ? __( 'This AI background is reused every time the social image is made, for free.', 'statute-seo' )
                    : __( 'Statute Cloud makes a picture of what the post is about, without text. Nothing is charged until you click.', 'statute-seo' ) }}
            </p>
            <AiActionButton
                :label="aiBackground ? __( 'Make a new background image', 'statute-seo' ) : __( 'Make a background image', 'statute-seo' )"
                :busy-label="__( 'Making the background…', 'statute-seo' )"
                :cost="imageCost(cloud, 1)"
                icon="image"
                small
                :run="onMakeBackground"
                :loading="makingBackground"
                :disabled="busy || saveFirst.state.saving"
                @error="onError"
            />
        </div>

        <div class="og-gen__create">
            <AiActionButton
                :label="image ? __( 'Create again', 'statute-seo' ) : __( 'Create social image', 'statute-seo' )"
                :busy-label="__( 'Creating…', 'statute-seo' )"
                icon="image"
                small
                :run="onGenerate"
                :loading="generating"
                :disabled="(background === 'ai' && !aiBackground) || makingBackground || saveFirst.state.saving"
                @error="onError"
            />
        </div>
        <SaveFirstPrompt
            :action="saveFirst.state.action"
            :saving="saveFirst.state.saving"
            :error="saveFirst.state.error"
            :message="__( 'Save your changes first; the image is made from the saved post.', 'statute-seo' )"
            :manual-message="__( 'Save your changes first; the image is made from the saved post. Click Update to save the post, then try again.', 'statute-seo' )"
            @save="saveFirst.saveAndContinue"
        />

        <p v-if="error" class="og-gen__error" role="alert">{{ error }}</p>

        <div v-if="image" class="og-gen__result">
            <img class="og-gen__img" :src="image.url" :alt="__( 'Generated social image', 'statute-seo' )" />
            <div class="og-gen__actions">
                <button v-if="!isSetAs('facebook')" type="button" class="btn btn--sm" @click="setAs('facebook')">
                    {{ __( 'Set as Facebook image', 'statute-seo' ) }}
                </button>
                <button v-if="!isSetAs('twitter')" type="button" class="btn btn--sm" @click="setAs('twitter')">
                    {{ __( 'Set as Twitter image', 'statute-seo' ) }}
                </button>
            </div>
        </div>
        <p class="hint og-gen__hint">
            {{ __( 'Once it is the Facebook or Twitter image, it updates for free when you change the title or featured image and update the published post. An image you upload or pick yourself is never replaced.', 'statute-seo' ) }}
        </p>
        <!-- Always rendered so screen readers announce the result and each Set as. -->
        <p class="hint og-gen__notice" role="status">{{ notice }}</p>
    </section>
</template>

<script setup>
/**
 * Statute SEO - Social image generator in the Social tab of the SEO panel.
 *
 * Asks Statute Cloud for a free branded image of the open post over the
 * chosen background (the featured image, an AI background or the plain brand
 * colours), shows it, and sets it as the Facebook or Twitter image when the
 * user asks. Statute Cloud usually queues the render, so the state is polled
 * until the image is in. Making an AI background is the only paid step and
 * runs only on its own click. A render replaces the Facebook or Twitter image
 * on the server only where it already holds a generated image; the panel
 * fields follow the saved values unless the user is editing them. Setting
 * the image fills the same fields as the image picker, so it is saved with
 * the panel's Save button; a different image the user already chose is only
 * replaced after they confirm. The image is made from the saved post, so
 * unsaved post editor edits are saved first.
 *
 * @since 1.0.0
 */
import { computed, ref, watch } from 'vue'
import { __ } from '@wordpress/i18n'
import AiActionButton from '@/js/components/ai/AiActionButton.vue'
import SaveFirstPrompt from '@/js/seo-drawer/components/SaveFirstPrompt.vue'
import { runHeldAction } from '@/js/cloud/runHeldAction'
import { useCloudContext } from '@/js/cloud/cloudContext'
import { useJobResult } from '@/js/composables/useJobResult'
import { imageCost } from '@/js/writing/images/imageOptions'
import { useDrawerStore } from '@/js/seo-drawer/store'
import { useSaveFirst } from '@/js/seo-drawer/useSaveFirst'
import { fetchOgImageState, generateOgImage, IMAGE_FIELDS, makeOgBackground, replacesChosenImage, savedFieldUpdates } from './api'

const store = useDrawerStore()
const cloud = useCloudContext()

const background = ref('plain')
const featuredUrl = ref('')
const aiBackground = ref(null)
const image = ref(null)
const error = ref('')
const notice = ref('')
// Whether a render runs or is polled; also covers one held behind the save prompt.
const generating = ref(false)
const makingBackground = ref(false)
const saveFirst = useSaveFirst()

const busy = computed(() => generating.value || makingBackground.value)

const backgroundOptions = computed(() => [
    { value: 'featured', label: __( 'Featured image', 'statute-seo' ), disabled: !featuredUrl.value },
    { value: 'ai', label: __( 'AI background', 'statute-seo' ), disabled: false },
    { value: 'plain', label: __( 'Plain branded background', 'statute-seo' ), disabled: false },
])

// Post the render being polled belongs to.
let polledPostId = 0

const render = useJobResult({
    fetchStatus: (postId) => fetchOgImageState(postId),
    intervalMs: 3000,
    maxAttempts: 100,
    isDone: (state) => Boolean(state && state.render) && state.render.status === 'completed',
    isFailed: (state) => Boolean(state && state.render) && state.render.status === 'failed',
})

watch(render.status, (status) => {
    if (status === 'polling' || status === 'idle') return
    if (!isOpen(polledPostId)) return
    generating.value = false
    const state = render.result.value
    if (state) applyState(state)
    if (status === 'completed') {
        notice.value = __( 'The social image is ready.', 'statute-seo' )
    } else if (status === 'failed') {
        error.value = (state && state.render && state.render.message) || render.error.value || __( 'The social image could not be created.', 'statute-seo' )
    } else if (status === 'timeout') {
        error.value = __( 'Statute Cloud is still making the social image. Open this panel again later to see it.', 'statute-seo' )
    }
})

/**
 * Whether the panel still shows a post.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post ID.
 * @returns {boolean} True when the post is open.
 */
function isOpen(postId) {
    return Boolean(store.activeObject) && store.activeObject.id === postId
}

/**
 * Follow a queued render of a post until it is done.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post ID.
 * @returns {void}
 */
function poll(postId) {
    polledPostId = postId
    generating.value = true
    render.start(postId)
}

/**
 * Show a post's social image state and keep the panel's image fields in step with the saved ones.
 *
 * @since 1.0.0
 *
 * @param {Object} state State from fetchOgImageState().
 * @returns {void}
 */
function applyState(state) {
    background.value = state.background || 'plain'
    featuredUrl.value = state.featured_url || ''
    aiBackground.value = state.ai_background || null
    if (state.render && state.render.status === 'completed' && state.render.url) {
        image.value = { attachment_id: state.render.attachment_id, url: state.render.url }
    }
    Object.assign(store.fields, savedFieldUpdates(state.fields, store.dirtyKeys))
}

/**
 * Load the state of the open post, and follow a render still in progress.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post ID.
 * @returns {Promise<void>}
 */
async function load(postId) {
    try {
        const state = await fetchOgImageState(postId)
        if (!isOpen(postId)) return
        applyState(state)
        if (state.render && state.render.status === 'queued') {
            poll(postId)
        } else if (state.render && state.render.status === 'failed') {
            error.value = state.render.message
        }
    } catch (err) {
        // The panel still works: Create shows any error.
    }
}

// Start over when the panel opens another post.
watch(() => store.activeObject && store.activeObject.id, (postId) => {
    saveFirst.reset()
    render.stop()
    generating.value = false
    makingBackground.value = false
    image.value = null
    error.value = ''
    notice.value = ''
    if (postId) load(postId)
}, { immediate: true })

/**
 * Create the image of the open post, once the post editor's edits are saved; run by the button.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 * @throws {Error} When the request fails; the AI button handles it.
 */
async function onGenerate() {
    error.value = ''
    notice.value = ''
    const postId = store.activeObject.id
    if (!saveFirst.guard(postId, () => runHeldAction(() => generate(postId), onError))) return
    await generate(postId)
}

/**
 * Ask for the image of a post and show it, or poll until it is made.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post to make the image for.
 * @returns {Promise<void>}
 * @throws {Error} When the request fails.
 */
async function generate(postId) {
    generating.value = true
    try {
        const result = await generateOgImage(postId, background.value)
        if (!isOpen(postId)) return
        if (result.status === 'queued') {
            notice.value = __( 'Statute Cloud is making the social image…', 'statute-seo' )
            poll(postId)
            return
        }
        const state = await fetchOgImageState(postId)
        if (!isOpen(postId)) return
        applyState(state)
        notice.value = __( 'The social image is ready.', 'statute-seo' )
        generating.value = false
    } catch (err) {
        // A request for a post the panel no longer shows has nobody to tell.
        if (!isOpen(postId)) return
        generating.value = false
        throw err
    }
}

/**
 * Make an AI background for the open post, then create the image over it; run by the button.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 * @throws {Error} When the request fails; the AI button handles it.
 */
async function onMakeBackground() {
    error.value = ''
    notice.value = ''
    const postId = store.activeObject.id
    const make = async () => {
        makingBackground.value = true
        let made = null
        try {
            made = await makeOgBackground(postId)
        } finally {
            if (isOpen(postId)) makingBackground.value = false
        }
        if (!isOpen(postId)) return
        aiBackground.value = made
        background.value = 'ai'
        await generate(postId)
    }
    if (!saveFirst.guard(postId, () => runHeldAction(make, onError))) return
    await make()
}

/**
 * Show an error no dialog handled.
 *
 * @since 1.0.0
 *
 * @param {Error} err The error.
 * @returns {void}
 */
function onError(err) {
    error.value = (err && err.message) || __( 'The social image could not be created.', 'statute-seo' )
}

/**
 * Whether a network's image field already holds the shown image.
 *
 * @since 1.0.0
 *
 * @param {string} network `facebook` or `twitter`.
 * @returns {boolean} True when it does.
 */
function isSetAs(network) {
    return Boolean(image.value) && store.fields[IMAGE_FIELDS[network].url] === image.value.url
}

/**
 * Put the generated image in the Facebook or Twitter image field.
 *
 * @since 1.0.0
 *
 * @param {string} network `facebook` or `twitter`.
 * @returns {void}
 */
function setAs(network) {
    const fields = IMAGE_FIELDS[network]
    const current = store.fields[fields.url] || ''
    if (replacesChosenImage(current, image.value.url) && !window.confirm(
        network === 'facebook'
            ? __( 'Replace the Facebook image already set for this post with the generated image?', 'statute-seo' )
            : __( 'Replace the Twitter image already set for this post with the generated image?', 'statute-seo' ),
    )) {
        return
    }
    store.update(fields.url, image.value.url)
    store.update(fields.id, String(image.value.attachment_id))
    notice.value = network === 'facebook'
        ? __( 'Set as the Facebook image. Click Save to apply it.', 'statute-seo' )
        : __( 'Set as the Twitter image. Click Save to apply it.', 'statute-seo' )
}
</script>

<style scoped>
.og-gen__intro {
    margin: 0 0 12px;
}
.og-gen__label {
    font-size: 12.5px;
    font-weight: 600;
    margin-bottom: 6px;
}
.og-gen__backgrounds {
    flex-wrap: wrap;
}
.og-gen__hint {
    margin: 6px 0 0;
}
.og-gen__ai {
    margin-top: 10px;
}
.og-gen__ai .og-gen__hint {
    margin-bottom: 8px;
}
.og-gen__thumb {
    display: block;
    width: 160px;
    height: auto;
    aspect-ratio: 16 / 9;
    object-fit: cover;
    border-radius: 6px;
    border: 1px solid var(--line);
    margin-bottom: 6px;
}
.og-gen__create {
    margin-top: 12px;
}
.og-gen__error {
    margin: 10px 0 0;
    color: var(--red);
    font-size: 12.5px;
}
.og-gen__result {
    margin-top: 14px;
}
.og-gen__img {
    display: block;
    width: 100%;
    height: auto;
    aspect-ratio: 1200 / 630;
    object-fit: cover;
    border-radius: 6px;
    border: 1px solid var(--line);
}
.og-gen__notice {
    margin: 10px 0 0;
}
.og-gen__notice:empty {
    margin: 0;
}
.og-gen__actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 10px;
}
</style>
