<template>
    <ul class="awz-images">
        <li v-for="slot in slots" :key="slot.key" class="awz-images__slot">
            <div class="awz-images__head">
                <strong>{{ slot.featured ? __( 'Featured image', 'statute-seo' ) : slot.heading }}</strong>
                <span class="dim" role="status">{{ statusLabel(slot) }}</span>
            </div>
            <BusyProgress v-if="['generating', 'adding'].includes(slot.status)" :name="statusLabel(slot)" />
            <template v-if="slot.options.length > 0 && ['ready', 'adding', 'generating'].includes(slot.status)">
                <div class="awz-images__grid" role="group" :aria-label="__( 'Options', 'statute-seo' )">
                    <button
                        v-for="(option, index) in slot.options"
                        :key="option.id"
                        type="button"
                        class="awz-images__option"
                        :disabled="busy || slot.status !== 'ready'"
                        @click="$emit('use', slot.key, option.id)"
                    >
                        <img :src="option.url" :alt="option.alt || optionLabel(index)" loading="lazy">
                        <span class="awz-images__use">{{ __( 'Use this image', 'statute-seo' ) }}</span>
                        <span v-if="mayBeMisspelt(option)" class="awz-images__warning">{{ __( 'Text may be misspelt', 'statute-seo' ) }}</span>
                    </button>
                </div>
                <p v-if="slot.options.some(mayBeMisspelt)" class="dim awz-note" role="status">
                    {{ __( 'The text in this image may be misspelt. Try again or use Scene.', 'statute-seo' ) }}
                </p>
                <details v-if="slot.promptUsed" class="awz-images__prompt">
                    <summary>{{ __( 'Prompt used', 'statute-seo' ) }}</summary>
                    <textarea
                        v-model="slot.editedPrompt"
                        class="input"
                        rows="4"
                        maxlength="2000"
                        :disabled="busy || slot.status !== 'ready'"
                        :aria-label="__( 'Prompt used', 'statute-seo' )"
                    />
                    <p class="dim awz-note">{{ __( 'Edit the prompt and choose Try again to make an image from your text exactly.', 'statute-seo' ) }}</p>
                </details>
                <div class="awz-images__actions">
                    <button type="button" class="btn btn--sm" :disabled="busy || slot.status !== 'ready'" @click="$emit('another', slot.key)">
                        {{ __( 'Try again', 'statute-seo' ) }}
                    </button>
                    <button type="button" class="btn btn--ghost btn--sm" :disabled="busy || slot.status !== 'ready'" @click="$emit('skip', slot.key)">
                        {{ __( 'Skip this image', 'statute-seo' ) }}
                    </button>
                </div>
            </template>
            <p v-if="slot.message" class="dim awz-note" role="alert">{{ slot.message }}</p>
        </li>
    </ul>
</template>

<script setup>
/**
 * Statute SEO - Article wizard, the images to pick from.
 *
 * One row per image the brief asked for: the featured image and the first
 * sections. Clicking an option adds it to the Media Library and places it;
 * Try again makes one more option (charged like the first), and Skip leaves
 * the image out. Under the options, the collapsed Prompt used shows what
 * the last option was made from; edited, Try again draws it exactly as
 * written. A poster whose text may be misspelt is marked. Only the clicked
 * option is downloaded. While a step runs,
 * the buttons wait, so an image is never added twice or while another is
 * being made or added. While an image is made or added, a progress bar
 * shows the time it has taken.
 *
 * @since 1.0.0
 */
import { __, sprintf } from '@wordpress/i18n'
import BusyProgress from '@/js/components/ui/BusyProgress.vue'
import { mayBeMisspelt } from '../images/imageOptions'

defineProps({
    // Image slots from `imageSlots()`.
    slots: { type: Array, required: true },
    // Whether a wizard step is running, such as making an image or adding one: the buttons wait for it.
    busy: { type: Boolean, default: false },
})

defineEmits(['use', 'skip', 'another'])

/**
 * Where an image stands, in words.
 *
 * @since 1.0.0
 *
 * @param {Object} slot Image slot.
 * @returns {string} Status.
 */
function statusLabel(slot) {
    switch (slot.status) {
        case 'generating':
            return slot.options.length > 0 ? __( 'Making another option…', 'statute-seo' ) : __( 'Making the image…', 'statute-seo' )
        case 'ready':
            return slot.options.length > 1 ? __( 'Pick one', 'statute-seo' ) : __( 'Use it, try again for another, or skip it', 'statute-seo' )
        case 'adding':
            return __( 'Adding to the Media Library…', 'statute-seo' )
        case 'added':
            return slot.featured ? __( 'Set as the featured image', 'statute-seo' ) : __( 'Added after the heading', 'statute-seo' )
        case 'skipped':
            return __( 'Skipped', 'statute-seo' )
        case 'failed':
            return __( 'Not made', 'statute-seo' )
        default:
            return __( 'Waiting', 'statute-seo' )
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
</script>

<style scoped>
.awz-images {
    list-style: none;
    margin: 8px 0 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 12px;
}
.awz-images__head {
    display: flex;
    gap: 8px;
    align-items: baseline;
    flex-wrap: wrap;
    margin-bottom: 6px;
}
.awz-images__grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
    gap: 8px;
    margin-bottom: 6px;
}
.awz-images__actions {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}
.awz-images__option {
    display: flex;
    flex-direction: column;
    gap: 4px;
    padding: 4px;
    border: 1px solid #c3c4c7;
    border-radius: 4px;
    background: #fff;
    cursor: pointer;
    font-size: 12px;
}
.awz-images__option:hover:not(:disabled),
.awz-images__option:focus-visible {
    border-color: #2271b1;
    box-shadow: 0 0 0 1px #2271b1;
}
.awz-images__option:disabled {
    opacity: 0.6;
    cursor: wait;
}
.awz-images__warning {
    color: #8a4b00;
}
.awz-images__prompt {
    margin: 6px 0;
    font-size: 12.5px;
}
.awz-images__prompt summary {
    cursor: pointer;
    font-weight: 600;
}
.awz-images__prompt textarea {
    width: 100%;
    margin-top: 6px;
}
.awz-images__option img {
    width: 100%;
    height: auto;
    border-radius: 2px;
}
</style>
