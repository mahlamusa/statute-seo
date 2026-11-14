/**
 * Tests for the drawer Advanced tab Redirects card helpers.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { isSameRedirectPath, redirectSearchText, redirectsTo, toRedirectPath } from '@/js/seo-drawer/redirects'

describe('toRedirectPath', () => {
    it('keeps a path that starts with a slash', () => {
        expect(toRedirectPath(' /old-path/ ')).toBe('/old-path/')
    })

    it('adds the leading slash to a bare path', () => {
        expect(toRedirectPath('old-path/')).toBe('/old-path/')
    })

    it('takes the path of a full URL without its query', () => {
        expect(toRedirectPath('https://example.com/old-path/?p=4')).toBe('/old-path/')
    })

    it('drops the query and fragment of a typed path', () => {
        expect(toRedirectPath('/old-path/?utm=x#top')).toBe('/old-path/')
    })

    it('returns an empty string for empty input', () => {
        expect(toRedirectPath('   ')).toBe('')
    })
})

describe('isSameRedirectPath', () => {
    it('ignores case and a trailing slash, like front-end redirect matching', () => {
        expect(isSameRedirectPath('/New-Post', '/new-post/')).toBe(true)
    })

    it('tells different paths apart', () => {
        expect(isSameRedirectPath('/new-post-2/', '/new-post/')).toBe(false)
    })
})

describe('redirectSearchText', () => {
    it('uses the page path without a trailing slash', () => {
        expect(redirectSearchText('https://example.com/blog/new-post/')).toBe('/blog/new-post')
    })

    it('keeps the query of a plain permalink', () => {
        expect(redirectSearchText('https://example.com/?p=12')).toBe('?p=12')
    })

    it('is empty for the home page', () => {
        expect(redirectSearchText('https://example.com/')).toBe('')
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

    it('does not match home page targets for a plain permalink', () => {
        const draft = [ ...rows, { id: 7, source_url: '/g/', target_url: 'https://example.com/?p=12' } ]
        expect(redirectsTo(draft, 'https://example.com/?p=12').map((row) => row.id)).toEqual([ 7 ])
    })

    it('returns nothing without a page URL', () => {
        expect(redirectsTo(rows, '')).toEqual([])
    })
})
