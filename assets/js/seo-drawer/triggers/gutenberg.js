/**
 * Statute SEO - Block editor trigger installer.
 *
 * Renders a Vue "Edit SEO" button into the Gutenberg header (.interface-
 * pinned-items, with .edit-post-header__settings / .editor-header__actions
 * fallbacks) via a MutationObserver so the button survives editor re-renders.
 *
 * @since 1.0.0
 */
import { createApp, h } from 'vue'
import { Button as AButton } from 'ant-design-vue'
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
        target.insertBefore(host, target.firstChild)
    }
    return host
}

function mountButton(host) {
    if (host._statuteSeoMounted) return
    host._statuteSeoMounted = true

    const dict = window.statuteSeoDrawer?.i18n || {}
    const label = dict['Edit SEO'] || 'Edit SEO'

    const app = createApp({
        render() {
            return h(
                AButton,
                {
                    type: 'text',
                    size: 'small',
                    onClick: () => {
                        const id = readPostIdFromWp()
                        const postType = readPostTypeFromWp()
                        if (!id) return
                        window.dispatchEvent(new CustomEvent('statute-seo:open', {
                            detail: { id, type: OBJECT_TYPES.POST, postType },
                        }))
                    },
                },
                () => label,
            )
        },
    })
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
