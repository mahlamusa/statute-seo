<template>
    <section class="dcard og-gen">
        <div class="dcard__head">
            <div>
                <div class="eyebrow">{{ __( 'AI', 'statute-seo' ) }}</div>
                <h2 ref="heading" class="dh2" tabindex="-1">{{ __( 'Social image', 'statute-seo' ) }}</h2>
            </div>
        </div>
        <p class="hint og-gen__intro">
            {{ __( 'A free 1200 × 630 image with the saved post title, made by Statute Cloud with the colours and logo set on the AI page. Create shows a preview; nothing is saved until you click Use this image.', 'statute-seo' ) }}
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
                @click="chooseBackground(option.value)"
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

        <label class="og-gen__label og-gen__template-label" for="og-gen-template">{{ __( 'Template', 'statute-seo' ) }}</label>
        <select
            id="og-gen-template"
            class="select og-gen__template"
            :value="template"
            :disabled="busy"
            aria-describedby="og-gen-template-hint"
            @change="chooseTemplate($event.target.value)"
        >
            <option v-for="option in templateOptions" :key="option.value" :value="option.value" :disabled="option.disabled">{{ option.label }}</option>
        </select>
        <p id="og-gen-template-hint" class="hint og-gen__hint">{{ __( 'Overlay sets the title over the background image, so it needs the featured image or an AI background.', 'statute-seo' ) }}</p>

        <div class="og-gen__create">
            <AiActionButton
                ref="createButton"
                :label="preview ? __( 'Create again', 'statute-seo' ) : __( 'Create social image', 'statute-seo' )"
                :busy-label="__( 'Creating…', 'statute-seo' )"
                icon="image"
                small
                :run="onGenerate"
                :loading="generating"
                :disabled="!canRender || makingBackground || using || saveFirst.state.saving"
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

        <div v-if="preview && preview.status === 'ready'" class="og-gen__result">
            <div class="og-gen__label">{{ __( 'Preview', 'statute-seo' ) }}</div>
            <img class="og-gen__img" :src="preview.url" :alt="__( 'Preview of the social image', 'statute-seo' )" />
            <div class="og-gen__actions">
                <button type="button" class="btn btn--primary btn--sm" :disabled="busy" @click="onUse">
                    {{ using ? __( 'Saving…', 'statute-seo' ) : __( 'Use this image', 'statute-seo' ) }}
                </button>
                <button type="button" class="btn btn--ghost btn--sm" :disabled="busy" @click="onDiscard">
                    {{ __( 'Discard', 'statute-seo' ) }}
                </button>
            </div>
        </div>
        <div v-else-if="currentInUse" class="og-gen__result">
            <div class="og-gen__label">{{ __( 'Social image in use', 'statute-seo' ) }}</div>
            <img class="og-gen__img" :src="current.url" :alt="__( 'Social image in use', 'statute-seo' )" />
        </div>
        <p class="hint og-gen__hint">
            {{ __( 'Social images are made only when you click Create, never on publish. Once you use one, it updates for free when you change the title or featured image and update the published post. An image you upload or pick yourself is never replaced.', 'statute-seo' ) }}
        </p>
        <!-- Always rendered so screen readers announce each step. -->
        <p class="hint og-gen__notice" role="status">{{ notice }}</p>
    </section>
</template>

<script setup>
/**
 * Statute SEO - Social image generator in the Social tab of the SEO panel.
 *
 * Asks Statute Cloud for a free branded image of the open post over the
 * chosen background (the featured image, an AI background or the plain brand
 * colours) with the chosen template, and shows it as a preview. Nothing is
 * saved until the user clicks Use this image: then the image goes into the
 * Media Library, becomes the Facebook and Twitter image, and its background
 * and template are saved for the post. Discard drops the preview. Renders
 * are free, so changing the background or template while a preview shows
 * makes a new one. Statute Cloud usually queues a render, so the state is
 * polled until the preview is in. Making an AI background is the only paid
 * step and runs only on its own click. The image is made from the saved
 * post, so unsaved post editor edits are saved first.
 *
 * @since 1.0.0
 */
import { computed, nextTick, ref, watch } from 'vue'
import { __ } from '@wordpress/i18n'
import AiActionButton from '@/js/components/ai/AiActionButton.vue'
import SaveFirstPrompt from '@/js/seo-drawer/components/SaveFirstPrompt.vue'
import { runHeldAction } from '@/js/cloud/runHeldAction'
import { useCloudContext } from '@/js/cloud/cloudContext'
import { useJobResult } from '@/js/composables/useJobResult'
import { imageCost } from '@/js/writing/images/imageOptions'
import { useDrawerStore } from '@/js/seo-drawer/store'
import { useSaveFirst } from '@/js/seo-drawer/useSaveFirst'
import { defaultTemplate, discardOgImage, fetchOgImageState, IMAGE_FIELDS, makeOgBackground, ownImageNetworks, previewOgImage, savedFieldUpdates, useOgImage } from './api'

const store = useDrawerStore()
const cloud = useCloudContext()

