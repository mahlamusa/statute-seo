<template>
    <section class="dcard og-gen">
        <div class="dcard__head">
            <div>
                <div class="eyebrow">{{ __( 'AI', 'statute-seo' ) }}</div>
                <h2 class="dh2">{{ __( 'Generate a social image', 'statute-seo' ) }}</h2>
            </div>
        </div>
        <p class="hint og-gen__intro">
            {{ __( 'Creates a 1200 × 630 image from the saved post title and excerpt, using the template, colours and logo set on the AI page. The image is added to the Media Library.', 'statute-seo' ) }}
        </p>

        <AiActionButton
            :label="image ? __( 'Generate again', 'statute-seo' ) : __( 'Generate image', 'statute-seo' )"
            :busy-label="__( 'Generating…', 'statute-seo' )"
            action="og_image"
            icon="image"
            small
            :run="onGenerate"
            :loading="generating"
            :disabled="saveFirst.state.saving"
            @error="onError"
        />
        <SaveFirstPrompt
            :action="saveFirst.state.action"
            :saving="saveFirst.state.saving"
            :error="saveFirst.state.error"
            :message="__( 'Save your changes first; the image is made from the saved post title and excerpt.', 'statute-seo' )"
            :manual-message="__( 'Save your changes first; the image is made from the saved post title and excerpt. Click Update to save the post, then generate the image again.', 'statute-seo' )"
            @save="saveFirst.saveAndContinue"
        />

        <p v-if="error" class="og-gen__error" role="alert">{{ error }}</p>

        <div v-if="image" class="og-gen__result">
            <img class="og-gen__img" :src="image.url" :alt="__( 'Generated social image', 'statute-seo' )" />
            <div class="og-gen__actions">
                <button type="button" class="btn btn--sm" @click="setAs('facebook')">
                    {{ __( 'Set as Facebook image', 'statute-seo' ) }}
                </button>
                <button type="button" class="btn btn--sm" @click="setAs('twitter')">
                    {{ __( 'Set as Twitter image', 'statute-seo' ) }}
                </button>
            </div>
        </div>
        <!-- Always rendered so screen readers announce the result and each Set as. -->
        <p class="hint og-gen__notice" role="status">{{ notice }}</p>
    </section>
</template>

<script setup>
/**
 * Statute SEO - Social image generator in the Social tab of the SEO panel.
 *
 * Generates a branded image for the open post through Statute Cloud (cost
 * key `og_image`), shows it, and sets it as the Facebook or Twitter image
 * when the user asks. Setting it fills the same fields as the image picker,
 * so it is saved with the panel's Save button; a different image the user
 * already chose is only replaced after they confirm. The image is made from
 * the saved post, so unsaved post editor edits are saved first.
 *
 * @since 1.0.0
 */
import { ref, watch } from 'vue'
import { __ } from '@wordpress/i18n'
import AiActionButton from '@/js/components/ai/AiActionButton.vue'
import SaveFirstPrompt from '@/js/seo-drawer/components/SaveFirstPrompt.vue'
import { runHeldAction } from '@/js/cloud/runHeldAction'
import { useDrawerStore } from '@/js/seo-drawer/store'
import { useSaveFirst } from '@/js/seo-drawer/useSaveFirst'
import { generateOgImage, replacesChosenImage } from './api'

const store = useDrawerStore()

const image = ref(null)
const error = ref('')
const notice = ref('')
// Whether a request runs; also covers one held behind the save prompt, which runs outside the AI button.
const generating = ref(false)
const saveFirst = useSaveFirst()

// Start over when the panel opens another post.
watch(() => store.activeObject && store.activeObject.id, () => {
    saveFirst.reset()
    image.value = null
    error.value = ''
    notice.value = ''
})

const FIELDS = {
    facebook: { url: '_statute_seo_facebook_image', id: '_statute_seo_facebook_image_id' },
    twitter: { url: '_statute_seo_twitter_image', id: '_statute_seo_twitter_image_id' },
}

/**
 * Generate the image of the open post, once the post editor's edits are saved; run by the AI button.
 *
 * The image is made from the saved title and excerpt, so unsaved block
 * editor edits wait behind the save prompt instead of being left out of a
 * paid image; unsaved classic editor edits ask the user to click Update.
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
 * Generate the image of a post and show it.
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
        image.value = await generateOgImage(postId)
        notice.value = __( 'The social image is ready. Set it as the Facebook or Twitter image.', 'statute-seo' )
    } finally {
        generating.value = false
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
    error.value = (err && err.message) || __( 'The social image could not be generated.', 'statute-seo' )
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
    const fields = FIELDS[network]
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
