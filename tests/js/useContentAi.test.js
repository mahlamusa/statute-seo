/**
 * Tests for the drawer useContentAi composable.
 *
 * @since 1.0.0
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { useContentAi } from '@/js/seo-drawer/useContentAi'
import { fetchContentAiStatus } from '@/js/seo-drawer/api'
import { refreshCloudContext } from '@/js/cloud/cloudContext'

vi.mock('@/js/seo-drawer/api', () => ({ fetchContentAiStatus: vi.fn() }))
vi.mock('@/js/cloud/cloudContext', () => ({ refreshCloudContext: vi.fn() }))

const INTERVAL = 5000

describe('useContentAi', () => {
    beforeEach(() => {
        vi.stubGlobal('window', globalThis)
        vi.useFakeTimers()
        fetchContentAiStatus.mockReset()
        refreshCloudContext.mockReset()
    })

    afterEach(() => {
        vi.useRealTimers()
        vi.unstubAllGlobals()
    })

    it('shows a cached result at once', async () => {
        const ai = useContentAi('keywords', vi.fn().mockResolvedValue({ cached: true, data: { questions: ['Why?'] } }))

        await ai.run(7)

        expect(ai.state.data).toEqual({ questions: ['Why?'] })
        expect(ai.state.polling).toBe(false)
        expect(fetchContentAiStatus).not.toHaveBeenCalled()
    })

    it('polls a queued job until its result arrives', async () => {
        const request = vi.fn().mockResolvedValue({ cached: false, queued: true, job_id: 'job-1', hash: 'abc' })
        fetchContentAiStatus
            .mockResolvedValueOnce({ status: 'queued' })
            .mockResolvedValueOnce({ status: 'completed', data: { titles: ['T'] } })
        const ai = useContentAi('generate-meta', request)

        await ai.run(7, { force: true })
        expect(request).toHaveBeenCalledWith(7, { force: true })
        expect(ai.state.polling).toBe(true)

        await vi.advanceTimersByTimeAsync(INTERVAL * 2)

        expect(fetchContentAiStatus).toHaveBeenCalledWith('generate-meta', 7, 'job-1', 'abc')
        expect(ai.state.data).toEqual({ titles: ['T'] })
        expect(ai.state.polling).toBe(false)
    })

    it('refreshes the balance when a job completes, since the run spent credits', async () => {
        fetchContentAiStatus.mockResolvedValue({ status: 'completed', data: { titles: ['T'] } })
        const ai = useContentAi('generate-meta', vi.fn().mockResolvedValue({ cached: false, job_id: 'job-1', hash: 'abc' }))

        await ai.run(7)
        expect(refreshCloudContext).not.toHaveBeenCalled()
        await vi.advanceTimersByTimeAsync(INTERVAL)

        expect(refreshCloudContext).toHaveBeenCalledWith(true)
    })

    it('reports a failed job and refreshes the refunded balance', async () => {
        fetchContentAiStatus.mockResolvedValue({ status: 'failed', message: 'No result' })
        const ai = useContentAi('readability', vi.fn().mockResolvedValue({ cached: false, job_id: 'job-1', hash: 'abc' }))

        await ai.run(7)
        await vi.advanceTimersByTimeAsync(INTERVAL)

        expect(ai.state.error).toBe('No result')
        expect(ai.state.data).toBeNull()
        expect(refreshCloudContext).toHaveBeenCalledWith(true)
    })

    it('leaves request errors to the caller and records them on fail', async () => {
        const error = new Error('Boom')
        const ai = useContentAi('keywords', vi.fn().mockRejectedValue(error))

        await expect(ai.run(7)).rejects.toBe(error)
        ai.fail(error)

        expect(ai.state.error).toBe('Boom')
    })

    it('ignores a response that arrives after reset', async () => {
        let answer
        const request = vi.fn(() => new Promise((resolve) => { answer = resolve }))
        const ai = useContentAi('keywords', request)

        const pending = ai.run(7)
        ai.reset()
        answer({ cached: false, job_id: 'job-1', hash: 'abc' })
        await pending
        await vi.advanceTimersByTimeAsync(INTERVAL)

        expect(ai.state.polling).toBe(false)
        expect(ai.state.data).toBeNull()
        expect(fetchContentAiStatus).not.toHaveBeenCalled()

        const cached = useContentAi('keywords', vi.fn(() => Promise.resolve({ cached: true, data: { questions: ['Old'] } })))
        const late = cached.run(7)
        cached.reset()
        await late
        expect(cached.state.data).toBeNull()
    })

    it('reset stops polling and clears the result', async () => {
        const ai = useContentAi('keywords', vi.fn().mockResolvedValue({ cached: false, job_id: 'job-1', hash: 'abc' }))

        await ai.run(7)
        ai.reset()
        await vi.advanceTimersByTimeAsync(INTERVAL)

        expect(ai.state.polling).toBe(false)
        expect(fetchContentAiStatus).not.toHaveBeenCalled()
    })
    it('resumes a job that still runs and shows its result', async () => {
        fetchContentAiStatus
            .mockResolvedValueOnce({ status: 'queued', job_id: 'job-1', hash: 'abc' })
            .mockResolvedValueOnce({ status: 'completed', data: { titles: ['T'] } })
        const ai = useContentAi('generate-meta', vi.fn())

        await ai.resume(7)
        expect(fetchContentAiStatus).toHaveBeenCalledWith('generate-meta', 7, '', '')
        expect(ai.state.polling).toBe(true)

        await vi.advanceTimersByTimeAsync(INTERVAL)

        expect(fetchContentAiStatus).toHaveBeenLastCalledWith('generate-meta', 7, 'job-1', 'abc')
        expect(ai.state.data).toEqual({ titles: ['T'] })
        expect(ai.state.polling).toBe(false)
    })

    it('shows the result of a job that finished while the panel was closed', async () => {
        fetchContentAiStatus.mockResolvedValueOnce({ status: 'completed', data: { questions: ['Why?'] } })
        const ai = useContentAi('keywords', vi.fn())

        await ai.resume(7)

        expect(ai.state.data).toEqual({ questions: ['Why?'] })
        expect(ai.state.polling).toBe(false)
    })

    it('leaves the panel alone when nothing runs or the lookup fails', async () => {
        fetchContentAiStatus
            .mockResolvedValueOnce({ status: 'idle' })
            .mockRejectedValueOnce(new Error('Offline'))
        const ai = useContentAi('readability', vi.fn())

        await ai.resume(7)
        await ai.resume(7)

        expect(ai.state.data).toBeNull()
        expect(ai.state.error).toBe('')
        expect(ai.state.polling).toBe(false)
    })

    it('ignores a resume that answers after a run or a reset', async () => {
        let answer
        fetchContentAiStatus.mockImplementationOnce(() => new Promise((resolve) => { answer = resolve }))
        const ai = useContentAi('keywords', vi.fn().mockResolvedValue({ cached: true, data: { questions: ['New'] } }))

        const resuming = ai.resume(7)
        await ai.run(7)
        answer({ status: 'completed', data: { questions: ['Old'] } })
        await resuming

        expect(ai.state.data).toEqual({ questions: ['New'] })
    })
})
