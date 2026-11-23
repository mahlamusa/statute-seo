/**
 * Tests for the writing run state machine: streaming, saving, stop, retry and the background fallback.
 *
 * @since 1.0.0
 */
import { describe, expect, it, vi } from 'vitest'
import { createWritingRun } from '@/js/writing/createWritingRun'
import { StreamError, readStream } from '@/js/writing/streamClient'
import { chunkBytes, fakeFetch, sampleEvents, sseBytes } from './fixtures/fakeStream'

const RUN = { action: 'freeform', tool: 'freeform', tier: 'standard', language: 'auto', max_words: 100, post_id: 4, voice_id: '', input: { instruction: 'Write' } }
const TICKET = { ticket: 'tkt', stream_url: 'https://api.test/v1/write/stream', expires_in: 60, run_id: 'run-1', reserved_credits: 2 }

/**
 * A run whose stream comes from fake fetches, one per attempt.
 *
 * @param {function[]} fetches Fake fetches used in turn.
 * @param {Object} overrides Replacement api functions or deps.
 * @returns {Object} Controller plus the spies.
 */
function setup(fetches, overrides = {}) {
    let call = 0
    const api = {
        requestTicket: vi.fn(async () => TICKET),
        completeRun: vi.fn(async () => ({ id: 9 })),
        startJob: vi.fn(async () => ({ job_id: 'job-1', status: 'queued' })),
        pollJob: vi.fn(async () => ({ status: 'pending' })),
        ...(overrides.api || {}),
    }
    const handleError = vi.fn(() => false)
    const afterRun = vi.fn()
    const run = createWritingRun({
        api,
        readStream: (options) => readStream({ ...options, fetchImpl: fetches[Math.min(call++, fetches.length - 1)] }),
        handleError: overrides.handleError || handleError,
        afterRun,
        sleep: async () => {},
    })
    return { run, api, handleError, afterRun }
}

const good = () => fakeFetch(chunkBytes(sseBytes(sampleEvents()), 3))