const background = ref('plain')
const template = ref('gradient')
// The design saved for the post, shown again after Discard.
const saved = ref({ background: 'plain', template: 'gradient' })
const siteTemplate = ref('gradient')
const featuredUrl = ref('')
const aiBackground = ref(null)
const preview = ref(null)
const current = ref(null)
const error = ref('')
const notice = ref('')
// Whether a preview is requested or polled; also covers one held behind the save prompt.
const generating = ref(false)
const makingBackground = ref(false)
const using = ref(false)
const discarding = ref(false)
const saveFirst = useSaveFirst()
// Where focus goes when the clicked preview button is gone or disabled.
const heading = ref(null)
const createButton = ref(null)

const busy = computed(() => generating.value || makingBackground.value || using.value || discarding.value)
const canRender = computed(() => background.value !== 'ai' || Boolean(aiBackground.value))
// The last generated image, shown while it is still the Facebook or Twitter image.
const currentInUse = computed(() => Boolean(current.value) && Object.values(IMAGE_FIELDS).some(({ url }) => store.fields[url] === current.value.url))

const backgroundOptions = computed(() => [
    { value: 'featured', label: __( 'Featured image', 'statute-seo' ), disabled: !featuredUrl.value },
    { value: 'ai', label: __( 'AI background', 'statute-seo' ), disabled: false },
    { value: 'plain', label: __( 'Plain branded background', 'statute-seo' ), disabled: false },
])

const templateOptions = computed(() => [
    { value: 'gradient', label: __( 'Gradient', 'statute-seo' ), disabled: false },
    { value: 'minimal', label: __( 'Minimal', 'statute-seo' ), disabled: false },
    { value: 'overlay', label: __( 'Overlay', 'statute-seo' ), disabled: !hasImage(background.value) },
])

// Post the preview being polled belongs to.
let polledPostId = 0

const render = useJobResult({
    fetchStatus: (postId) => fetchOgImageState(postId),
    intervalMs: 3000,
    maxAttempts: 100,
    isDone: (state) => Boolean(state && state.preview) && state.preview.status === 'ready',
    isFailed: (state) => !state || !state.preview || state.preview.status === 'failed',
})

watch(render.status, (status) => {
    if (status === 'polling' || status === 'idle') return
    if (!isOpen(polledPostId)) return
    generating.value = false
    const state = render.result.value
    if (state) applyState(state)
    if (status === 'completed') {
        notice.value = __( 'The preview is ready. Use this image to save it as the Facebook and Twitter image, or discard it.', 'statute-seo' )
    } else if (status === 'failed') {
        // No preview at all means it was used or discarded elsewhere: nothing went wrong here.
        if (state && !state.preview) return
        error.value = (state && state.preview && state.preview.message) || render.error.value || __( 'The social image could not be created.', 'statute-seo' )
    } else if (status === 'timeout') {
        error.value = __( 'Statute Cloud is still making the social image. Open this panel again later to see it.', 'statute-seo' )
    }
})

/**
 * Whether a background draws an image the overlay template can use.
 *
 * @since 1.0.0
 *
 * @param {string} value `featured`, `ai` or `plain`.
 * @returns {boolean} True when the background has an image.
 */
function hasImage(value) {
    if (value === 'featured') return Boolean(featuredUrl.value)
    if (value === 'ai') return Boolean(aiBackground.value)
    return false
}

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
 * Follow a queued preview of a post until it is done.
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
 * The background and template show the preview's design while there is
 * one, else the design saved for the post.
 *
 * @since 1.0.0
 *
 * @param {Object} state State from fetchOgImageState().
 * @returns {void}
 */
function applyState(state) {
    saved.value = { background: state.background || 'plain', template: state.template || 'gradient' }
    siteTemplate.value = state.site_template || 'gradient'
    featuredUrl.value = state.featured_url || ''
    aiBackground.value = state.ai_background || null
    preview.value = state.preview && state.preview.status !== 'failed' ? state.preview : null
    const design = preview.value || saved.value
    background.value = design.background || saved.value.background
    template.value = design.template || saved.value.template
    const rendered = state.render && state.render.url ? state.render : null
    current.value = rendered ? { attachment_id: rendered.attachment_id, url: rendered.url } : null
    Object.assign(store.fields, savedFieldUpdates(state.fields, store.dirtyKeys))
}

/**
 * Load the state of the open post, and follow a preview still in progress.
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
        if (state.preview && state.preview.status === 'queued') {
            poll(postId)
        } else if (state.preview && state.preview.status === 'failed') {
            error.value = state.preview.message
        } else if (!state.preview && state.render && state.render.status === 'failed') {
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
    using.value = false
    discarding.value = false
    preview.value = null
    current.value = null
    error.value = ''
    notice.value = ''
    if (postId) load(postId)
}, { immediate: true })

/**
 * Choose a background, and make a showing preview again.
 *
 * A template still at the default of the old background moves to the
 * default of the new one; a template the user picked is kept unless it no
 * longer fits (Overlay without an image).
 *
 * @since 1.0.0
 *
 * @param {string} value `featured`, `ai` or `plain`.
 * @returns {void}
 */
