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
 * @since 1.0.0 Replaced the plain "Edit SEO" Ant Button with the live chip.
 */
import { createApp, defineComponent, h, onMounted, onUnmounted, ref } from 'vue'
import { OBJECT_TYPES } from '../constants'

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

/**
 * Map a 0-100 score to its band — label + soft bg + ink tone.
 * Mirrors `ScoreChipRenderer::score_band` so the chip looks identical to
 * the one rendered in the post list table.
 */
function scoreBand(score) {
    if (score === null || score === undefined) {
        return { label: 'No data', tone: 'var(--ink-3, #7d8290)', soft: 'var(--surface-2, #f0f0f1)' }
    }
    if (score >= 90) return { label: 'Excellent', tone: 'var(--green, #1f8a5b)', soft: 'color-mix(in oklab, var(--green, #1f8a5b) 10%, transparent)' }
    if (score >= 70) return { label: 'Good',      tone: 'var(--green, #1f8a5b)', soft: 'color-mix(in oklab, var(--green, #1f8a5b) 8%, transparent)' }
    if (score >= 50) return { label: 'Needs work', tone: 'var(--gold, #c89020)', soft: 'color-mix(in oklab, var(--gold, #c89020) 12%, transparent)' }
    if (score >= 30) return { label: 'Poor',       tone: '#d97a2b',              soft: 'color-mix(in oklab, #d97a2b 12%, transparent)' }
    return                  { label: 'Critical',   tone: 'var(--red, #c83a3a)',  soft: 'color-mix(in oklab, var(--red, #c83a3a) 12%, transparent)' }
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
                        ? `SEO score ${score.value}. Open SEO drawer.`
                        : 'Open SEO drawer.',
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

export function installGutenbergTrigger() {
    if (!isEditScreen()) return

    if (tryMount()) return

    const observer = new MutationObserver(() => {
        if (tryMount()) {
            observer.disconnect()
        }
    })
    observer.observe(document.body, { childList: true, subtree: true })
}
