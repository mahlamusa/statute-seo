/**
 * Tests for the tab bar arrow key navigation.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { nextTabKey } from '@/js/lib/tabKeys'

const KEYS = ['overview', 'voices', 'history']

describe('nextTabKey', () => {
    it('moves right and left, wrapping at the ends', () => {
        expect(nextTabKey(KEYS, 'overview', 'ArrowRight')).toBe('voices')
        expect(nextTabKey(KEYS, 'history', 'ArrowRight')).toBe('overview')
        expect(nextTabKey(KEYS, 'voices', 'ArrowLeft')).toBe('overview')
        expect(nextTabKey(KEYS, 'overview', 'ArrowLeft')).toBe('history')
    })

    it('moves to the first and last tab with Home and End', () => {
        expect(nextTabKey(KEYS, 'voices', 'Home')).toBe('overview')
        expect(nextTabKey(KEYS, 'voices', 'End')).toBe('history')
    })

    it('ignores other keys and an empty tab bar', () => {
        expect(nextTabKey(KEYS, 'voices', 'Enter')).toBeNull()
        expect(nextTabKey(KEYS, 'voices', 'ArrowDown')).toBeNull()
        expect(nextTabKey([], 'voices', 'ArrowRight')).toBeNull()
    })

    it('starts from the first tab when the current one is gone', () => {
        expect(nextTabKey(KEYS, 'write', 'ArrowRight')).toBe('voices')
    })
})
