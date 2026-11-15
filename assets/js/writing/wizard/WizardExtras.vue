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
                <BusyProgress v-if="['seo', 'faq'].includes(extra) && state.extras[extra] === 'running'" :name="LABELS[extra]" />
                <p v-if="extra === 'seo' && state.extras.seo === 'done' && state.score !== null" class="dim awz-note">
                    {{ sprintf( /* translators: %d: SEO score out of 100 */ __( 'SEO score: %d / 100', 'statute-seo' ), state.score ) }}
                </p>
                <WizardImages
                    v-if="extra === 'images' && state.images.length"
                    :slots="state.images"
                    :busy="busy"
                    @use="(key, id) => $emit('use-image', key, id)"
                    @skip="(key) => $emit('skip-image', key)"
                    @another="(key) => $emit('another-image', key)"
                />
                <template v-if="extra === 'links' && open">
                    <p class="dim awz-note">{{ reviewNote }}</p>
                    <div :inert="busy || undefined">
                        <InternalLinksPanel :post-id="postId" saved @changed="$emit('links-changed')" @requested="$emit('links-requested')" @busy="(working) => $emit('links-busy', working)" />
                    </div>
                </template>
            </li>
        </ul>
    </div>
</template>

<script setup>
/**
 * Statute SEO - Article wizard, Extras step.
 *
 * SEO set-up and the FAQ run one after another, each with its own result
 * and Try again. Internal links follow once those are saved: the existing
 * link suggestions panel shows each suggestion for review, and inserts the
 * chosen links into the saved draft. Images come last, when the user goes
 * on from the links (or right away without links), and show their options
 * to pick from. While the SEO set-up or the FAQ is written, a progress bar
 * shows the time it has taken.
 *
 * @since 1.0.0
 */
import { computed } from 'vue'
import { __, sprintf } from '@wordpress/i18n'
import BusyProgress from '@/js/components/ui/BusyProgress.vue'
import InternalLinksPanel from '@/js/internal-links/InternalLinksPanel.vue'
import WizardImages from './WizardImages.vue'
import { chosenExtras, imagesWaitForLinks, linksOpen } from './articleWizard'

const props = defineProps({
    // Wizard state.
    state: { type: Object, required: true },
    // Post the article is written into.
    postId: { type: Number, required: true },
    // Whether an extra is running or the links panel is working; the links panel waits while another step runs.
    busy: { type: Boolean, default: false },
})

defineEmits(['retry', 'links-changed', 'links-requested', 'links-busy', 'use-image', 'skip-image', 'another-image'])

const LABELS = {
    seo: __( 'SEO set-up', 'statute-seo' ),
    faq: __( 'FAQ', 'statute-seo' ),
    images: __( 'Images', 'statute-seo' ),
    links: __( 'Internal links', 'statute-seo' ),
}

const extras = computed(() => chosenExtras(props.state))

// Links change the saved post, so they wait until the extras before them are saved, and close when the images start.
const open = computed(() => linksOpen(props.state))

const reviewNote = computed(() => (imagesWaitForLinks(props.state)
    ? __( 'Review each suggestion: Insert adds the link to the draft, Dismiss skips it. Then continue to the images.', 'statute-seo' )
    : __( 'Review each suggestion: Insert adds the link to the draft, Dismiss skips it.', 'statute-seo' )))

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
        case 'skipped':
            return __( 'Skipped', 'statute-seo' )
        case 'unavailable':
            return __( 'AI images are not available yet. This step was skipped.', 'statute-seo' )
        default:
            return extra === 'links' && open.value ? '' : __( 'Waiting', 'statute-seo' )
    }
}
</script>
