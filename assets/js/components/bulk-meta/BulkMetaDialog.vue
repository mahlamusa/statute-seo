<template>
    <div v-if="dialog.view" class="bmd-root">
        <div class="bmd-scrim" @click="close" />
        <section
            ref="panel"
            class="bmd"
            role="dialog"
            aria-modal="true"
            aria-labelledby="statute-seo-bmd-title"
            @keydown="onKeydown"
        >
            <header class="bmd__head">
                <div class="eyebrow">{{ __( 'AI titles and descriptions', 'statute-seo' ) }}</div>
                <h2 id="statute-seo-bmd-title" class="bmd__title">{{ title }}</h2>
                <p v-if="dialog.view === 'generate'" class="bmd__lead">
                    {{ __( 'Statute Cloud writes SEO titles and meta descriptions that pass the length and focus keyword checks. Empty fields are filled as soon as each result arrives; new values for fields that already have one wait for your review.', 'statute-seo' ) }}
                </p>
            </header>

            <BulkMetaForm v-if="dialog.view === 'generate'" :post-ids="dialog.postIds" @queued="onQueued">
                <template #secondary>
                    <button type="button" class="btn" @click="close">{{ __( 'Cancel', 'statute-seo' ) }}</button>
                </template>
            </BulkMetaForm>

            <template v-else>
                <BulkMetaReview @changed="changed = true" />
                <footer class="bmd__foot">
                    <button type="button" class="btn" @click="close">{{ __( 'Close', 'statute-seo' ) }}</button>
                </footer>
            </template>
        </section>
    </div>
</template>

<script setup>
/**
 * Statute SEO - Posts list dialog for bulk titles and descriptions.
 *
 * Generate view: the options and cost for the selected posts; once queued
 * the Posts list progress banner takes over. Review view: the suggestions
 * waiting for review. Mounted once in the drawer app; the Connect and
 * credits dialogs it may open are the drawer app's own.
 *
 * @since 1.0.0
 */
import { computed, nextTick, ref, watch } from 'vue'
import { __, _n, sprintf } from '@wordpress/i18n'
import { message } from 'ant-design-vue'
import BulkMetaForm from './BulkMetaForm.vue'
import BulkMetaReview from './BulkMetaReview.vue'
import { BULK_STARTED_EVENT } from '@/js/lib/bulkEvents'
import { closeBulkMetaDialog, useBulkMetaDialog } from '@/js/bulk-meta/useBulkMetaDialog'
import '@/css/z-index.css'

const FOCUSABLE = 'button:not([disabled]), input:not([disabled]), select:not([disabled]), [href], [tabindex]:not([tabindex="-1"])'

const dialog = useBulkMetaDialog()
const panel = ref(null)
const changed = ref(false)

let returnFocus = null

const title = computed(() => {
    if (dialog.view === 'review') return __( 'Review suggestions', 'statute-seo' )
    const count = dialog.postIds.length
    /* translators: %d: number of selected posts */
    return sprintf( _n( 'Generate for %d post', 'Generate for %d posts', count, 'statute-seo' ), count )
})

/**
 * Focusable elements inside the dialog.
 *
 * @returns {HTMLElement[]}
 */
function focusables() {
    return panel.value ? Array.from(panel.value.querySelectorAll(FOCUSABLE)) : []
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
        close()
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

/**
 * Close the dialog, give focus back and reload the list when posts changed.
 *
 * @returns {void}
 */
function close() {
    const reload = dialog.view === 'review' && changed.value
    closeBulkMetaDialog()
    changed.value = false
    if (reload) {
        window.location.reload()
        return
    }
    const target = returnFocus
    returnFocus = null
    if (target && typeof target.focus === 'function') nextTick(() => target.focus())
}

/**
 * Hand the queued run to the Posts list progress banner.
 *
 * @param {{queued: number}} result Queue response.
 * @returns {void}
 */
function onQueued(result) {
    const queued = Number((result && result.queued) || 0)
    /* translators: %d: number of posts queued */
    message.success(sprintf( _n( '%d post queued for titles and descriptions.', '%d posts queued for titles and descriptions.', queued, 'statute-seo' ), queued ))
    window.dispatchEvent(new CustomEvent(BULK_STARTED_EVENT))
    close()
}

watch(() => dialog.view, (view, previous) => {
    if (view && !previous) {
        returnFocus = document.activeElement
        nextTick(() => {
            const first = focusables()[0]
            if (first) first.focus()
        })
    }
})
</script>

<style scoped>
.bmd-root {
    position: fixed;
    inset: 0;
    z-index: var(--statute-seo-z-dialog);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 16px;
}
.bmd-scrim {
    position: absolute;
    inset: 0;
    background: color-mix(in oklab, var(--ink) 38%, transparent);
}
.bmd {
    position: relative;
    width: 100%;
    max-width: 560px;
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
.bmd__title {
    margin: 4px 0 0;
    font-family: var(--serif);
    font-size: 20px;
    color: var(--ink);
}
.bmd__lead {
    margin: 6px 0 0;
    font-size: 13px;
    line-height: 1.5;
    color: var(--ink-2);
}
.bmd__foot {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
}
</style>
