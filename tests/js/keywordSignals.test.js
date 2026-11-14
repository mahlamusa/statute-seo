/**
 * Tests for the focus keyword signals shown in the drawer General tab.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { containsKeyword, htmlToText } from '@/js/seo-drawer/keywordSignals'

describe('htmlToText', () => {
    it('drops tags and collapses whitespace', () => {
        expect(htmlToText('<!-- wp:paragraph -->\n<p>Best <strong>trail</strong>\n\nshoes</p>')).toBe('Best trail shoes')
    })

    it('returns an empty string for missing content', () => {
        expect(htmlToText(undefined)).toBe('')
    })
})

describe('containsKeyword', () => {
    it('finds the keyword ignoring case', () => {
        expect(containsKeyword('Best Trail Shoes for winter', 'trail shoes')).toBe(true)
    })

    it('is false when the content does not contain the keyword', () => {
        expect(containsKeyword('Best road shoes', 'trail shoes')).toBe(false)
    })

    it('is false for empty content or an empty keyword', () => {
        expect(containsKeyword('', 'trail')).toBe(false)
        expect(containsKeyword(null, 'trail')).toBe(false)
        expect(containsKeyword('trail', '  ')).toBe(false)
    })
})
