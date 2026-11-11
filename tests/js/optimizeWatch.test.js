/**
 * Tests for the page-wide optimize watcher.
 *
 * @since 1.0.0
 */
import { effectScope } from 'vue'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createOptimizeWatch, showReloadNotice } from '@/js/seo-drawer/optimizeWatch'

/**
 * A fetchStatus stand-in that answers with the given statuses in order, then repeats the last.
 *
 * @param {...string} list Status values to answer with.
 * @returns {Function} The stub.
 */
function statuses(...list) {
    let call = 0
    return vi.fn(async () => ({ status: list[Math.min(call++, list.length - 1)] }))
}

describe('createOptimizeWatch', () => {
    beforeEach(() => {
        vi.useFakeTimers()
        vi.stubGlobal('window', { setTimeout, clearTimeout })
    })

    afterEach(() => {
        vi.useRealTimers()
        vi.unstubAllGlobals()
    })

    it('hands a completion to onDone when no tab is attached', async () => {
        const onDone = vi.fn()
        const watcher = createOptimizeWatch(statuses('queued', 'completed'), onDone, { intervalMs: 10 })

        watcher.start(42)
        await vi.advanceTimersByTimeAsync(30)

        expect(onDone).toHaveBeenCalledTimes(1)
        expect(onDone).toHaveBeenCalledWith(42)
        expect(watcher.postId()).toBe(0)
    })

    it('hands a completion to the attached tab instead, and back to onDone once it detaches', async () => {
        const onDone = vi.fn()
        const tab = vi.fn()
        const watcher = createOptimizeWatch(statuses('completed'), onDone, { intervalMs: 10 })

        const detach = watcher.attach(tab)
        watcher.start(42)
        await vi.advanceTimersByTimeAsync(10)
        expect(tab).toHaveBeenCalledWith(42)
        expect(onDone).not.toHaveBeenCalled()

        detach()
        watcher.start(42)
        await vi.advanceTimersByTimeAsync(10)
        expect(onDone).toHaveBeenCalledWith(42)
        expect(tab).toHaveBeenCalledTimes(1)
    })

    it('handles a completed status fetched after the poller timed out as the completion', async () => {
        const onDone = vi.fn()
        const watcher = createOptimizeWatch(statuses('queued'), onDone, { intervalMs: 10, maxAttempts: 2 })

        watcher.start(42)
        await vi.advanceTimersByTimeAsync(30)
        expect(watcher.job.status.value).toBe('timeout')
        expect(onDone).not.toHaveBeenCalled()

        expect(watcher.catchUp(42, { status: 'completed' })).toBe(true)
        expect(onDone).toHaveBeenCalledWith(42)
        expect(watcher.catchUp(42, { status: 'completed' })).toBe(false)
        expect(onDone).toHaveBeenCalledTimes(1)
    })

    it('ignores a completion this page load did not wait for', () => {
        const onDone = vi.fn()
        const watcher = createOptimizeWatch(statuses('completed'), onDone)

        expect(watcher.catchUp(42, { status: 'completed' })).toBe(false)
        expect(onDone).not.toHaveBeenCalled()
    })

    it('ignores a completed status of another post or while still polling', () => {
        const onDone = vi.fn()
        const watcher = createOptimizeWatch(statuses('queued'), onDone, { intervalMs: 10 })

        watcher.start(42)
        expect(watcher.catchUp(42, { status: 'completed' })).toBe(false)
        watcher.job.stop()
        expect(watcher.catchUp(7, { status: 'completed' })).toBe(false)
        expect(watcher.catchUp(42, { status: 'queued' })).toBe(false)
        expect(onDone).not.toHaveBeenCalled()
    })

    it('keeps polling and handles the completion after the component that created it unmounts', async () => {
        const onDone = vi.fn()
        const fetchStatus = statuses('queued', 'queued', 'completed')
        const component = effectScope()
        const watcher = component.run(() => createOptimizeWatch(fetchStatus, onDone, { intervalMs: 10 }))

        watcher.start(42)
        await vi.advanceTimersByTimeAsync(10)
        component.stop()
        await vi.advanceTimersByTimeAsync(30)

        expect(fetchStatus).toHaveBeenCalledTimes(3)
        expect(onDone).toHaveBeenCalledWith(42)
    })

    it('handles the completion of a run started after the component that created it unmounted', async () => {
        const onDone = vi.fn()
        const component = effectScope()
        const watcher = component.run(() => createOptimizeWatch(statuses('queued', 'completed'), onDone, { intervalMs: 10 }))

        component.stop()
        watcher.start(42)
        await vi.advanceTimersByTimeAsync(30)

        expect(onDone).toHaveBeenCalledWith(42)
    })

    it('forgets the watched run when stopped', async () => {
        const onDone = vi.fn()
        const watcher = createOptimizeWatch(statuses('completed'), onDone, { intervalMs: 10 })

        watcher.start(42)
        watcher.stop()
        await vi.advanceTimersByTimeAsync(30)

        expect(watcher.catchUp(42, { status: 'completed' })).toBe(false)
        expect(onDone).not.toHaveBeenCalled()
    })
})

describe('showReloadNotice', () => {
    afterEach(() => {
        vi.unstubAllGlobals()
    })

    it('uses the block editor notices in the block editor', () => {
        const createNotice = vi.fn()
        vi.stubGlobal('window', { wp: { data: { dispatch: (name) => (name === 'core/notices' ? { createNotice } : undefined) } } })
        vi.stubGlobal('document', { body: { classList: { contains: (name) => name === 'block-editor-page' } } })

        showReloadNotice('Reload now.')

        expect(createNotice).toHaveBeenCalledWith('warning', 'Reload now.', expect.objectContaining({ id: 'statute-seo-optimize-reload', isDismissible: true }))
    })

    it('adds an admin notice after the screen heading elsewhere', () => {
        const after = vi.fn()
        const element = () => ({ appendChild: vi.fn(), addEventListener: vi.fn() })
        vi.stubGlobal('window', {})
        vi.stubGlobal('document', {
            body: { classList: { contains: () => false } },
            querySelector: (selector) => (selector === '.wp-header-end' ? { after } : null),
            getElementById: () => null,
            createElement: element,
        })

        showReloadNotice('Reload now.')

        expect(after).toHaveBeenCalledTimes(1)
        expect(after.mock.calls[0][0].className).toBe('notice notice-warning')
    })
})
