/**
 * Tests for the shared cloud URL helpers.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { httpUrl, withQuery } from '@/js/cloud/urls'

describe('httpUrl', () => {
    it('keeps http and https links and drops anything else', () => {
        expect(httpUrl('https://hub.statuteseo.com/billing')).toBe('https://hub.statuteseo.com/billing')
        expect(httpUrl('HTTP://example.test/x')).toBe('HTTP://example.test/x')
        expect(httpUrl('javascript:alert(1)')).toBe('')
        expect(httpUrl(' javascript:alert(1)')).toBe('')
        expect(httpUrl('data:text/html,x')).toBe('')
        expect(httpUrl('//evil.test')).toBe('')
        expect(httpUrl('/wp-admin/admin.php')).toBe('')
        expect(httpUrl(null)).toBe('')
        expect(httpUrl(42)).toBe('')
    })
})

describe('withQuery', () => {
    it('starts the query string on a URL without one', () => {
        expect(withQuery('/wp-json/statute-seo/v1/rank-tracking', { days: 30 })).toBe('/wp-json/statute-seo/v1/rank-tracking?days=30')
    })

    it('joins with an ampersand on a plain permalinks URL', () => {
        expect(withQuery('https://example.test/?rest_route=/statute-seo/v1/cloud/context', { refresh: 1, billing: 1 }))
            .toBe('https://example.test/?rest_route=/statute-seo/v1/cloud/context&refresh=1&billing=1')
    })

    it('accepts URLSearchParams and encodes values', () => {
        expect(withQuery('/wp-json/wp/v2/search', new URLSearchParams({ search: 'a&b c', subtype: 'post,page' })))
            .toBe('/wp-json/wp/v2/search?search=a%26b+c&subtype=post%2Cpage')
    })

    it('returns the URL unchanged when there are no parameters', () => {
        expect(withQuery('https://example.test/?rest_route=/x', {})).toBe('https://example.test/?rest_route=/x')
    })
})
