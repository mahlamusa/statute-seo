/**
 * Tests for the useJobResult polling composable.
 *
 * @since 1.0.0
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { effectScope } from 'vue'
import { useJobResult } from '@/js/composables/useJobResult'

const INTERVAL = 1000

/**
 * Error as a status fetch throws it on an HTTP failure.
 *
 * @param {number} status HTTP status.
 * @returns {Error} Error carrying the status.
 */
function httpError(status) {
    const error = new Error(`Request failed: ${status}`)
    error.status = status
    return error
}

describe('useJobResult', () => {
    beforeEach(() => {
        vi.stubGlobal('window', globalThis)
        vi.useFakeTimers()
    })

    afterEach(() => {
        vi.useRealTimers()
        vi.unstubAllGlobals()
    })

    it('polls until the job completes', async () => {
        const fetchStatus = vi.fn()
            .mockResolvedValueOnce({ status: 'queued' })
            .mockResolvedValueOnce({ status: 'completed', data: 42 })
        const job = useJobResult({ fetchStatus, intervalMs: INTERVAL })

        job.start(5)
        expect(job.status.value).toBe('polling')
        expect(job.polling.value).toBe(true)

        await vi.advanceTimersByTimeAsync(INTERVAL)
        expect(job.status.value).toBe('polling')
        await vi.advanceTimersByTimeAsync(INTERVAL)

        expect(job.status.value).toBe('completed')
        expect(job.polling.value).toBe(false)
        expect(job.result.value).toEqual({ status: 'completed', data: 42 })
        expect(fetchStatus).toHaveBeenCalledTimes(2)
        expect(fetchStatus).toHaveBeenCalledWith(5)
    })

    it('reports a failed job with its message', async () => {
        const fetchStatus = vi.fn().mockResolvedValue({ status: 'failed', message: 'No credits' })
        const job = useJobResult({ fetchStatus, intervalMs: INTERVAL })

        job.start()
        await vi.advanceTimersByTimeAsync(INTERVAL)

        expect(job.status.value).toBe('failed')
        expect(job.error.value).toBe('No credits')
        expect(job.result.value).toEqual({ status: 'failed', message: 'No credits' })
    })

    it('times out after the maximum number of polls', async () => {
        const fetchStatus = vi.fn().mockResolvedValue({ status: 'queued' })
        const job = useJobResult({ fetchStatus, intervalMs: INTERVAL, maxAttempts: 3 })

        job.start()
        await vi.advanceTimersByTimeAsync(INTERVAL * 5)

        expect(job.status.value).toBe('timeout')
        expect(fetchStatus).toHaveBeenCalledTimes(3)
    })

    it('stops after three status fetches in a row fail', async () => {
        const fetchStatus = vi.fn().mockRejectedValue(new Error('network'))
        const job = useJobResult({ fetchStatus, intervalMs: INTERVAL })

        job.start()
        await vi.advanceTimersByTimeAsync(INTERVAL * 10)

        expect(job.status.value).toBe('failed')
        expect(job.error.value).not.toBe('')
        expect(job.polling.value).toBe(false)
        expect(fetchStatus).toHaveBeenCalledTimes(3)
    })

    it('keeps polling when a failed fetch is followed by a good one', async () => {
        const fetchStatus = vi.fn()
            .mockRejectedValueOnce(new Error('network'))
            .mockRejectedValueOnce(new Error('network'))
            .mockResolvedValueOnce({ status: 'queued' })
            .mockRejectedValueOnce(new Error('network'))
            .mockRejectedValueOnce(new Error('network'))
            .mockResolvedValueOnce({ status: 'completed' })
        const job = useJobResult({ fetchStatus, intervalMs: INTERVAL })

        job.start()
        await vi.advanceTimersByTimeAsync(INTERVAL * 6)

        expect(job.status.value).toBe('completed')
        expect(fetchStatus).toHaveBeenCalledTimes(6)
    })

    it.each([403, 404])('stops at once on HTTP %i', async (status) => {
        const fetchStatus = vi.fn().mockRejectedValue(httpError(status))
        const job = useJobResult({ fetchStatus, intervalMs: INTERVAL })

        job.start()
        await vi.advanceTimersByTimeAsync(INTERVAL * 5)

        expect(job.status.value).toBe('failed')
        expect(fetchStatus).toHaveBeenCalledTimes(1)
    })

    it('reads the status of an axios error', async () => {
        const fetchStatus = vi.fn().mockRejectedValue({ response: { status: 404 } })
        const job = useJobResult({ fetchStatus, intervalMs: INTERVAL })

        job.start()
        await vi.advanceTimersByTimeAsync(INTERVAL * 5)

        expect(job.status.value).toBe('failed')
        expect(fetchStatus).toHaveBeenCalledTimes(1)
    })

    it('stops polling when the owning scope is disposed', async () => {
        const fetchStatus = vi.fn().mockResolvedValue({ status: 'queued' })
        const scope = effectScope()
        const job = scope.run(() => useJobResult({ fetchStatus, intervalMs: INTERVAL }))

        job.start()
        await vi.advanceTimersByTimeAsync(INTERVAL)
        scope.stop()
        await vi.advanceTimersByTimeAsync(INTERVAL * 5)

        expect(fetchStatus).toHaveBeenCalledTimes(1)
        expect(job.status.value).toBe('idle')
        expect(job.polling.value).toBe(false)
    })

    it('stop() ends polling without a final status', async () => {
        const fetchStatus = vi.fn().mockResolvedValue({ status: 'queued' })
        const job = useJobResult({ fetchStatus, intervalMs: INTERVAL })

        job.start()
        job.stop()
        await vi.advanceTimersByTimeAsync(INTERVAL * 3)

        expect(fetchStatus).not.toHaveBeenCalled()
        expect(job.status.value).toBe('idle')
    })
})
