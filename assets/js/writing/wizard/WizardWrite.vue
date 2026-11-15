<template>
    <div class="awz-step">
        <p class="awz-status" role="status" aria-live="polite">{{ status }}</p>
        <BusyProgress v-if="state.writeStatus === 'writing' && !live" :name="status" />
        <ol class="awz-progress">
            <li v-for="(section, index) in state.outline" :key="section.key" :class="`is-${sectionState(index)}`">
                <span class="awz-progress__mark" aria-hidden="true">{{ MARKS[sectionState(index)] }}</span>
                <span>{{ section.heading }}</span>
                <span class="screen-reader-text">{{ STATE_LABELS[sectionState(index)] }}</span>
            </li>
        </ol>
        <div v-if="live" class="awz-live" aria-hidden="true">
            <div class="eyebrow">{{ live.heading }}</div>
            <p>{{ liveText }}</p>
        </div>
        <div v-if="canContinue" class="row awz-row">
            <button type="button" class="btn btn--sm" @click="$emit('continue')">{{ __( 'Continue writing', 'statute-seo' ) }}</button>
        </div>
        <div v-else-if="state.writeStatus === 'failed' || state.writeStatus === 'idle'" class="row awz-row">
            <button type="button" class="btn btn--sm" @click="$emit('retry')">{{ __( 'Try again', 'statute-seo' ) }}</button>
        </div>
    </div>
</template>

<script setup>
/**
 * Statute SEO - Article wizard, Write step.
 *
 * The outline as a progress list while the sections stream into the editor,
 * the section being written, and Continue writing after a stop (a new run
 * that starts at the next section). Until the first section starts, a
 * progress bar shows the time the run has taken.
 *
 * @since 1.0.0
 */
import { computed } from 'vue'
import { __, sprintf } from '@wordpress/i18n'
import BusyProgress from '@/js/components/ui/BusyProgress.vue'
import { htmlToText } from '../editorAdapter'
import { canContinueWriting } from './articleWizard'

const props = defineProps({
    // Wizard state.
    state: { type: Object, required: true },
    // The section being written, `{ index, heading, body }`, or null.
    live: { type: Object, default: null },
})

defineEmits(['continue', 'retry'])

const MARKS = { done: '✓', writing: '…', pending: '○' }
const STATE_LABELS = {
    done: __( 'written', 'statute-seo' ),
    writing: __( 'being written', 'statute-seo' ),
    pending: __( 'not written yet', 'statute-seo' ),
}

const canContinue = computed(() => canContinueWriting(props.state))

// Only the end of a long section, so the preview stays readable.
const liveText = computed(() => (props.live ? htmlToText(props.live.body).slice(-600) : ''))

const status = computed(() => {
    const count = props.state.outline.length
    switch (props.state.writeStatus) {
        case 'writing':
            /* translators: 1: section number, 2: number of sections, 3: section heading */
            return props.live ? sprintf( __( 'Writing section %1$d of %2$d: %3$s', 'statute-seo' ), props.live.index + 1, count, props.live.heading ) : __( 'Starting to write…', 'statute-seo' )
        case 'done':
            return __( 'The article is written and saved as a draft.', 'statute-seo' )
        case 'stopped':
        case 'interrupted':
            return __( 'Writing stopped. What was written is in the post and saved as a draft.', 'statute-seo' )
        case 'failed':
            return __( 'Nothing was written. Try again.', 'statute-seo' )
        case 'idle':
            return __( 'Writing stopped before any text. Start again when you are ready.', 'statute-seo' )
        default:
            return ''
    }
})

/**
 * Where a section stands.
 *
 * @since 1.0.0
 *
 * @param {number} index Section index.
 * @returns {string} `done`, `writing` or `pending`.
 */
function sectionState(index) {
    if (props.state.written.some((section) => section.index === index)) return 'done'
    return props.live && props.live.index === index ? 'writing' : 'pending'
}
</script>
