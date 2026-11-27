/**
 * Tests for the kicker line of the SEO drawer header.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { objectKicker } from '@/js/seo-drawer/objectKicker'

describe('objectKicker', () => {
    it('names a post by its post type label, such as Article', () => {
        expect(objectKicker('post', 14, 'Article')).toBe('Article · #14')
        expect(objectKicker('post', 9, 'Page')).toBe('Page · #9')
    })

    it('shows only the ID while the post type label loads', () => {
        expect(objectKicker('post', 14, '')).toBe('#14')
    })

    it('names terms and users by their object type', () => {
        expect(objectKicker('term', 5, '')).toBe('Term · #5')
        expect(objectKicker('user', 2, '')).toBe('User · #2')
    })
})
