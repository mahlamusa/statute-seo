/**
 * Tests for showing a stored UTC time in the browser's time zone.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { localDateTime } from '@/js/lib/localDateTime'

describe('localDateTime', () => {
    it('is empty for a missing or invalid time', () => {
        expect(localDateTime('')).toBe('')
        expect(localDateTime(null)).toBe('')
        expect(localDateTime('not a date')).toBe('')
    })

    it('formats the UTC instant, not the wall-clock digits', () => {
        const iso = '2026-11-14T12:00:00+00:00'
        const expected = new Date(Date.UTC(2026, 10, 14, 12, 0, 0)).toLocaleString('en-US', { dateStyle: 'medium', timeStyle: 'short' })
        expect(localDateTime(iso, 'en-US')).toBe(expected)
    })
})
