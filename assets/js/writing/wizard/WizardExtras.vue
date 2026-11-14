<template>
    <div class="awz-step">
        <p v-if="extras.length === 0" class="dim">{{ __( 'No extras were chosen in the brief.', 'statute-seo' ) }}</p>
        <ul class="awz-extras-list">
            <li v-for="extra in extras" :key="extra" class="awz-extra">
                <div class="awz-extra__head">
                    <strong>{{ LABELS[extra] }}</strong>
                    <span class="dim" role="status">{{ statusLabel(extra) }}</span>
                    <button v-if="state.extras[extra] === 'failed'" type="button" class="btn btn--sm" :disabled="busy" @click="$emit('retry', extra)">
                        {{ __( 'Try again', 'statute-seo' ) }}
                    </button>
                </div>
                <p v-if="extra === 'seo' && state.extras.seo === 'done' && state.score !== null" class="dim awz-note">
                    {{ sprintf( /* translators: %d: SEO score out of 100 */ __( 'SEO score: %d / 100', 'statute-seo' ), state.score ) }}
                </p>
                <WizardImages
                    v-if="extra === 'images' && state.images.length"
                    :slots="state.images"
                    @use="(key, id) => $emit('use-image', key, id)"
                    @skip="(key) => $emit('skip-image', key)"
                    @another="(key) => $emit('another-image', key)"
                />
                <template v-if="extra === 'links' && linksReady">
                    <p class="dim awz-note">{{ __( 'Review each suggestion: Insert adds the link to the draft, Dismiss skips it.', 'statute-seo' ) }}</p>
                    <InternalLinksPanel :post-id="postId" saved @changed="$emit('links-changed')" @requested="$emit('links-requested')" />
                </template>
            </li>
        </ul>
    </div>
</template>

<script setup>
/**
 * Statute SEO - Article wizard, Extras step.
 *
 * SEO set-up, FAQ and images run one after another, each with its own
 * result and Try again. Images then show their options to pick from. Internal links come last, after everything else is
 * saved: the existing link suggestions panel shows each suggestion for
 * review, and inserts the chosen links into the saved draft.
 *
 * @since 1.0.0
 */
import { computed } from 'vue'
import { __, sprintf } from '@wordpress/i18n'
import InternalLinksPanel from '@/js/internal-links/InternalLinksPanel.vue'
import WizardImages from './WizardImages.vue'
import { chosenExtras } from './articleWizard'

const props = defineProps({
    // Wizard state.
    state: { type: Object, required: true },
    // Post the article is written into.
    postId: { type: Number, required: true },
    // Whether an extra is running.
    busy: { type: Boolean, default: false },
})

defineEmits(['retry', 'links-changed', 'links-requested', 'use-image', 'skip-image', 'another-image'])

const LABELS = {
    seo: __( 'SEO set-up', 'statute-seo' ),
    faq: __( 'FAQ', 'statute-seo' ),
    images: __( 'Images', 'statute-seo' ),
    links: __( 'Internal links', 'statute-seo' ),
}

const extras = computed(() => chosenExtras(props.state))

// Links change the saved post, so they wait until the other extras are finished and saved.
const linksReady = computed(() => extras.value.filter((extra) => extra !== 'links').every((extra) => !['pending', 'running'].includes(props.state.extras[extra])))

/**
 * Where an extra stands, in words.
 *
 * @since 1.0.0
 *
 * @param {string} extra Extra.
 * @returns {string} Status.
 */
function statusLabel(extra) {
    switch (props.state.extras[extra]) {
        case 'running':
            return __( 'Working…', 'statute-seo' )
        case 'done':
            return extra === 'images' ? __( 'Use the image, try again for another, or skip it.', 'statute-seo' ) : __( 'Done and saved', 'statute-seo' )
        case 'failed':
            return __( 'Not finished', 'statute-seo' )
        case 'unavailable':
            return __( 'AI images are not available yet. This step was skipped.', 'statute-seo' )
        default:
            return extra === 'links' && linksReady.value ? '' : __( 'Waiting', 'statute-seo' )
    }
}
</script>