function chooseBackground(value) {
    if (value === background.value) return
    const wasDefault = template.value === defaultTemplate(hasImage(background.value), siteTemplate.value)
    background.value = value
    if (wasDefault || (template.value === 'overlay' && !hasImage(value))) {
        template.value = defaultTemplate(hasImage(value), siteTemplate.value)
    }
    rerender()
}

/**
 * Choose a template, and make a showing preview again.
 *
 * @since 1.0.0
 *
 * @param {string} value `gradient`, `minimal` or `overlay`.
 * @returns {void}
 */
function chooseTemplate(value) {
    template.value = value
    rerender()
}

/**
 * Make the preview again with the chosen design, when one shows; renders are free.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function rerender() {
    if (!preview.value) return
    if (!canRender.value) {
        // The shown preview no longer matches the chosen design, so it cannot be used as it is.
        preview.value = null
        return
    }
    runHeldAction(onGenerate, onError)
}

/**
 * Preview the image of the open post, once the post editor's edits are saved; run by the button.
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
 * Ask for a preview of a post with the chosen design and show it, or poll until it is made.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post to make the preview for.
 * @returns {Promise<void>}
 * @throws {Error} When the request fails.
 */
async function generate(postId) {
    generating.value = true
    try {
        const result = await previewOgImage(postId, background.value, template.value)
        if (!isOpen(postId)) return
        if (result.status === 'queued') {
            notice.value = __( 'Statute Cloud is making the preview…', 'statute-seo' )
            poll(postId)
            return
        }
        const state = await fetchOgImageState(postId)
        if (!isOpen(postId)) return
        applyState(state)
        notice.value = __( 'The preview is ready. Use this image to save it as the Facebook and Twitter image, or discard it.', 'statute-seo' )
        generating.value = false
    } catch (err) {
        // A request for a post the panel no longer shows has nobody to tell.
        if (!isOpen(postId)) return
        generating.value = false
        preview.value = null
        throw err
    }
}

/**
 * Make an AI background for the open post, then preview the image over it; run by the button.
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
        template.value = defaultTemplate(true, siteTemplate.value)
        await generate(postId)
    }
    if (!saveFirst.guard(postId, () => runHeldAction(make, onError))) return
    await make()
}

/**
 * Use the preview: save it into the Media Library and set it as the Facebook and Twitter image.
 *
 * An image the user set themselves is only replaced after they confirm.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function onUse() {
    // A second click while the first is saving would import the image twice.
    if (busy.value) return
    const postId = store.activeObject.id
    error.value = ''
    notice.value = ''
    using.value = true
    try {
        // Fresh state, so an image the user saved since the panel loaded is known.
        const before = await fetchOgImageState(postId)
        if (!isOpen(postId)) return
        if (ownImageNetworks(before.chosen, store.fields, store.dirtyKeys).length > 0 && !window.confirm(
            __( 'Replace the Facebook or Twitter image you set for this post with this social image?', 'statute-seo' ),
        )) {
            return
        }
        await useOgImage(postId)
        const state = await fetchOgImageState(postId)
        if (!isOpen(postId)) return
        // The server set both images; they replace any unsaved image the user just agreed to replace.
        const keys = Object.values(IMAGE_FIELDS).flatMap(({ url, id }) => [url, id])
        store.dirtyKeys = store.dirtyKeys.filter((key) => !keys.includes(key))
        applyState(state)
        notice.value = __( 'The social image is in the Media Library and set as the Facebook and Twitter image.', 'statute-seo' )
    } catch (err) {
        if (isOpen(postId)) onError(err)
    } finally {
        if (isOpen(postId)) {
            using.value = false
            restoreFocus()
        }
    }
}

/**
 * Drop the preview and show the design saved for the post again.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function onDiscard() {
    if (busy.value) return
    const postId = store.activeObject.id
    error.value = ''
    discarding.value = true
    try {
        await discardOgImage(postId)
        if (!isOpen(postId)) return
        preview.value = null
        background.value = saved.value.background
        template.value = saved.value.template
        notice.value = __( 'The preview was discarded.', 'statute-seo' )
    } catch (err) {
        if (isOpen(postId)) onError(err)
    } finally {
        if (isOpen(postId)) {
            discarding.value = false
            restoreFocus()
        }
    }
}

/**
 * Keep keyboard focus in the panel after Use or Discard.
 *
 * The clicked button is disabled while the request runs and is gone once
 * the preview is, so focus falls to the page. Once the panel has updated,
 * focus moves to the Create button, or to the panel heading when that button
 * is disabled. Focus the user moved elsewhere meanwhile is left alone.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function restoreFocus() {
    await nextTick()
    if (document.activeElement && document.activeElement !== document.body) return
    const button = createButton.value && createButton.value.$el
    if (button && !button.disabled) {
        button.focus()
    } else if (heading.value) {
        heading.value.focus()
    }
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
.og-gen__template-label {
    display: block;
    margin-top: 12px;
}
.og-gen__template {
    max-width: 220px;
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
