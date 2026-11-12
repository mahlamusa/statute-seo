/**
 * Statute SEO - Watch a single-post optimize until it finishes, drawer open or not.
 *
 * The drawer AI tab unmounts when the drawer closes or another tab opens, so
 * its own poller would stop and an optimize that finishes later would leave
 * the post editor holding the old content, which the next save writes back.
 * One watcher is shared by the whole page instead: the AI tab shows the
 * outcome while it is open, and otherwise the page reloads a clean editor or
 * shows a notice asking the user to reload. A run that left the post content
 * as it was only shows its message, since the editor still holds the current
 * content. Used by the drawer AI tab.
 *
 * @since 1.0.0
 */
import { effectScope, watch } from 'vue'
import { __ } from '@wordpress/i18n'
import { useJobResult } from '@/js/composables/useJobResult'
import { refreshCloudContext } from '@/js/cloud/cloudContext'
import { fetchOptimizeStatus } from './api'
import { useDrawerStore } from './store'
import { editorReloadAction } from './editorReload'

export const RELOAD_HINT = __( 'Reload this page before you keep editing, otherwise saving the post would overwrite the changes.', 'statute-seo' )

const NOTICE_ID = 'statute-seo-optimize-reload'

/**
 * What to tell the user about a completed optimize.
 *
 * The server sends a message with a completed status when it could not
 * apply everything, such as content edits dropped because the post changed
 * while the AI worked; otherwise every change was applied.
 *
 * @since 1.0.0
 *
 * @param {Object|null} status Completed optimize status from the server.
 * @returns {string} The server message, or the applied text when there is none.
 */
export function optimizeDoneMessage(status) {
    return (status && status.message) || __( 'The AI changes were applied.', 'statute-seo' )
}

let shared = null

/**
 * How the page should catch up after an optimize completed.
 *
 * A completion with a message did not change the post content (its edits
 * were dropped because the post changed while the AI worked), so the editor
 * still holds the current content and only the message is shown. Any other
 * completion follows {@see editorReloadAction}.
 *
 * @since 1.0.0
 *
 * @param {number}      id          Post ID.
 * @param {Object|null} status      Completed optimize status from the server.
 * @param {boolean}     drawerDirty Whether the drawer holds unsaved SEO field edits.
 * @returns {string} notice to only show the message, reload, hint, or an empty string when no editor shows the post.
 */
export function completionAction(id, status, drawerDirty) {
    return status && status.message ? 'notice' : editorReloadAction(id, drawerDirty)
}

/**
 * Create an optimize watcher.
 *
 * A completion is handed to the attached handler (the open AI tab) or, when
 * none is attached, to onDone. A completion only counts for a run started or
 * resumed on this page load, so an optimize finished before the page loaded
 * triggers nothing.
 *
 * The poller and the completion watch live in their own detached effect
 * scope, so creating the watcher from a component (the AI tab) does not tie
 * them to it: they keep running after the component unmounts.
 *
 * @since 1.0.0
 *
 * @param {Function} fetchStatus Returns a Promise of a post's optimize status; receives the post ID.
 * @param {Function} onDone      Called with the post ID and the completed status when a run completes and no handler is attached.
 * @param {Object}   [options]   Extra useJobResult options, such as intervalMs and maxAttempts.
 * @returns {{job: Object, postId: Function, start: Function, stop: Function, catchUp: Function, attach: Function}}
 */
