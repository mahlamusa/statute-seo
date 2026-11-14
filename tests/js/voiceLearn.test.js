/**
 * Tests for Learn from my posts: the learning run with a mocked ticket and fake stream, and reading the draft.
 *
 * @since 1.0.0
 */
import { describe, expect, it, vi } from 'vitest'
import { readStream } from '@/js/writing/streamClient'
import { createVoiceLearn, isLearnUnavailable, learnRun, LEARN_UNAVAILABLE } from '@/js/writing/voiceLearn'
import { cleanTerms, isValidTone, parseVoiceDraft } from '@/js/writing/voiceDraft'
import { chunkBytes, fakeFetch, sseBytes } from './fixtures/fakeStream'

const TICKET = { ticket: 'tkt', stream_url: 'https://api.test/v1/write/stream', expires_in: 60, run_id: 'run-7', reserved_credits: 3 }

const DRAFT = JSON.stringify({
    tone: 'Warm and direct',
    audience: 'Café owners in Zürich',
    style_notes: 'Short sentences. Lead with the benefit — never adjectives.',
    words_use: ['espresso', 'crema'],
    words_avoid: ['synergy'],
    reading_level: 'Simple',
})

/**
 * The events of a learning run that streams the draft in three pieces.
 *
 * @returns {Array<{event: string, data: Object}>} Events.
 */
function learnEvents() {
    const third = Math.ceil(DRAFT.length / 3)
    return [
        { event: 'meta', data: { run_id: 'run-7', action: 'voice.learn', tier: 'standard', model_family: 'gemini', max_words: 600 } },
        { event: 'delta', data: { text: '```json\n' + DRAFT.slice(0, third) } },
        { event: 'delta', data: { text: DRAFT.slice(third, third * 2) } },
        { event: 'delta', data: { text: DRAFT.slice(third * 2) + '\n```' } },
        { event: 'done', data: { words: 40, credits_charged: 3, credit_balance: 17, stopped: null } },
    ]
}

/**
 * A learning run with a mocked ticket and a fake stream.
 *
 * @param {Object} api Replacement api functions.
 * @param {function} fetchImpl Fake fetch.
 * @returns {Object} Controller and spies.
 */
function setup(api, fetchImpl) {
    const spies = {
        requestTicket: vi.fn(async () => TICKET),
        completeRun: vi.fn(async () => ({ id: 12 })),
        ...api,
    }
    const run = createVoiceLearn({
        readStream: (options) => readStream({ ...options, fetchImpl }),
        handleError: () => false,
        afterRun: () => {},
        api: spies,
    })
    return { run, spies }
}

describe('Learn from my posts run', () => {
    it('streams the draft, saves the run as a voice run and reads the profile', async () => {
        const fetchImpl = fakeFetch(chunkBytes(sseBytes(learnEvents()), 5))
        const { run, spies } = setup({}, fetchImpl)

        await run.start(learnRun([4, 8, 15]))

        expect(spies.requestTicket).toHaveBeenCalledWith(expect.objectContaining({ action: 'voice.learn', input: { post_ids: [4, 8, 15] } }))
        expect(JSON.parse(fetchImpl.calls[0].init.body)).toEqual({ ticket: 'tkt' })
        expect(run.state.status).toBe('done')
        expect(run.state.credits).toBe(3)
        expect(spies.completeRun.mock.calls[0][0]).toMatchObject({ kind: 'voice', cloud_run_id: 'run-7', status: 'done', input: { post_ids: [4, 8, 15] } })
        expect(parseVoiceDraft(run.state.text)).toEqual({
            tone: 'Warm and direct',
            audience: 'Café owners in Zürich',
            style_notes: 'Short sentences. Lead with the benefit — never adjectives.',
            words_use: ['espresso', 'crema'],
            words_avoid: ['synergy'],
            reading_level: 'simple',
        })
    })

    it('says learning is not available yet when Statute Cloud rejects the action', async () => {
        const unavailable = Object.assign(new Error('Learn from my posts is not available on Statute Cloud yet.'), {
            status: 501,
            payload: { code: LEARN_UNAVAILABLE, message: 'Learn from my posts is not available on Statute Cloud yet.' },
        })
        const fetchImpl = fakeFetch([])
        const { run, spies } = setup({ requestTicket: vi.fn(async () => { throw unavailable }) }, fetchImpl)

        await run.start(learnRun([1, 2, 3]))

        expect(run.state.status).toBe('failed')
        expect(isLearnUnavailable(run.state.error)).toBe(true)
        expect(fetchImpl.calls).toHaveLength(0)
        expect(spies.completeRun).not.toHaveBeenCalled()
    })

    it('treats other ticket errors as ordinary failures', async () => {
        const failure = Object.assign(new Error('Pick 3 to 5 published posts.'), { status: 400, payload: { code: 'invalid_run' } })
        const { run } = setup({ requestTicket: vi.fn(async () => { throw failure }) }, fakeFetch([]))

        await run.start(learnRun([1]))

        expect(isLearnUnavailable(run.state.error)).toBe(false)
        expect(run.state.error.message).toBe('Pick 3 to 5 published posts.')
    })
})

describe('parseVoiceDraft', () => {
    it('returns null without a JSON object', () => {
        expect(parseVoiceDraft('Sorry, I cannot help.')).toBeNull()
        expect(parseVoiceDraft('{ not json }')).toBeNull()
        expect(parseVoiceDraft('[1, 2]')).toBeNull()
        expect(parseVoiceDraft(null)).toBeNull()
    })

    it('cuts fields to the profile limits and drops what the profile refuses', () => {
        const draft = parseVoiceDraft(JSON.stringify({
            tone: 'Bold! & loud',
            audience: 'a'.repeat(400),
            style_notes: 7,
            words_use: Array.from({ length: 15 }, (_, i) => `w${i}`),
            words_avoid: 'one, two, , two',
            reading_level: 'phd',
        }))

        expect(draft.tone).toBe('')
        expect(draft.audience).toHaveLength(300)
        expect(draft.style_notes).toBe('')
        expect(draft.words_use).toHaveLength(10)
        expect(draft.words_avoid).toEqual(['one', 'two'])
        expect(draft.reading_level).toBe('general')
    })
})

describe('voice field helpers', () => {
    it('checks tones like the server', () => {
        expect(isValidTone('')).toBe(true)
        expect(isValidTone('Dry-witted but warm')).toBe(true)
        expect(isValidTone('Fröhlich_2')).toBe(true)
        expect(isValidTone('-leading hyphen')).toBe(false)
        expect(isValidTone('x'.repeat(33))).toBe(false)
    })

    it('cleans term lists', () => {
        expect(cleanTerms(' a , b,a,, c ', 2)).toEqual(['a', 'b'])
        expect(cleanTerms(['x'.repeat(120)], 5)[0]).toHaveLength(100)
        expect(cleanTerms(null, 5)).toEqual([])
    })
})
