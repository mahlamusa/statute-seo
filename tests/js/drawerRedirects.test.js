/**
 * Tests for the drawer Advanced tab Redirects card helpers.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { redirectsTo, toRedirectPath } from '@/js/seo-drawer/redirects'

describe('toRedirectPath', () => {
    it('keeps a path that starts with a slash', () => {
        expect(toRedirectPath(' /old-path/ ')).toBe('/old-path/')
    })

    it('adds the leading slash to a bare path', () => {
        expect(toRedirectPath('old-path/')).toBe('/old-path/')
    })

    it('takes the path and query of a full URL', () => {
        expect(toRedirectPath('https://example.com/old-path/?p=4')).toBe('/old-path/?p=4')
    })

    it('returns an empty string for empty input', () => {
        expect(toRedirectPath('   ')).toBe('')
    })
})

describe('redirectsTo', () => {
    const page = 'https://example.com/new-post/'
    const rows = [
        { id: 1, source_url: '/a/', target_url: 'https://example.com/new-post/' },
        { id: 2, source_url: '/b/', target_url: '/new-post' },
        { id: 3, source_url: '/c/', target_url: 'https://example.com/other/' },
        { id: 4, source_url: '/d/', target_url: 'https://elsewhere.test/new-post/' },
        { id: 5, source_url: '/e/', target_url: '/' },
        { id: 6, source_url: '/f/', target_url: '' },
    ]

    it('keeps redirects whose target is the page, as a URL or a path', () => {
        expect(redirectsTo(rows, page).map((row) => row.id)).toEqual([ 1, 2 ])
    })

    it('matches a home page target only for the home page', () => {
        expect(redirectsTo(rows, 'https://example.com/').map((row) => row.id)).toEqual([ 5 ])
    })

    it('returns nothing without a page URL', () => {
        expect(redirectsTo(rows, '')).toEqual([])
    })
})
