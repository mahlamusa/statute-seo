/**
 * Tests for the live progress banner of the bulk SEO runs.
 *
 * @vitest-environment jsdom
 *
 * @since 1.0.0
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { BULK_META_REVIEW_EVENT, BULK_STARTED_EVENT } from '@/js/lib/bulkEvents'
import {
    BANNER_ID,
    BULK_POLL_MS,
    bulkText,
    createBulkBanner,
    reviewText,
    savedIds,
} from '@/js/lib/bulkBanner'

/**
 * A bulk status batch.
 *
 * @param {Object} fields Fields that differ from a running meta batch of 4 posts.
 * @returns {Object} The batch.
 */
function batch(fields = {}) {
    return {
        batch_id: 'b-1',
        kind: 'meta',
        active: true,
        total: 4,
        completed: 0,
        content_kept: 0,
        failed: 0,
        review: 0,
        cancelled: false,
        cancel_message: '',
        post_statuses: {},
        ...fields,
    }
}

/**
 * A fetch answer.
 *
 * @param {Object} body JSON body.
 * @param {boolean} [ok] Whether the status is 2xx.
 * @returns {Object} The response double.
 */
function answer(body, ok = true) {
    return { ok, status: ok ? 200 : 500, json: () => Promise.resolve(body) }
}

/**
 * Queue the bulk status answers, one per poll.
 *
 * @param {...Object} bodies Status bodies, or Error for a failed request.
 * @returns {void}
 */
function statuses(...bodies) {
    bodies.forEach((body) => {
        window.fetch.mockImplementationOnce(() => (body instanceof Error ? Promise.reject(body) : Promise.resolve(answer(body))))
    })
}

/**
 * Let pending promises settle.
 *
 * @returns {Promise<void>}
 */
async function settle() {
    for (let i = 0; i < 10; i++) await Promise.resolve()
}

/**
 * Create a banner mounted at the end of the body.
 *
 * @param {Object} [options] Extra options.
 * @returns {Object} The banner.
 */
function banner(options = {}) {
    return createBulkBanner({
        restUrl: '/wp-json/statute-seo/v1/',
        nonce: 'n',
        mount: (el) => document.body.appendChild(el),
        ...options,
    })
}

const lines = () => Array.from(document.querySelectorAll(`#${BANNER_ID} .statute-seo-bulk-progress`))
const text = (line) => line.querySelector('.statute-seo-bulk-progress__text').textContent
const title = (line) => line.querySelector('.statute-seo-bulk-progress__title').textContent
const button = (line, name) => line.querySelector(`.statute-seo-bulk-progress__${name}`)

// Window listeners the banners of a test added, removed after it.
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
    document.body.innerHTML = ''
})

afterEach(() => {
    vi.useRealTimers()
    vi.restoreAllMocks()
    added.forEach(([type, listener]) => window.removeEventListener(type, listener))
})

describe('texts', () => {
    it('counts done posts of a titles run and optimized posts of an optimize run', () => {
        expect(bulkText(5, 2, 0, 0, 'meta', 1)).toBe('3 of 5 posts done')
        expect(bulkText(5, 2, 1, 1, 'optimize', 0)).toBe('2 of 5 posts optimized · 1 not rewritten because they changed while the AI worked · 1 failed')
        expect(reviewText(1)).toBe('1 post waiting for your review')
        expect(reviewText(3)).toBe('3 posts waiting for your review')
    })

    it('lists the posts whose new values were saved', () => {
        expect(savedIds(batch({ post_statuses: { 3: 'completed', 4: 'review', 5: 'content_kept', 6: 'failed' } }))).toEqual([3, 5])
        expect(savedIds({})).toEqual([])
    })
})

