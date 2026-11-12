/**
 * Tests for the bulk progress banner poll backoff.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { MAX_POLL_FAILURES, bulkPollDelay } from '@/js/lib/bulkPoll'

describe('bulkPollDelay', () => {
    it('polls at the base interval when nothing failed', () => {
        expect(bulkPollDelay(0, 3000)).toBe(3000)
    })

    it('keeps polling with a longer delay after each failure in a row', () => {
        const first = bulkPollDelay(1, 3000)
        const second = bulkPollDelay(2, 3000)
        expect(first).toBeGreaterThan(3000)
        expect(second).toBeGreaterThan(first)
    })

    it('stops after three failures in a row', () => {
        expect(MAX_POLL_FAILURES).toBe(3)
        expect(bulkPollDelay(3, 3000)).toBeNull()
        expect(bulkPollDelay(4, 3000)).toBeNull()
    })
})
