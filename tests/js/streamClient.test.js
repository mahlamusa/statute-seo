/**
 * Tests for the writing stream client against fake streams.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { StreamError, mapCloudCode, normalizeEvent, readStream } from '@/js/writing/streamClient'
import { chunkBytes, fakeFetch, sampleEvents, sseBytes } from './fixtures/fakeStream'

/**
 * Run a stream and collect its events.
 *
 * @param {function} fetchImpl Fake fetch.
 * @returns {Promise<Array>} Events.
 */
async function collect(fetchImpl) {
    const events = []
    await readStream({ streamUrl: 'https://api.test/v1/write/stream', ticket: 'tkt', onEvent: (e) => events.push(e), fetchImpl })
    return events
}

describe('readStream', () => {
    it('posts the ticket in a JSON body, without credentials, and streams normalized events', async () => {
        const fetchImpl = fakeFetch(chunkBytes(sseBytes(sampleEvents()), 3))

        const events = await collect(fetchImpl)

        const { url, init } = fetchImpl.calls[0]
        expect(url).toBe('https://api.test/v1/write/stream')
        expect(init.method).toBe('POST')
        expect(init.credentials).toBe('omit')
        expect(init.headers['Content-Type']).toBe('application/json')
        expect(JSON.parse(init.body)).toEqual({ ticket: 'tkt' })
        expect(url).not.toContain('tkt')
        expect(events.map((e) => e.type)).toEqual(['meta', 'delta', 'delta', 'usage', 'delta', 'done'])
        expect(events.filter((e) => e.type === 'delta').map((e) => e.text).join('')).toBe('Café €5 日本語 Hi 😀.')
        expect(events[0]).toMatchObject({ runId: 'run-1', tier: 'standard', modelFamily: 'gemini' })
        expect(events[5]).toEqual({ type: 'done', words: 5, credits: 1, balance: 40, stopped: null, reply: null })
    })

    it('keeps the text intact when every byte is its own chunk', async () => {
        const events = await collect(fakeFetch(chunkBytes(sseBytes(sampleEvents()), 1)))
        expect(events.filter((e) => e.type === 'delta').map((e) => e.text).join('')).toBe('Café €5 日本語 Hi 😀.')
    })

    it('reads sources and section events', async () => {
        const events = await collect(
            fakeFetch(
                chunkBytes(
                    sseBytes([
                        { event: 'sources', data: { sources: [{ url: 'https://a.test', title: 'A' }, { nope: 1 }, { url: 'javascript:alert(1)', title: 'X' }] } },
                        { event: 'section', data: { index: 2, title: 'Why' } },
                        { event: 'done', data: { words: 0, credits_charged: 0, credit_balance: 3 } },
                    ]),
                    5,
                ),
            ),
        )
        expect(events[0]).toEqual({ type: 'sources', sources: [{ url: 'https://a.test', title: 'A', id: 0, domain: '', description: '' }], questions: [], typicalWords: 0 })
        expect(events[1]).toEqual({ type: 'section', id: '2', index: 2, total: 0, title: 'Why', subheadings: [], brief: false })
    })

    it('reads the research and section fields Statute Cloud sends for the article wizard', async () => {
        const events = await collect(
            fakeFetch(
                chunkBytes(
                    sseBytes([
                        {
                            event: 'sources',
                            data: {
                                keyword: 'trail shoes',
                                country: 'US',
                                sources: [{ id: 1, rank: 1, url: 'https://a.test/x', title: 'A', domain: 'a.test', description: 'About shoes', read: true, words: 900 }],
                                questions: ['Are trail shoes worth it?', 7],
                                related_searches: ['x'],
                                typical_words: 1800,
                            },
                        },
                        { event: 'section', data: { index: 0, total: 3, heading: 'Fit', subheadings: ['Toe box'], brief: true, target_words: 300 } },
                        { event: 'done', data: { words: 0, credits_charged: 0, credit_balance: 3 } },
                    ]),
                    7,
                ),
            ),
        )
        expect(events[0]).toEqual({
            type: 'sources',
            sources: [{ url: 'https://a.test/x', title: 'A', id: 1, domain: 'a.test', description: 'About shoes' }],
            questions: ['Are trail shoes worth it?'],
            typicalWords: 1800,
        })
        expect(events[1]).toEqual({ type: 'section', id: '0', index: 0, total: 3, title: 'Fit', subheadings: ['Toe box'], brief: true })
    })

    it('maps a stream error event to the plugin codes', async () => {
        const events = await collect(
            fakeFetch(chunkBytes(sseBytes([{ event: 'error', data: { code: 'credits_exhausted', message: 'No credits', refunded: true, words: 0, credits_charged: 0 } }]), 9)),
        )
        expect(events).toEqual([{ type: 'error', code: 'insufficient_credits', cloudCode: 'credits_exhausted', message: 'No credits', refunded: true, words: 0, credits: 0 }])
    })

    it('ignores event names it does not know', async () => {
        const events = await collect(
            fakeFetch(chunkBytes(sseBytes([{ event: 'ping', data: {} }, { event: 'done', data: { words: 1, credits_charged: 1, credit_balance: 2 } }]), 6)),
        )
        expect(events.map((e) => e.type)).toEqual(['done'])
    })

    it('finishes when Statute Cloud keeps the connection open after done', async () => {
        const encoder = new TextEncoder()
        const body = new ReadableStream({
            start(controller) {
                controller.enqueue(encoder.encode(': connected\n\nevent: done\ndata: {"words":1,"credits_charged":1,"credit_balance":2}\n\n'))
            },
        })
        const fetchImpl = async () => ({ ok: true, status: 200, body })

        const events = await collect(fetchImpl)

        expect(events.map((e) => e.type)).toEqual(['done'])
    })

    it('fails with the cloud error body when the ticket is refused', async () => {
        const fetchImpl = fakeFetch([], { status: 429, json: { error: { code: 'credits_exhausted', message: 'Out of credits' } } })
        await expect(collect(fetchImpl)).rejects.toMatchObject({ name: 'StreamError', code: 'insufficient_credits', status: 429, message: 'Out of credits' })
    })

    it('fails with a network error when the request cannot be made', async () => {
        const fetchImpl = async () => {
            throw new TypeError('Failed to fetch')
        }
        await expect(collect(fetchImpl)).rejects.toMatchObject({ code: 'network_error', network: true })
    })

    it('fails when the connection breaks mid-stream, after the events it already delivered', async () => {
        const delivered = []
        const fetchImpl = fakeFetch(chunkBytes(sseBytes(sampleEvents().slice(0, 2)), 4), { failAfter: new TypeError('network error') })
        await expect(readStream({ streamUrl: 'u', ticket: 't', onEvent: (e) => delivered.push(e), fetchImpl })).rejects.toMatchObject({ code: 'network_error' })
        expect(delivered.map((e) => e.type)).toEqual(['meta', 'delta'])
    })

    it('fails when the stream ends without done or error', async () => {
        const fetchImpl = fakeFetch(chunkBytes(sseBytes(sampleEvents().slice(0, 3)), 8))
        await expect(collect(fetchImpl)).rejects.toMatchObject({ code: 'stream_ended' })
    })

    it('fails on an event whose data is not a JSON object', async () => {
        const fetchImpl = fakeFetch(chunkBytes(sseBytes([{ event: 'delta', data: 'not json' }]), 8))
        await expect(collect(fetchImpl)).rejects.toMatchObject({ code: 'bad_event' })
    })

    it('rethrows an abort as it is', async () => {
        const fetchImpl = async () => {
            throw new DOMException('Aborted', 'AbortError')
        }
        await expect(collect(fetchImpl)).rejects.toMatchObject({ name: 'AbortError' })
    })
})

describe('normalizeEvent and mapCloudCode', () => {
    it('maps the cloud codes and passes others through', () => {
        expect(mapCloudCode('plan_upgrade_required')).toBe('plan_required')
        expect(mapCloudCode('credits_exhausted')).toBe('insufficient_credits')
        expect(mapCloudCode('provider_unavailable')).toBe('provider_unavailable')
        expect(mapCloudCode(undefined)).toBe('stream_error')
    })

    it('reads the chat reply flags of a done event', () => {
        const done = normalizeEvent({ event: 'done', data: JSON.stringify({ words: 9, credits_charged: 1, reply: { characters: 52, fits_seo_title: true, fits_meta_description: 'yes' } }) })
        expect(done.reply).toEqual({ characters: 52, fitsSeoTitle: true, fitsMetaDescription: false })
    })

    it('throws a StreamError for malformed data', () => {
        expect(() => normalizeEvent({ event: 'delta', data: '[1]' })).toThrow(StreamError)
    })
})