describe('createBulkBanner', () => {
    it('does not poll when no run is recorded, and polls once a run starts', async () => {
        statuses({ batches: [batch()] })
        banner().start(false, false)
        expect(window.fetch).not.toHaveBeenCalled()

        window.dispatchEvent(new CustomEvent(BULK_STARTED_EVENT))
        await settle()

        expect(window.fetch).toHaveBeenCalledWith('/wp-json/statute-seo/v1/posts/bulk-status', expect.objectContaining({ headers: { 'X-WP-Nonce': 'n' } }))
        expect(lines()).toHaveLength(1)
    })

    it('shows one accessible line per running batch and polls until each ends', async () => {
        statuses(
            { batches: [batch(), batch({ batch_id: 'b-2', kind: 'optimize', total: 2 })] },
            { batches: [batch({ completed: 2, post_statuses: { 1: 'completed', 2: 'completed' } }), batch({ batch_id: 'b-2', kind: 'optimize', total: 2, active: false, completed: 2 })] },
            { batches: [batch({ active: false, completed: 3, review: 1 }), batch({ batch_id: 'b-2', kind: 'optimize', total: 2, active: false, completed: 2 })] }
        )
        banner().start(true, false)
        await settle()

        const el = document.getElementById(BANNER_ID)
        expect(el.getAttribute('role')).toBe('status')
        expect(el.getAttribute('aria-live')).toBe('polite')
        expect(lines()).toHaveLength(2)
        expect(title(lines()[0])).toBe('Generating SEO titles and descriptions…')
        expect(text(lines()[0])).toBe('0 of 4 posts done')
        expect(title(lines()[1])).toBe('Optimizing SEO…')
        expect(button(lines()[0], 'cancel').style.display).toBe('')

        await vi.advanceTimersByTimeAsync(BULK_POLL_MS)
        expect(text(lines()[0])).toBe('2 of 4 posts done')
        expect(lines()[0].querySelector('.statute-seo-bulk-progress__fill').style.width).toBe('50%')
        expect(title(lines()[1])).toBe('Optimization complete')
        expect(button(lines()[1], 'cancel').style.display).toBe('none')
        expect(button(lines()[1], 'reload')).not.toBeNull()

        await vi.advanceTimersByTimeAsync(BULK_POLL_MS)
        const done = lines()[0]
        expect(title(done)).toBe('Titles and descriptions ready for review')
        expect(text(done)).toBe('4 of 4 posts done · 1 post waiting for your review')
        expect(done.classList.contains('notice-success')).toBe(true)

        const review = button(done, 'review')
        expect(review.tagName).toBe('BUTTON')
        expect(review.textContent).toBe('Review suggestions')
        const opened = vi.fn()
        window.addEventListener(BULK_META_REVIEW_EVENT, opened)
        review.click()
        expect(opened).toHaveBeenCalledTimes(1)

        // Nothing runs, so polling stopped.
        await vi.advanceTimersByTimeAsync(BULK_POLL_MS * 2)
        expect(window.fetch).toHaveBeenCalledTimes(3)
    })

    it('never shows a batch that ended before the page loaded, and removes the banner when nothing is left', async () => {
        statuses({ batches: [batch({ active: false, completed: 4 })] })
        banner().start(true, false)
        await settle()

        expect(document.getElementById(BANNER_ID)).toBeNull()
    })

    it('refreshes only the rows saved since the last answer, instead of offering a reload', async () => {
        const onSaved = vi.fn()
        statuses(
            { batches: [batch({ completed: 1, post_statuses: { 7: 'completed' } })] },
            { batches: [batch({ completed: 2, review: 1, post_statuses: { 7: 'completed', 8: 'completed', 9: 'review' } })] },
            { batches: [batch({ active: false, completed: 3, review: 1, post_statuses: { 7: 'completed', 8: 'completed', 9: 'review', 10: 'completed' } })] }
        )
        banner({ onSaved }).start(true, false)
        await settle()

        // The rows were loaded after article 7 was saved.
        expect(onSaved).not.toHaveBeenCalled()

        await vi.advanceTimersByTimeAsync(BULK_POLL_MS)
        expect(onSaved).toHaveBeenLastCalledWith([8])

        await vi.advanceTimersByTimeAsync(BULK_POLL_MS)
        expect(onSaved).toHaveBeenLastCalledWith([10])
        expect(onSaved).toHaveBeenCalledTimes(2)
        expect(button(lines()[0], 'reload')).toBeNull()
        expect(button(lines()[0], 'review')).not.toBeNull()
    })

    it('refreshes every saved row of a run started after the page loaded', async () => {
        const onSaved = vi.fn()
        statuses(
            { batches: [] },
            { batches: [batch({ completed: 2, post_statuses: { 1: 'completed', 2: 'completed' } })] }
        )
        banner({ onSaved }).start(true, false)
        await settle()

        window.dispatchEvent(new CustomEvent(BULK_STARTED_EVENT))
        await settle()

        expect(onSaved).toHaveBeenCalledWith([1, 2])
    })

    it('backs off on failed polls and then tells the user to reload', async () => {
        statuses({ batches: [batch()] }, new Error('offline'), new Error('offline'), new Error('offline'))
        vi.spyOn(console, 'warn').mockImplementation(() => {})
        banner().start(true, false)
        await settle()

        await vi.advanceTimersByTimeAsync(BULK_POLL_MS)
        await vi.advanceTimersByTimeAsync(BULK_POLL_MS * 2)
        await vi.advanceTimersByTimeAsync(BULK_POLL_MS * 4)

        expect(window.fetch).toHaveBeenCalledTimes(4)
        expect(text(lines()[0])).toContain('Could not check the progress. Reload the page to see it.')
        expect(button(lines()[0], 'reload').className).toContain('button-primary')
    })

    it('cancels one batch and shows why a cancel failed', async () => {
        statuses({ batches: [batch()] })
        banner().start(true, false)
        await settle()

        window.fetch.mockImplementationOnce(() => Promise.resolve(answer({ message: 'Statute Cloud is busy.' }, false)))
        statuses({ batches: [batch()] })
        button(lines()[0], 'cancel').click()
        expect(button(lines()[0], 'cancel').textContent).toBe('Cancelling…')
        await settle()
        await settle()

        expect(window.fetch).toHaveBeenCalledWith('/wp-json/statute-seo/v1/posts/bulk-cancel', expect.objectContaining({ method: 'POST', body: JSON.stringify({ batch_id: 'b-1' }) }))
        expect(text(lines()[0])).toBe('0 of 4 posts done · Statute Cloud is busy.')
        expect(button(lines()[0], 'cancel').disabled).toBe(false)
    })

    it('says what a cancel did once the batch is cancelled', async () => {
        statuses({ batches: [batch()] }, { batches: [batch({ active: false, cancelled: true, cancel_message: '3 posts refunded.' })] })
        banner().start(true, false)
        await settle()
        await vi.advanceTimersByTimeAsync(BULK_POLL_MS)

        expect(title(lines()[0])).toBe('Generation cancelled')
        expect(text(lines()[0])).toBe('0 of 4 posts done · 3 posts refunded.')
        expect(lines()[0].classList.contains('notice-warning')).toBe(true)
    })

    it('mounts the banner again when the page dropped it', async () => {
        statuses({ batches: [batch()] }, { batches: [batch({ completed: 1 })] })
        const mount = vi.fn((el) => document.body.appendChild(el))
        banner({ mount }).start(true, false)
        await settle()
        document.getElementById(BANNER_ID).remove()

        await vi.advanceTimersByTimeAsync(BULK_POLL_MS)

        expect(mount).toHaveBeenCalledTimes(2)
        expect(text(lines()[0])).toBe('1 of 4 posts done')
    })
})

