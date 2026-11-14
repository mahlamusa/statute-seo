/**
 * Tests for the server-sent events parser: chunk boundaries and multi-byte characters.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { createSseParser } from '@/js/writing/sseParser'
import { chunkBytes, sampleEvents, sseBytes } from './fixtures/fakeStream'

/**
 * Parse bytes delivered in the given chunk sizes.
 *
 * @param {Uint8Array} bytes Bytes.
 * @param {number|number[]} sizes Chunk size(s).
 * @returns {Array} Events.
 */
function parseAll(bytes, sizes) {
    const parser = createSseParser()
    const events = []
    for (const chunk of chunkBytes(bytes, sizes)) events.push(...parser.push(chunk))
    events.push(...parser.flush())
    return events
}

const whole = parseAll(sseBytes(sampleEvents()), 100000)

describe('createSseParser', () => {
    it('reads every event of a body delivered in one chunk', () => {
        expect(whole.map((e) => e.event)).toEqual(['meta', 'delta', 'delta', 'usage', 'delta', 'done'])
        expect(JSON.parse(whole[2].data).text).toBe('€5 日本語 ')
    })

    it('gives the same events however the bytes are cut, even through multi-byte characters', () => {
        const bytes = sseBytes(sampleEvents())
        // One byte at a time cuts every 2, 3 and 4 byte character in the middle.
        expect(parseAll(bytes, 1)).toEqual(whole)
        for (const size of [2, 3, 5, 7, 11, [1, 4, 2, 9]]) {
            expect(parseAll(bytes, size)).toEqual(whole)
        }
    })

    it('keeps a character whose bytes arrive in separate chunks', () => {
        const parser = createSseParser()
        const bytes = new TextEncoder().encode('event: delta\ndata: {"text":"😀"}\n\n')
        const emoji = bytes.indexOf(0xf0)
        // Cut between the first and second byte of the four byte character.
        expect(parser.push(bytes.slice(0, emoji + 1))).toEqual([])
        const events = parser.push(bytes.slice(emoji + 1))
        expect(JSON.parse(events[0].data).text).toBe('😀')
    })

    it('waits for the data line when the event line arrives alone', () => {
        const parser = createSseParser()
        expect(parser.push(new TextEncoder().encode('event: delta\n'))).toEqual([])
        expect(parser.push(new TextEncoder().encode('data: {"text":"a"}\n'))).toEqual([])
        expect(parser.push(new TextEncoder().encode('\n'))).toEqual([{ event: 'delta', data: '{"text":"a"}' }])
    })

    it('returns two events that arrive in one chunk', () => {
        const events = parseAll(sseBytes([{ event: 'delta', data: { text: 'a' } }, { event: 'delta', data: { text: 'b' } }]), 1000)
        expect(events).toHaveLength(2)
    })

    it('reads CRLF line ends, even when the CR and LF are in different chunks', () => {
        const bytes = sseBytes(sampleEvents(), '\r\n')
        expect(parseAll(bytes, 1)).toEqual(whole)
        expect(parseAll(bytes, 100000)).toEqual(whole)
    })

    it('joins several data lines with a newline and ignores comments, ids and retry', () => {
        const text = ': keep-alive\nid: 7\nretry: 100\nevent: delta\ndata: line one\ndata: line two\n\n'
        const events = parseAll(new TextEncoder().encode(text), 4)
        expect(events).toEqual([{ event: 'delta', data: 'line one\nline two' }])
    })

    it('treats an event without a name as a message, and drops one without data', () => {
        const events = parseAll(new TextEncoder().encode('data: x\n\nevent: ping\n\n'), 100)
        expect(events).toEqual([{ event: 'message', data: 'x' }])
    })

    it('returns the last event on flush when the stream ends without a blank line', () => {
        const events = parseAll(new TextEncoder().encode('event: done\ndata: {"words":1}'), 100)
        expect(events).toEqual([{ event: 'done', data: '{"words":1}' }])
    })

    it('does not fail on invalid UTF-8', () => {
        const parser = createSseParser()
        const events = [...parser.push(Uint8Array.from([...new TextEncoder().encode('data: a'), 0xff, ...new TextEncoder().encode('b\n\n')])), ...parser.flush()]
        expect(events).toHaveLength(1)
        expect(events[0].data).toContain('b')
    })
})
