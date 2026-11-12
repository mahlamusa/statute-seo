/**
 * Tests for the shared billing return watcher.
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { watchBillingReturn } from '@/js/cloud/billingReturn'

/**
 * A document stand-in with a settable visibility state.
 *
 * @returns {EventTarget & {visibilityState: string}}
 */
function fakeDocument() {
    const doc = new EventTarget()
    doc.visibilityState = 'visible'
    return doc
}

describe('watchBillingReturn', () => {
    it('calls back once when the page is visible again after arming', () => {
        const doc = fakeDocument()
        const win = new EventTarget()
        const onReturn = vi.fn()
        const watcher = watchBillingReturn(onReturn, doc, win)

        watcher.arm()
        doc.visibilityState = 'hidden'
        doc.dispatchEvent(new Event('visibilitychange'))
        expect(onReturn).not.toHaveBeenCalled()

        doc.visibilityState = 'visible'
        doc.dispatchEvent(new Event('visibilitychange'))
        win.dispatchEvent(new Event('focus'))
        expect(onReturn).toHaveBeenCalledTimes(1)
    })

    it('calls back on window focus', () => {
        const doc = fakeDocument()
        const win = new EventTarget()
        const onReturn = vi.fn()

        watchBillingReturn(onReturn, doc, win).arm()
        win.dispatchEvent(new Event('focus'))

        expect(onReturn).toHaveBeenCalledTimes(1)
    })

    it('does nothing until armed or after stop', () => {
        const doc = fakeDocument()
        const win = new EventTarget()
        const onReturn = vi.fn()
        const watcher = watchBillingReturn(onReturn, doc, win)

        win.dispatchEvent(new Event('focus'))
        watcher.arm()
        watcher.stop()
        win.dispatchEvent(new Event('focus'))

        expect(onReturn).not.toHaveBeenCalled()
    })
})

describe('armBillingReturn', () => {
    afterEach(() => {
        vi.unstubAllGlobals()
        vi.resetModules()
    })

    it('refreshes the context with the billing allowance when the user comes back', async () => {
        const doc = fakeDocument()
        const win = new EventTarget()
        win.statuteSeoConfig = { restUrl: '/wp-json/statute-seo/v1/', nonce: 'n', cloud: { context: { credit_balance: 0 } } }
        const fetchMock = vi.fn().mockResolvedValue({ ok: true, json: () => Promise.resolve({ connected: true, credit_balance: 500 }) })
        vi.stubGlobal('document', doc)
        vi.stubGlobal('window', win)
        vi.stubGlobal('fetch', fetchMock)
        vi.resetModules()
        const { armBillingReturn } = await import('@/js/cloud/billingReturn')
        const { useCloudContext } = await import('@/js/cloud/cloudContext')

        armBillingReturn()
        armBillingReturn()
        doc.visibilityState = 'hidden'
        doc.dispatchEvent(new Event('visibilitychange'))
        expect(fetchMock).not.toHaveBeenCalled()

        doc.visibilityState = 'visible'
        doc.dispatchEvent(new Event('visibilitychange'))
        win.dispatchEvent(new Event('focus'))
        await vi.waitFor(() => expect(useCloudContext().credit_balance).toBe(500))

        expect(fetchMock).toHaveBeenCalledTimes(1)
        expect(fetchMock.mock.calls[0][0]).toBe('/wp-json/statute-seo/v1/cloud/context?refresh=1&billing=1')
    })
})