describe('suggestions waiting for review', () => {
    const waitingLine = () => document.querySelector(`#${BANNER_ID} .statute-seo-bulk-waiting`)
    const reviewButtons = () => document.querySelectorAll(`#${BANNER_ID} .statute-seo-bulk-progress__review`)

    it('offers the review list at once, with no status request, when suggestions wait', () => {
        const opened = vi.fn()
        window.addEventListener(BULK_META_REVIEW_EVENT, opened)
        banner().start(false, true)

        expect(window.fetch).not.toHaveBeenCalled()
        expect(document.getElementById(BANNER_ID).getAttribute('role')).toBe('status')
        expect(waitingLine().textContent).toContain('New SEO titles and descriptions are waiting for your review')
        expect(lines()).toHaveLength(0)
        // `inline`, so WordPress does not move the notice up to the page header marker.
        expect(waitingLine().classList.contains('inline')).toBe(true)

        const review = waitingLine().querySelector('button.statute-seo-bulk-progress__review')
        expect(review.type).toBe('button')
        review.click()
        expect(opened).toHaveBeenCalledTimes(1)
        window.removeEventListener(BULK_META_REVIEW_EVENT, opened)
    })

    it('shows no banner when nothing runs and nothing waits', () => {
        banner().start(false, false)
        expect(document.getElementById(BANNER_ID)).toBeNull()
    })

    it('keeps the waiting line next to a running batch, and through a poll with no batch', async () => {
        statuses({ batches: [batch()] }, { batches: [] })
        banner().start(true, true)
        await settle()

        expect(lines()).toHaveLength(1)
        expect(lines()[0].classList.contains('inline')).toBe(true)
        expect(waitingLine()).not.toBeNull()

        window.dispatchEvent(new CustomEvent(BULK_STARTED_EVENT))
        await settle()

        expect(waitingLine()).not.toBeNull()
        expect(document.getElementById(BANNER_ID)).not.toBeNull()
    })

    it('gives way to a finished batch that offers the review list, so only one Review button shows', async () => {
        statuses({ batches: [batch()] }, { batches: [batch({ active: false, completed: 2, review: 2 })] })
        banner().start(true, true)
        await settle()
        expect(reviewButtons()).toHaveLength(1)

        await vi.advanceTimersByTimeAsync(BULK_POLL_MS)

        expect(waitingLine()).toBeNull()
        expect(reviewButtons()).toHaveLength(1)
        expect(button(lines()[0], 'review')).not.toBeNull()
    })
})
