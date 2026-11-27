/**
 * Tests for the bulk progress banner of the Licensio Knowledge Base Articles app.
 *
 * @vitest-environment jsdom
 *
 * @since 1.0.0
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createApp, h, nextTick, reactive } from 'vue'
import { BANNER_ID, BULK_POLL_MS } from '@/js/lib/bulkBanner'
import { BULK_STARTED_EVENT } from '@/js/lib/bulkEvents'
import { installArticleBulkBanner, mountArticleBanner, rememberContext, refreshRows } from '@/js/integrations/articleBulkBanner'
import { articleBulkActions } from '@/js/integrations/articleBulkActions'

const CONFIG = { restUrl: '/wp-json/statute-seo/v1/', nonce: 'n', bulkActive: true }

/**
 * Let pending promises settle.
 *
 * @returns {Promise<void>}
 */
async function settle() {
    for (let i = 0; i < 10; i++) await Promise.resolve()
}

/**
 * Mount a stand-in of the Articles app page: the KB shell, the sticky
 * header, the page title, an error alert shown on demand, the toolbar, the
 * bulk bar and the list rows.
 *
 * @returns {{state: Object, unmount: function}} The page state and teardown.
 */
function articlesPage() {
    document.body.innerHTML = '<div class="wrap lkb-wrap"><hr class="wp-header-end"><div id="licensio-kb-articles" class="lkb-page"></div></div>'
    const state = reactive({ error: '', rows: [1, 2, 3] })
    const app = createApp({
        render: () =>
            h('div', { class: 'lkb-page licensio-kb-articles' }, [
                h('header', { class: 'lkb-header' }),
                h('div', { id: 'lkb-main', class: 'lkb-page__body' }, [
                    h('div', { class: 'lkb-page__head' }, [h('h1', { class: 'lkb-page__title' }, 'Articles')]),
                    state.error ? h('div', { class: 'lkb-alert' }, state.error) : null,
                    h('div', { class: 'lkb-toolbar' }),
                    h('div', { class: 'lkb-bulk' }),
                    h('table', state.rows.map((id) => h('tr', { key: id, 'data-id': id }))),
                ]),
            ]),
    })
    app.mount('#licensio-kb-articles')
    return { state, unmount: () => app.unmount() }
}

// Window listeners added during a test, removed after it.
let added = []

beforeEach(() => {
    added = []
    const add = window.addEventListener.bind(window)
    vi.spyOn(window, 'addEventListener').mockImplementation((type, listener, options) => {
        added.push([type, listener])
        add(type, listener, options)
    })
    vi.useFakeTimers()
    window.fetch = vi.fn()
})

afterEach(() => {
    vi.useRealTimers()
    vi.restoreAllMocks()
    added.forEach(([type, listener]) => window.removeEventListener(type, listener))
    rememberContext({ refresh: () => {} })
})

describe('mountArticleBanner', () => {
    it('puts the banner below the page title, above the toolbar, bulk bar and list', () => {
        const page = articlesPage()
        const el = document.createElement('div')

        mountArticleBanner(el)

        expect(el.parentElement.id).toBe('lkb-main')
        expect(el.previousElementSibling.classList.contains('lkb-page__head')).toBe(true)
        expect(el.nextElementSibling.classList.contains('lkb-toolbar')).toBe(true)
        // Not inside or above the sticky header.
        expect(document.querySelector('.lkb-header').contains(el)).toBe(false)
        page.unmount()
    })

    it('goes below the header marker before the app has rendered', () => {
        document.body.innerHTML = '<div class="wrap"><hr class="wp-header-end"><div id="licensio-kb-articles"></div></div>'
        const el = document.createElement('div')

        mountArticleBanner(el)

        expect(el.previousElementSibling.classList.contains('wp-header-end')).toBe(true)
    })
})

describe('row refresh', () => {
    it('refreshes rows through the context the column cells or bulk actions passed on', async () => {
        const fromRun = { refresh: vi.fn(), clearSelection: vi.fn() }
        const target = new EventTarget()
        target.addEventListener('statute-seo:bulk', (event) => {
            event.preventDefault()
        })
        await articleBulkActions({ singular: 'Article', plural: 'Articles' }, target)['statute-seo/meta'].run([4], fromRun)

        refreshRows([4, 5])

        expect(fromRun.refresh).toHaveBeenCalledWith([4, 5])

        const fromCell = { refresh: vi.fn() }
        rememberContext(fromCell)
        refreshRows([6])
        expect(fromCell.refresh).toHaveBeenCalledWith([6])
        expect(fromRun.refresh).toHaveBeenCalledTimes(1)
    })
})

