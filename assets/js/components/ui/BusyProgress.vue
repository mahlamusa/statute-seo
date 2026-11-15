<template>
    <div class="busy-progress">
        <p v-if="label" :id="labelId" class="busy-progress__label" role="status">{{ label }}</p>
        <div class="busy-progress__bar" role="progressbar" :aria-labelledby="label ? labelId : undefined" :aria-label="label ? undefined : name">
            <span class="busy-progress__fill" />
        </div>
        <p class="busy-progress__meta">
            <template v-if="hint">{{ hint }} </template>
            {{ sprintf( /* translators: %s: time since the work started, for example 0:42 */ __( '%s elapsed', 'statute-seo' ), formatElapsed( seconds ) ) }}
        </p>
    </div>
</template>

<script setup>
/**
 * Statute SEO - A progress bar for work of unknown length.
 *
 * An animated indeterminate bar, the stage the work is at, and the time
 * since the bar appeared, so a long wait does not look stuck. The stage label is
 * a polite live region, so pass one only when it changes a few times at
 * most and nothing else on screen announces the same; the elapsed time
 * sits outside it, so it is never read out every second. With reduced
 * motion the bar stands still and the elapsed time shows the progress.
 *
 * @since 1.0.0
 */
import { computed, onBeforeUnmount, ref } from 'vue'
import { __, sprintf } from '@wordpress/i18n'
import { formatElapsed } from '@/js/lib/elapsed'

defineProps({
    // The stage in words, shown and announced; leave empty when the caller already announces it.
    label: { type: String, default: '' },
    // The bar's accessible name when there is no label.
    name: { type: String, default: '' },
    // A note that does not change, shown before the elapsed time.
    hint: { type: String, default: '' },
})

// The label names the bar, so the stage is not read twice. Unique on the page: the drawer and the wizard are separate Vue apps.
const labelId = `statute-seo-busy-${Math.random().toString(36).slice(2, 10)}`
const started = Date.now()
const now = ref(started)
const timer = setInterval(() => {
    now.value = Date.now()
}, 1000)

onBeforeUnmount(() => clearInterval(timer))

const seconds = computed(() => (now.value - started) / 1000)
</script>

<style scoped>
.busy-progress {
    display: flex;
    flex-direction: column;
    gap: 6px;
    margin: 0;
    padding: 10px 12px;
    background: var(--surface-2, #ecebe5);
    border-radius: var(--radius, 6px);
}
.busy-progress__label,
.busy-progress__meta {
    margin: 0;
}
.busy-progress__meta {
    font-size: 12px;
    color: var(--ink-3, #708090);
}
.busy-progress__bar {
    position: relative;
    height: 4px;
    overflow: hidden;
    border-radius: 2px;
    background: var(--line, #d8d4c8);
}
.busy-progress__fill {
    position: absolute;
    inset: 0 auto 0 0;
    width: 30%;
    border-radius: 2px;
    background: var(--accent, #002147);
    animation: statute-busy-progress 1.4s ease-in-out infinite;
}
@keyframes statute-busy-progress {
    from { transform: translateX(-100%); }
    to { transform: translateX(340%); }
}
@media (prefers-reduced-motion: reduce) {
    .busy-progress__fill {
        width: 100%;
        opacity: 0.35;
        animation: none;
    }
}
</style>