export function createOptimizeWatch(fetchStatus, onDone, options = {}) {
    const scope = effectScope(true)
    const job = scope.run(() => useJobResult({ fetchStatus, ...options }))
    let pending = 0
    let handler = null

    /**
     * Hand a completed run to the AI tab or to onDone, once.
     *
     * @since 1.0.0
     *
     * @param {number} id     Post ID.
     * @param {Object} status Completed optimize status from the server.
     * @returns {void}
     */
    function complete(id, status) {
        const notify = handler || onDone
        pending = 0
        notify(id, status)
    }

    scope.run(() => watch(job.status, (status) => {
        if (status === 'completed' && pending) complete(pending, job.result.value)
    }, { flush: 'sync' }))

    return {
        job,

        /**
         * Post whose optimize this page waits for, or 0.
         *
         * @since 1.0.0
         *
         * @returns {number} Post ID.
         */
        postId() {
            return pending
        },

        /**
         * Start (or resume) watching a post's queued optimize.
         *
         * @since 1.0.0
         *
         * @param {number} id Post ID.
         * @returns {void}
         */
        start(id) {
            pending = id
            job.start(id)
        },

        /**
         * Stop watching; a running job keeps going on the server.
         *
         * @since 1.0.0
         *
         * @returns {void}
         */
        stop() {
            pending = 0
            job.stop()
        },

        /**
         * Treat a fetched completed status as the completion of the watched run.
         *
         * Covers a run whose polling stopped first, such as after a timeout.
         *
         * @since 1.0.0
         *
         * @param {number} id     Post ID the status belongs to.
         * @param {Object} status Optimize status from the server.
         * @returns {boolean} True when the status completed the watched run.
         */
        catchUp(id, status) {
            if (!status || status.status !== 'completed' || !pending || pending !== id || job.polling.value) return false
            complete(id, status)
            return true
        },

        /**
         * Show completions in the AI tab while it is open.
         *
         * @since 1.0.0
         *
         * @param {Function} fn Called with the post ID and the completed status when a run completes.
         * @returns {Function} Detach; call it when the tab unmounts.
         */
        attach(fn) {
            handler = fn
            return () => {
                if (handler === fn) handler = null
            }
        },
    }
}

/**
 * Show an optimize notice, in the block editor notices or as an admin notice.
 *
 * @since 1.0.0
 *
 * @param {string}  text       Notice text.
 * @param {boolean} withReload Whether to offer a Reload button.
 * @returns {void}
 */
export function showOptimizeNotice(text, withReload) {
    const data    = window.wp && window.wp.data
    const notices = document.body.classList.contains('block-editor-page') && data && typeof data.dispatch === 'function'
        ? data.dispatch('core/notices')
        : null
    if (notices && typeof notices.createNotice === 'function') {
        notices.createNotice('warning', text, {
            id: NOTICE_ID,
            isDismissible: true,
            actions: withReload ? [{ label: __( 'Reload', 'statute-seo' ), onClick: () => window.location.reload() }] : [],
        })
        return
    }
    // The classic edit screen marks the end of its heading with this element.
    const anchor = document.querySelector('.wp-header-end')
    if (!anchor) return
    const old = document.getElementById(NOTICE_ID)
    if (old) old.remove()
    const notice = document.createElement('div')
    notice.id = NOTICE_ID
    notice.className = 'notice notice-warning'
    const p = document.createElement('p')
    p.textContent = text
    if (withReload) {
        p.textContent = text + ' '
        const button = document.createElement('button')
        button.type = 'button'
        button.className = 'button-link'
        button.textContent = __( 'Reload', 'statute-seo' )
        button.addEventListener('click', () => window.location.reload())
        p.appendChild(button)
    }
    notice.appendChild(p)
    anchor.after(notice)
}

/**
 * Bring the page up to date after an optimize finished while the AI tab was closed.
 *
 * @since 1.0.0
 *
 * @param {number} id     Post ID.
 * @param {Object} status Completed optimize status from the server.
 * @returns {void}
 */
function catchUpInBackground(id, status) {
    const store = useDrawerStore()
    refreshCloudContext(true)
    if (store.isOpen) store.refresh()
    const action = completionAction(id, status, store.dirty)
    if (action === 'notice') {
        showOptimizeNotice(optimizeDoneMessage(status), false)
    } else if (action === 'reload') {
        window.location.reload()
    } else if (action === 'hint') {
        showOptimizeNotice(optimizeDoneMessage(status) + ' ' + RELOAD_HINT, true)
    }
}

/**
 * The optimize watcher shared by the whole page.
 *
 * @since 1.0.0
 *
 * @returns {ReturnType<typeof createOptimizeWatch>} The shared watcher.
 */
export function optimizeWatch() {
    if (!shared) shared = createOptimizeWatch(fetchOptimizeStatus, catchUpInBackground)
    return shared
}