describe('installArticleBulkBanner', () => {
    it('does nothing on the KB screens without the banner data', () => {
        expect(installArticleBulkBanner(undefined)).toBe(false)
        expect(window.fetch).not.toHaveBeenCalled()
    })

    it('shows a recorded run in the app page, keeps it through app re-renders and refreshes the saved rows', async () => {
        const page = articlesPage()
        const ctx = { refresh: vi.fn() }
        rememberContext(ctx)
        const running = (statuses, extra = {}) => ({
            batches: [{ batch_id: 'b-1', kind: 'meta', active: true, total: 3, completed: Object.keys(statuses).length, review: 0, failed: 0, content_kept: 0, post_statuses: statuses, ...extra }],
        })
        const bodies = [
            running({}),
            running({ 1: 'completed' }),
            running({ 1: 'completed', 2: 'completed', 3: 'review' }, { active: false, completed: 2, review: 1 }),
        ]
        window.fetch.mockImplementation(() => Promise.resolve({ ok: true, json: () => Promise.resolve(bodies.shift()) }))

        expect(installArticleBulkBanner(CONFIG)).toBe(true)
        await settle()

        const banner = document.getElementById(BANNER_ID)
        expect(banner.parentElement.id).toBe('lkb-main')

        // The app shows its error alert and reloads the list: the banner stays put.
        page.state.error = 'Could not load.'
        page.state.rows = [3, 4]
        await nextTick()
        expect(document.getElementById(BANNER_ID)).toBe(banner)
        expect(banner.previousElementSibling.classList.contains('lkb-page__head')).toBe(true)
        page.state.error = ''
        await nextTick()
        expect(document.getElementById(BANNER_ID)).toBe(banner)

        await vi.advanceTimersByTimeAsync(BULK_POLL_MS)
        expect(ctx.refresh).toHaveBeenLastCalledWith([1])

        await vi.advanceTimersByTimeAsync(BULK_POLL_MS)
        expect(ctx.refresh).toHaveBeenLastCalledWith([2])
        const line = banner.querySelector('.statute-seo-bulk-progress')
        expect(line.querySelector('.statute-seo-bulk-progress__title').textContent).toBe('Titles and descriptions ready for review')
        expect(line.querySelector('.statute-seo-bulk-progress__review')).not.toBeNull()
        // Rows refresh in place, so no page reload is offered.
        expect(line.querySelector('.statute-seo-bulk-progress__reload')).toBeNull()
        page.unmount()
    })

    it('offers the review list in the app page when suggestions wait from an earlier run', () => {
        const page = articlesPage()

        installArticleBulkBanner({ ...CONFIG, bulkActive: false, reviewWaiting: true })

        const banner = document.getElementById(BANNER_ID)
        expect(window.fetch).not.toHaveBeenCalled()
        expect(banner.previousElementSibling.classList.contains('lkb-page__head')).toBe(true)
        expect(banner.querySelector('.statute-seo-bulk-waiting .statute-seo-bulk-progress__review')).not.toBeNull()
        page.unmount()
    })

    it('starts polling as soon as the app queues an optimize run', async () => {
        const page = articlesPage()
        window.fetch.mockImplementation(() => Promise.resolve({
            ok: true,
            json: () => Promise.resolve({ batches: [{ batch_id: 'o-1', kind: 'optimize', active: true, total: 2, completed: 0, review: 0, failed: 0, content_kept: 0, post_statuses: {} }] }),
        }))
        installArticleBulkBanner({ ...CONFIG, bulkActive: false, reviewWaiting: false })
        expect(document.getElementById(BANNER_ID)).toBeNull()

        window.dispatchEvent(new CustomEvent(BULK_STARTED_EVENT))
        await settle()

        expect(document.querySelectorAll(`#${BANNER_ID}`)).toHaveLength(1)
        expect(document.querySelector(`#${BANNER_ID} .statute-seo-bulk-progress__title`).textContent).toBe('Optimizing SEO…')
        page.unmount()
    })
})
