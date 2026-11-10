/**
 * Tests for the billing return watcher of the AI page.
 *
 * @since 1.0.0
 */
import { describe, expect, it, vi } from 'vitest'
import { watchBillingReturn } from '@/js/pages/ai/billingReturn'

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