describe('createWritingRun', () => {
    it('streams the text, keeps the server numbers and saves the run', async () => {
        const { run, api, afterRun } = setup([good()])

        await run.start(RUN)

        expect(run.state.status).toBe('done')
        expect(run.state.text).toBe('Café €5 日本語 Hi 😀.')
        expect(run.state).toMatchObject({ words: 5, credits: 1, balance: 40, runId: 'run-1', historyId: 9 })
        expect(run.state.reservedCredits).toBe(2)
        expect(api.requestTicket).toHaveBeenCalledWith(RUN)
        expect(api.completeRun).toHaveBeenCalledOnce()
        expect(api.completeRun.mock.calls[0][0]).toMatchObject({
            cloud_run_id: 'run-1',
            kind: 'tool',
            tool: 'freeform',
            post_id: 4,
            output: 'Café €5 日本語 Hi 😀.',
            words: 5,
            credits: 1,
            status: 'done',
        })
        expect(afterRun).toHaveBeenCalledOnce()
    })

    it('records section starts at the text position', async () => {
        const events = [
            { event: 'section', data: { index: 0, title: 'One' } },
            { event: 'delta', data: { text: 'abc' } },
            { event: 'section', data: { index: 1, title: 'Two' } },
            { event: 'done', data: { words: 1, credits_charged: 1, credit_balance: 1 } },
        ]
        const { run } = setup([fakeFetch(chunkBytes(sseBytes(events), 7))])

        await run.start(RUN)

        expect(run.state.sections.map((s) => [s.title, s.start])).toEqual([['One', 0], ['Two', 3]])
    })

    it('retries once with a new ticket when the connection fails before any text', async () => {
        const failing = async () => {
            throw new TypeError('Failed to fetch')
        }
        const { run, api } = setup([failing, good()])

        await run.start(RUN)

        expect(api.requestTicket).toHaveBeenCalledTimes(2)
        expect(run.state.status).toBe('done')
    })

    it('forgets the meta and sources of a failed attempt before the retry', async () => {
        const events = [
            { event: 'meta', data: { run_id: 'run-1', tier: 'standard', model_family: 'x' } },
            { event: 'sources', data: { sources: [{ id: 1, url: 'https://a.test', title: 'A' }] } },
        ]
        const dropped = fakeFetch(chunkBytes(sseBytes(events), 5), { failAfter: new TypeError('reset') })
        const seen = []
        const { run } = setup([dropped, good()], {
            api: {
                requestTicket: vi.fn(async () => {
                    seen.push({ tier: run.state.tier, sources: run.state.sources.length })
                    return TICKET
                }),
            },
        })

        await run.start(RUN)

        expect(seen).toEqual([{ tier: '', sources: 0 }, { tier: '', sources: 0 }])
        expect(run.state.status).toBe('done')
    })

    it('offers the background run when the connection keeps failing', async () => {
        const failing = async () => {
            throw new TypeError('Failed to fetch')
        }
        const { run, api } = setup([failing])

        await run.start(RUN)

        expect(api.requestTicket).toHaveBeenCalledTimes(2)
        expect(run.state.status).toBe('failed')
        expect(run.state.canRunInBackground).toBe(true)
        expect(run.state.error.code).toBe('network_error')
        expect(api.completeRun.mock.calls[0][0]).toMatchObject({ status: 'failed', output: '' })
    })

    it('keeps the partial text when the stream breaks after some, does not retry, and saves it as stopped', async () => {
        const partial = fakeFetch(chunkBytes(sseBytes(sampleEvents().slice(0, 3)), 4), { failAfter: new TypeError('reset') })
        const { run, api } = setup([partial, good()])

        await run.start(RUN)

        expect(api.requestTicket).toHaveBeenCalledOnce()
        expect(run.state.status).toBe('interrupted')
        expect(run.state.text).toBe('Café €5 日本語 ')
        expect(run.state.canRunInBackground).toBe(false)
        expect(api.completeRun.mock.calls[0][0]).toMatchObject({ status: 'stopped', output: 'Café €5 日本語 ' })
    })

    it('does not offer a retry after the server refused: a credits error opens the dialog', async () => {
        const credits = fakeFetch([], { status: 429, json: { error: { code: 'credits_exhausted', message: 'No credits' } } })
        const handleError = vi.fn(() => true)
        const { run, api } = setup([credits], { handleError })

        await run.start(RUN)

        expect(handleError).toHaveBeenCalledOnce()
        expect(handleError.mock.calls[0][0]).toMatchObject({ code: 'insufficient_credits' })
        expect(run.state.status).toBe('failed')
        expect(run.state.canRunInBackground).toBe(false)
        expect(api.requestTicket).toHaveBeenCalledOnce()
    })

    it('opens the dialog when the ticket request itself is refused', async () => {
        const error = Object.assign(new Error('No credits'), { status: 429, payload: { code: 'insufficient_credits' } })
        const handleError = vi.fn(() => true)
        const { run, api } = setup([good()], { api: { requestTicket: vi.fn(async () => { throw error }) }, handleError })

        await run.start(RUN)

        expect(handleError).toHaveBeenCalledWith(error)
        expect(run.state.status).toBe('failed')
        expect(run.state.error.code).toBe('insufficient_credits')
        expect(api.completeRun).not.toHaveBeenCalled()
    })

    it('treats a stream error event as the end: failed before text, interrupted after', async () => {
        const events = [{ event: 'error', data: { code: 'provider_unavailable', message: 'Busy', refunded: true } }]
        const { run } = setup([fakeFetch(chunkBytes(sseBytes(events), 6))])

        await run.start(RUN)

        expect(run.state.status).toBe('failed')
        expect(run.state.error).toEqual({ code: 'provider_unavailable', message: 'Busy', refunded: true })
        expect(run.state.canRunInBackground).toBe(true)
    })

    it('offers only Try again, not the background run, when a stream error event follows some text', async () => {
        const events = [
            { event: 'delta', data: { text: 'Half ' } },
            { event: 'error', data: { code: 'provider_unavailable', message: 'Busy', refunded: false } },
        ]
        const { run } = setup([fakeFetch(chunkBytes(sseBytes(events), 6))])

        await run.start(RUN)

        expect(run.state.status).toBe('interrupted')
        expect(run.state.text).toBe('Half ')
        expect(run.state.canRunInBackground).toBe(false)
    })

    it('stops on request, keeps the text, and saves the run as stopped', async () => {
        // A stream that sends the first text and then waits, and fails with an abort when the request is aborted, as fetch does.
        const slow = async (url, init) => ({
            ok: true,
            status: 200,
            body: new ReadableStream({
                start(controller) {
                    controller.enqueue(chunkBytes(sseBytes(sampleEvents().slice(0, 2)), 1000)[0])
                    init.signal.addEventListener('abort', () => controller.error(new DOMException('Aborted', 'AbortError')))
                },
            }),
        })
        const { run, api } = setup([slow])
        const finished = run.start(RUN)
        await vi.waitFor(() => expect(run.state.text).toBe('Café '))

        run.stop()
        await finished

        expect(run.state.status).toBe('stopped')
        expect(run.state.text).toBe('Café ')
        expect(api.completeRun.mock.calls[0][0]).toMatchObject({ status: 'stopped', output: 'Café ' })
    })

    it('stopping while the ticket is requested starts no stream', async () => {
        let release
        const gate = new Promise((resolve) => { release = resolve })
        const fetchImpl = good()
        const { run, api } = setup([fetchImpl], { api: { requestTicket: vi.fn(async () => { await gate; return TICKET }) } })
        const finished = run.start(RUN)

        run.stop()
        release()
        await finished

        expect(run.state.status).toBe('stopped')
        expect(fetchImpl.calls).toHaveLength(0)
        expect(api.completeRun).not.toHaveBeenCalled()
    })

    it('records why a run ended early', async () => {
        const events = [
            { event: 'delta', data: { text: 'abc' } },
            { event: 'done', data: { words: 1, credits_charged: 1, credit_balance: 3, stopped: 'max_words' } },
        ]
        const { run } = setup([fakeFetch(chunkBytes(sseBytes(events), 9))])

        await run.start(RUN)

        expect(run.state.stopped).toBe('max_words')
        expect(run.state.reply).toBeNull()
    })

    it('keeps the chat reply flags of the done event', async () => {
        const events = [
            { event: 'delta', data: { text: 'A title' } },
            { event: 'done', data: { words: 2, credits_charged: 1, credit_balance: 3, stopped: null, reply: { characters: 7, fits_seo_title: true, fits_meta_description: true } } },
        ]
        const { run } = setup([fakeFetch(chunkBytes(sseBytes(events), 9))])

        await run.start({ ...RUN, action: 'chat', kind: 'chat' })

        expect(run.state.reply).toEqual({ characters: 7, fitsSeoTitle: true, fitsMetaDescription: true })
    })

    it('runs the same request again from the start', async () => {
        const { run, api } = setup([good(), good()])

        await run.start(RUN)
        await run.tryAgain()

        expect(api.requestTicket).toHaveBeenCalledTimes(2)
        expect(run.state.text).toBe('Café €5 日本語 Hi 😀.')
    })

    it('shows a save problem without losing the text', async () => {
        const { run } = setup([good()], { api: { completeRun: vi.fn(async () => { throw new Error('Could not save') }) } })

        await run.start(RUN)

        expect(run.state.status).toBe('done')
        expect(run.state.saveError).toBe('Could not save')
    })
})

