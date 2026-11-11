/**
 * Tests for the drawer robots checkbox mapping.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { hasDirective, withDirective } from '@/js/seo-drawer/robots'

describe('hasDirective', () => {
    it('finds a stored directive', () => {
        expect(hasDirective(['nofollow', 'noindex'], 'noindex')).toBe(true)
        expect(hasDirective(['nofollow'], 'noindex')).toBe(false)
    })

    it('treats a missing list as no directives', () => {
        expect(hasDirective('', 'noindex')).toBe(false)
        expect(hasDirective(undefined, 'noindex')).toBe(false)
    })
})

describe('withDirective', () => {
    it('adds a directive and keeps the others', () => {
        expect(withDirective(['noarchive'], 'noindex', true)).toEqual(['noarchive', 'noindex'])
    })

    it('does not add a directive twice', () => {
        expect(withDirective(['noindex'], 'noindex', true)).toEqual(['noindex'])
    })

    it('removes a directive and keeps the others', () => {
        expect(withDirective(['noarchive', 'noindex', 'nofollow'], 'noindex', false)).toEqual(['noarchive', 'nofollow'])
    })

    it('starts from an empty list when none is stored', () => {
        expect(withDirective('', 'nofollow', true)).toEqual(['nofollow'])
    })

    it('does not change the list it was given', () => {
        const list = ['noindex']
        withDirective(list, 'nofollow', true)
        expect(list).toEqual(['noindex'])
    })
})
