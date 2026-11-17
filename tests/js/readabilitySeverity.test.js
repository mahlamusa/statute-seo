/**
 * Tests for the AI readability finding level pill.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { readabilitySeverity } from '@/js/seo-drawer/readabilitySeverity'

describe('readabilitySeverity', () => {
    it('shows critical findings as a red Critical pill', () => {
        expect(readabilitySeverity('critical')).toEqual({ tone: 'red', label: 'Critical' })
    })

    it('shows warning findings as a gold Warning pill', () => {
        expect(readabilitySeverity('warning')).toEqual({ tone: 'gold', label: 'Warning' })
    })

    it('shows info findings as a neutral Info pill', () => {
        expect(readabilitySeverity('info')).toEqual({ tone: 'neutral', label: 'Info' })
    })

    it('shows a missing or unknown level as Info', () => {
        expect(readabilitySeverity(undefined)).toEqual({ tone: 'neutral', label: 'Info' })
        expect(readabilitySeverity('high')).toEqual({ tone: 'neutral', label: 'Info' })
    })
})
