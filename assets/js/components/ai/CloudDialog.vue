<template>
    <div v-if="open" class="cdlg-root">
        <div class="cdlg-scrim" @click="emit('close')" />
        <section
            ref="dialog"
            class="cdlg"
            role="dialog"
            aria-modal="true"
            :aria-labelledby="titleId"
            @keydown="onKeydown"
        >
            <header>
                <div class="eyebrow">{{ eyebrow }}</div>
                <h2 :id="titleId" class="cdlg__title">{{ title }}</h2>
            </header>
            <div class="cdlg__body">
                <slot />
            </div>
            <footer class="cdlg__foot">
                <slot name="actions" />
            </footer>
        </section>
    </div>
</template>

<script setup>
/**
 * Statute SEO - Frame shared by the Connect and credits dialogs.
 *
 * Scrim, focus trap, Escape to close and focus return, following the
 * optimize scope modal. Used by ConnectDialog and CreditsDialog only.
 *
 * @since 1.0.0
 */
import { nextTick, ref, watch } from 'vue'
import '@/css/z-index.css'

const props = defineProps({
    open: { type: Boolean, default: false },
    eyebrow: { type: String, default: '' },
    title: { type: String, required: true },
    titleId: { type: String, required: true },
})

const emit = defineEmits(['close'])

const FOCUSABLE = 'button:not([disabled]), input:not([disabled]), [href], [tabindex]:not([tabindex="-1"])'

const dialog = ref(null)
let returnFocus = null

/**
 * Focusable elements inside the dialog.
 *
 * @returns {HTMLElement[]}
 */
function focusables() {
    return dialog.value ? Array.from(dialog.value.querySelectorAll(FOCUSABLE)) : []
}

/**
 * Close on Escape and keep Tab focus inside the dialog.
 *
 * @param {KeyboardEvent} event Key event.
 * @returns {void}
 */
function onKeydown(event) {
    if (event.key === 'Escape') {
        event.preventDefault()
        event.stopPropagation()
        emit('close')
        return
    }
    if (event.key !== 'Tab') return

    const items = focusables()
    if (!items.length) return
    const first = items[0]
    const last = items[items.length - 1]
    if (event.shiftKey && document.activeElement === first) {
        event.preventDefault()
        last.focus()
    } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault()
        first.focus()
    }
}

watch(() => props.open, (open) => {
    if (open) {
        returnFocus = document.activeElement
        nextTick(() => {
            const first = focusables()[0]
            if (first) first.focus()
        })
        return
    }
    const target = returnFocus
    returnFocus = null
    if (target && typeof target.focus === 'function') {
        nextTick(() => target.focus())
    }
})
</script>

<style scoped>
.cdlg-root {
    position: fixed;
    inset: 0;
    z-index: var(--statute-seo-z-dialog-raised);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 16px;
}
.cdlg-scrim {
    position: absolute;
    inset: 0;
    background: color-mix(in oklab, var(--ink) 38%, transparent);
}
.cdlg {
    position: relative;
    width: 100%;
    max-width: 440px;
    max-height: calc(100vh - 32px);
    overflow-y: auto;
    background: var(--surface);
    color: var(--ink);
    border: 1px solid var(--line);
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow-lg);
    padding: 20px;
    display: flex;
    flex-direction: column;
    gap: 14px;
}
.cdlg__title {
    margin: 4px 0 0;
    font-family: var(--serif);
    font-size: 20px;
    color: var(--ink);
}
.cdlg__body {
    font-size: 13px;
    line-height: 1.5;
    color: var(--ink-2);
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.cdlg__body :deep(p) {
    margin: 0;
}
.cdlg__foot {
    display: flex;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 8px;
}
</style>
