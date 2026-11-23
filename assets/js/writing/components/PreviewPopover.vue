<template>
    <section
        class="preview-popover"
        role="dialog"
        :aria-label="__( 'AI preview', 'statute-seo' )"
        @keydown.esc.stop.prevent="$emit('discard')"
    >
        <header class="preview-popover__head">
            <span class="eyebrow">{{ tierLabel }}</span>
            <span v-if="meta" class="preview-popover__meta dim">{{ meta }}</span>
        </header>

        <!-- Visible text; screen readers get the sentence announcements below instead of every token. -->
        <div class="preview-popover__text" :aria-hidden="streaming ? 'true' : 'false'">{{ text }}<span v-if="streaming" class="preview-popover__caret" /></div>
        <div class="preview-popover__live" role="status" aria-live="polite" aria-atomic="false">{{ announcement }}</div>

        <footer class="preview-popover__actions">
            <button v-if="replaceable && hasText" ref="firstButton" type="button" class="btn btn--accent btn--sm" :disabled="!canApply" @click="$emit('replace')">
                {{ __( 'Replace', 'statute-seo' ) }}
            </button>
            <button v-if="hasText" ref="insertButton" type="button" class="btn btn--sm" :class="{ 'btn--accent': !replaceable }" :disabled="!canApply" @click="$emit('insert-below')">
                {{ __( 'Insert below', 'statute-seo' ) }}
            </button>
            <button type="button" class="btn btn--sm" :disabled="streaming" @click="$emit('try-again')">
                {{ __( 'Try again', 'statute-seo' ) }}
            </button>
            <button type="button" class="btn btn--ghost btn--sm" @click="$emit('discard')">
                {{ __( 'Discard', 'statute-seo' ) }}
            </button>
        </footer>
    </section>
</template>

<script setup>
/**
 * Statute SEO - The preview of AI text before it goes into the post.
 *
 * Shows the output as it streams, with the tier, the estimated credits before
 * and the actual credits after, and four buttons: Replace, Insert below, Try
 * again and Discard (no Replace when the output only adds text, and neither Replace nor Insert
 * below while there is no text, so a run that failed, stopped or finished
 * before writing anything offers only Try again and Discard). Nothing changes in the post until the user picks Replace
 * or Insert below. Esc discards; the parent returns focus to where the user
 * was. Screen readers hear one announcement per finished sentence in a polite
 * live region, not one per token. Used by the inline commands, the writing
 * tools and the drawer Write tab; the parent places it next to the selection.
 *
 * @since 1.0.0
 */
import { computed, onMounted, ref, watch } from 'vue'
import { __, _n, sprintf } from '@wordpress/i18n'
import { createSentenceAnnouncer } from '../previewState'
import { aboutCreditsLabel } from '../estimate'

const props = defineProps({
    // Output so far.
    text: { type: String, default: '' },
    // Whether text is still arriving.
    streaming: { type: Boolean, default: false },
    // `standard` or `premium`.
    tier: { type: String, default: 'standard' },
    // Credit range estimated before the run, `{ min, max }`, or null when unknown.
    estimate: { type: Object, default: null },
    // Credits charged, once the run is done; null while it runs.
    credits: { type: Number, default: null },
    // Whether the output can replace the selection; Continue writing only adds text.
    replaceable: { type: Boolean, default: true },
})

defineEmits(['replace', 'insert-below', 'try-again', 'discard'])

let announcer = createSentenceAnnouncer()
const announcement = ref('')
const firstButton = ref(null)
const insertButton = ref(null)

const tierLabel = computed(() => (props.tier === 'premium' ? __( 'Premium', 'statute-seo' ) : __( 'Standard', 'statute-seo' )))
const hasText = computed(() => props.text.trim() !== '')
const canApply = computed(() => !props.streaming && hasText.value)

const meta = computed(() => {
    if (props.credits !== null) {
        /* translators: %d: credits the run cost */
        return sprintf( _n( '%d credit used', '%d credits used', props.credits, 'statute-seo' ), props.credits )
    }
    return aboutCreditsLabel(props.estimate)
})

// Announce each finished sentence, and the last unfinished one when the stream ends.
watch(
    () => props.text,
    (text) => {
        // A new run starts from an empty text, so its sentences are announced from the start.
        if (text === '') announcer = createSentenceAnnouncer()
        announcement.value = text === '' ? '' : announcer.next(text).join(' ') || announcement.value
    },
)
watch(
    () => props.streaming,
    (streaming, was) => {
        if (was && !streaming) announcement.value = announcer.rest(props.text) || announcement.value
    },
)

onMounted(() => {
    const button = firstButton.value || insertButton.value
    if (button) button.focus({ preventScroll: true })
})
</script>

<style scoped>
.preview-popover {
    border: 1px solid var(--border, #d0d5dd);
    border-radius: 8px;
    background: var(--surface, #fff);
    padding: 12px;
    max-width: 100%;
}
.preview-popover__head {
    display: flex;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 8px;
}
.preview-popover__meta {
    font-size: 12px;
}
.preview-popover__text {
    white-space: pre-wrap;
    overflow-wrap: anywhere;
    max-height: 280px;
    overflow-y: auto;
    font-size: 13.5px;
    line-height: 1.55;
}
.preview-popover__caret {
    display: inline-block;
    width: 6px;
    height: 1em;
    margin-left: 2px;
    vertical-align: text-bottom;
    background: currentColor;
    animation: statute-preview-blink 1s steps(2) infinite;
}
.preview-popover__live {
    position: absolute;
    width: 1px;
    height: 1px;
    overflow: hidden;
    clip: rect(0 0 0 0);
    white-space: nowrap;
}
.preview-popover__actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 12px;
}
@keyframes statute-preview-blink {
    to { visibility: hidden; }
}
@media (prefers-reduced-motion: reduce) {
    .preview-popover__caret { animation: none; }
}
</style>
