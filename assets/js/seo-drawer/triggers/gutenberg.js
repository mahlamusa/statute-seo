/**
 * Statute SEO - Block editor trigger installer.
 *
 * Renders the unified SEO score chip into the Gutenberg header
 * (.interface-pinned-items, with .edit-post-header__settings /
 * .editor-header__actions fallbacks) via a MutationObserver so the chip
 * survives editor re-renders.
 *
 * The chip fetches the current SEO score from /seo-score on mount, listens
 * for `statute-seo:saved` events to refresh after each drawer save, and
 * also re-fetches after the post itself is saved in the editor (so a save
 * via the WP "Update" button still updates the chip).
 *
 * @since 1.0.0
 */
import { createApp, defineComponent, h, onMounted, onUnmounted, ref } from 'vue'
import { __, sprintf } from '@wordpress/i18n'
import { OBJECT_TYPES } from '../constants'
import { scoreBand } from '@/js/lib/scoreBands'

const HOST_ID = 'statute-seo-gutenberg-trigger'
const POST_TYPE_SELECTOR = '#post_type, [name="post_type"]'
const EDIT_SCREEN_BODY_CLASSES = ['block-editor-page', 'post-php', 'post-new-php']

function readPostIdFromWp() {
    try {
        return window.wp?.data?.select('core/editor')?.getCurrentPostId?.() || 0
    } catch (_) {
        return 0
    }
}

function readPostTypeFromWp() {
    try {
        const fromStore = window.wp?.data?.select('core/editor')?.getCurrentPostType?.()
        if (fromStore) return fromStore
    } catch (_) {
        // wp.data not ready — fall through to DOM lookup.
    }
    const fallback = document.querySelector(POST_TYPE_SELECTOR)
    return fallback ? fallback.value : ''
}

function restRoot() {
    const cfg = window.statuteSeoDrawer || {}
    const base = cfg.restUrl || '/wp-json/statute-seo/v1/'
    return base.replace(/\/?$/, '/')
}

function nonce() {
    return (window.statuteSeoDrawer || {}).nonce || ''
}

const ScoreChip = defineComponent({
    setup() {
        const score = ref(null)

        async function fetchScore() {
            const id = readPostIdFromWp()
            if (!id) return
            try {
                const res = await fetch(`${restRoot()}posts/${id}/seo-score`, {
                    credentials: 'same-origin',
                    headers: { 'X-WP-Nonce': nonce() },
                })
                if (!res.ok) return
                const data = await res.json()
                if (data && typeof data.score === 'number') {
                    score.value = data.score
                }
            } catch (_) {
                // Silent — leave the chip in its previous (or "No data") state.
            }
        }

        function onSaved(e) {
            // The drawer broadcasts the freshly-persisted score on each save.
            if (e.detail && typeof e.detail.score === 'number') {
                score.value = e.detail.score
                return
            }
            fetchScore()
        }

        let unsubscribePostSave = null
        onMounted(() => {
            fetchScore()
            window.addEventListener('statute-seo:saved', onSaved)
            // Also refresh after the editor's own "Update" button finishes saving.
            try {
                const data = window.wp?.data
                let wasSaving = false
                unsubscribePostSave = data?.subscribe?.(() => {
                    const saving = data.select('core/editor')?.isSavingPost?.()
                    const autosave = data.select('core/editor')?.isAutosavingPost?.()
                    if (wasSaving && !saving && !autosave) {
                        fetchScore()
                    }
                    wasSaving = saving || false
                })
            } catch (_) {
                // wp.data not available — only event-driven refresh.
            }
        })

        onUnmounted(() => {
            window.removeEventListener('statute-seo:saved', onSaved)
            if (typeof unsubscribePostSave === 'function') unsubscribePostSave()
        })

        function open() {
            const id = readPostIdFromWp()
            const postType = readPostTypeFromWp()
            if (!id) return
            window.dispatchEvent(new CustomEvent('statute-seo:open', {
                detail: { id, type: OBJECT_TYPES.POST, postType },
            }))
        }

        return () => {
            const band = scoreBand(score.value)
            const num = score.value !== null ? String(score.value) : '—'
            const dim = 16
            const stroke = 2.5
            const radius = (dim - stroke) / 2
            const circ = 2 * Math.PI * radius
            const value = score.value === null ? 0 : Math.max(0, Math.min(100, score.value))
            const offset = circ * (1 - value / 100)
            const center = dim / 2

            return h(
                'button',
                {
                    type: 'button',
                    class: 'statute-seo-trigger statute-seo-score-chip',
                    'aria-label': score.value !== null
                        /* translators: %d: SEO score 0-100. */
                        ? sprintf(__('SEO score %d. Open SEO drawer.', 'statute-seo'), score.value)
                        : __('Open SEO drawer.', 'statute-seo'),
                    style: {
                        background: band.soft,
                        color: band.tone,
                        borderColor: `color-mix(in oklab, ${band.tone} 28%, transparent)`,
                    },
                    onClick: open,
                },
                [
                    h('span', { class: 'statute-seo-score-chip__ring' }, [
                        h('svg', { width: dim, height: dim, 'aria-hidden': 'true' }, [
                            h('circle', { cx: center, cy: center, r: radius, stroke: 'currentColor', 'stroke-opacity': '0.18', 'stroke-width': stroke, fill: 'none' }),
                            h('circle', { cx: center, cy: center, r: radius, stroke: 'currentColor', 'stroke-width': stroke, fill: 'none', 'stroke-linecap': 'round', 'stroke-dasharray': circ, 'stroke-dashoffset': offset, transform: `rotate(-90 ${center} ${center})` }),
                        ]),
                    ]),
                    h('span', { class: 'statute-seo-score-chip__num' }, num),
                    h('span', { class: 'statute-seo-score-chip__lbl' }, band.label),
                ],
            )
        }
    },
})

function findHostTarget() {
    const candidates = [
        '.interface-pinned-items',
        '.edit-post-header__settings',
        '.editor-header__actions',
        '.edit-site-header__actions',
    ]
    for (const selector of candidates) {
        const node = document.querySelector(selector)
        if (node) return node
    }
    return null
}

function ensureHost(target) {
    let host = document.getElementById(HOST_ID)
    if (host && host.parentElement !== target) {
        target.insertBefore(host, target.firstChild)
    }
    if (!host) {
        host = document.createElement('div')
        host.id = HOST_ID
        host.style.display = 'inline-flex'
        host.style.marginRight = '8px'
        target.insertBefore(host, target.firstChild)
    }
    return host
}

function mountButton(host) {
    if (host._statuteSeoMounted) return
    host._statuteSeoMounted = true
    const app = createApp(ScoreChip)
    app.mount(host)
}

function tryMount() {
    const target = findHostTarget()
    if (!target) return false
    mountButton(ensureHost(target))
    return true
}

function isEditScreen() {
    const cls = document.body?.classList
    if (!cls) return false
    return EDIT_SCREEN_BODY_CLASSES.some((name) => cls.contains(name))
}

/**
 * Mount the score chip into the block editor header.
 *
 * Only on post edit screens, and only for users who may use the SEO drawer.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
export function installGutenbergTrigger() {
    if (!isEditScreen()) return
    // The chip reads and opens through routes that need the Content Optimizer
    // capability or manage_options; without them it would only show No data.
    if (!(window.statuteSeoDrawer || {}).canOptimize) return

    if (tryMount()) return

    const observer = new MutationObserver(() => {
        if (tryMount()) {
            observer.disconnect()
        }
    })
    observer.observe(document.body, { childList: true, subtree: true })
}