describe('runInBackground', () => {
    it('submits the job and waits until the history has the result', async () => {
        const pollJob = vi
            .fn()
            .mockResolvedValueOnce({ status: 'pending' })
            .mockResolvedValueOnce({ status: 'done', run: { id: 12, output: 'Old pond', words: 2, credits: 1, sources: [] } })
        const { run, api, afterRun } = setup([good()], { api: { pollJob } })
        run.state.canRunInBackground = true

        await run.start({ ...RUN })
        await run.runInBackground()

        expect(api.startJob).toHaveBeenCalledWith(RUN)
        expect(pollJob).toHaveBeenCalledTimes(2)
        expect(run.state).toMatchObject({ status: 'done', text: 'Old pond', historyId: 12, credits: 1 })
        expect(afterRun).toHaveBeenCalled()
    })

    it('reports a failed or unknown job', async () => {
        const { run } = setup([good()], { api: { pollJob: vi.fn(async () => ({ status: 'failed', run: { status: 'failed' } })) } })
        await run.start(RUN)

        await run.runInBackground()

        expect(run.state.status).toBe('failed')
        expect(run.state.error.code).toBe('job_failed')
    })

    it('opens the dialog when the job request is refused', async () => {
        const error = Object.assign(new Error('Plan'), { status: 426, payload: { code: 'plan_required' } })
        const handleError = vi.fn(() => true)
        const { run } = setup([good()], { api: { startJob: vi.fn(async () => { throw error }) }, handleError })
        await run.start(RUN)

        await run.runInBackground()

        expect(handleError).toHaveBeenCalledWith(error)
        expect(run.state.canRunInBackground).toBe(false)
    })
})

describe('StreamError', () => {
    it('carries the code and flags', () => {
        const error = new StreamError('x', { code: 'network_error', network: true })
        expect(error).toMatchObject({ code: 'network_error', network: true, status: 0 })
    })
})
