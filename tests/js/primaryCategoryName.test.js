/**
 * Tests for the %primary_category% value the SEO drawer previews.
 *
 * @since 1.0.0
 */

import { describe, expect, it } from 'vitest'
import { primaryCategoryName } from '@/js/seo-drawer/useTemplateResolver'

const categories = [
    { id: 3, name: 'News' },
    { id: 4, name: 'Guides' },
]

describe('primaryCategoryName', () => {
    it('uses the chosen primary category', () => {
        expect(primaryCategoryName(categories, 4)).toBe('Guides')
    })

    it('falls back to the first category without a primary', () => {
        expect(primaryCategoryName(categories, 0)).toBe('News')
    })

    it('falls back to the first category when the primary is no longer saved', () => {
        expect(primaryCategoryName(categories, 9)).toBe('News')
    })

    it('is empty without categories', () => {
        expect(primaryCategoryName([], 4)).toBe('')
        expect(primaryCategoryName(undefined, 0)).toBe('')
    })
})
