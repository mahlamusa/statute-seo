/**
 * Tests for reading the Search Console REST errors.
 *
 * @since 1.0.0
 */
import { describe, expect, it, vi } from 'vitest'
import { coverageColumns, defaultProperty, gscConnectErrorMessage, isNotCovering, needsStatusReload, selectPropertyErrorMessage, takeGscCallback } from '@/js/cloud/searchConsole'

/**
 * An Axios-shaped error carrying a REST error body.
 *
 * @param {Object} data REST error body.
 * @returns {Object} Error.
 */
function restError(data) {
    return { response: { data } }
}

describe('needsStatusReload', () => {
    it('reloads when the server cleared the property or the connection', () => {
        expect(needsStatusReload(restError({ code: 'gsc_property_required' }))).toBe(true)
        expect(needsStatusReload(restError({ code: 'gsc_not_connected' }))).toBe(true)
    })

    it('does not reload for other failures', () => {
        expect(needsStatusReload(restError({ code: 'gsc_upstream_error' }))).toBe(false)
        expect(needsStatusReload(restError({}))).toBe(false)
        expect(needsStatusReload(new Error('Network Error'))).toBe(false)
        expect(needsStatusReload(undefined)).toBe(false)
    })
})

describe('selectPropertyErrorMessage', () => {
    it('explains a property Statute Cloud refuses for this site', () => {
        expect(selectPropertyErrorMessage(restError({ code: 'property_not_owned', message: 'Raw' }))).toContain('cannot use that property for this site')
        expect(selectPropertyErrorMessage(restError({ code: 'property_not_for_site', message: 'Raw' }))).toBe('This property does not cover this site’s address.')
    })

    it('falls back to the server message, then a generic one', () => {
        expect(selectPropertyErrorMessage(restError({ code: 'unknown_property', message: 'Not in account.' }))).toBe('Not in account.')
        expect(selectPropertyErrorMessage(new Error('Network Error'))).toBe('Could not select that property.')
    })
})

describe('defaultProperty', () => {
    it('picks the first property that covers this site', () => {
        expect(defaultProperty([
            { siteUrl: 'sc-domain:other.com', coversSite: false },
            { siteUrl: 'https://example.com/', coversSite: true },
            { siteUrl: 'sc-domain:example.com', coversSite: true },
        ])).toBe('https://example.com/')
    })

    it('picks nothing when no property is flagged as covering', () => {
        expect(defaultProperty([{ siteUrl: 'https://example.com/' }])).toBe(null)
        expect(defaultProperty([])).toBe(null)
        expect(defaultProperty(undefined)).toBe(null)
    })
})

describe('isNotCovering', () => {
    it('marks only properties flagged as not covering', () => {
        expect(isNotCovering({ coversSite: false })).toBe(true)
        expect(isNotCovering({ coversSite: true })).toBe(false)
        expect(isNotCovering({ siteUrl: 'https://example.com/' })).toBe(false)
    })
})

/**
 * A window stub at the given query string.
 *
 * @param {string} search Query string, with the leading question mark.
 * @returns {Object} Window with location and a spied history.
 */
function fakeWindow(search) {
    return {
        location: { search, pathname: '/wp-admin/admin.php', hash: '' },
        history: { replaceState: vi.fn() },
    }
}

describe('takeGscCallback', () => {
    it('leaves the URL alone when the page did not come back from Google', () => {
        const win = fakeWindow('?page=statute-seo-search-console')

        expect(takeGscCallback(win)).toBe('')
        expect(win.history.replaceState).not.toHaveBeenCalled()
    })

    it('returns no error after a successful connection and drops the flag', () => {
        const win = fakeWindow('?page=statute-seo-search-console&gsc_connected=1')

        expect(takeGscCallback(win)).toBe('')
        expect(win.history.replaceState).toHaveBeenCalledWith(null, '', '/wp-admin/admin.php?page=statute-seo-search-console')
    })

    it('turns the error code into a sentence and drops it from the URL', () => {
        const win = fakeWindow('?page=statute-seo-search-console&gsc_error=access_denied')

        expect(takeGscCallback(win)).toBe(gscConnectErrorMessage('access_denied'))
        expect(takeGscCallback(win)).toContain('access was not allowed')
        expect(win.history.replaceState).toHaveBeenCalledWith(null, '', '/wp-admin/admin.php?page=statute-seo-search-console')
    })

    it('explains a Google grant without Search Console read access', () => {
        const win = fakeWindow('?page=statute-seo-search-console&gsc_error=scope_not_granted')

        expect(takeGscCallback(win)).toBe(gscConnectErrorMessage('scope_not_granted'))
        expect(gscConnectErrorMessage('scope_not_granted')).toContain('permission to view your Search Console data was not given')
    })

    it('explains that Google took too long to answer', () => {
        expect(gscConnectErrorMessage('cloud_timeout')).toContain('Google took too long to answer')
    })

    it('never shows text from the URL', () => {
        const win = fakeWindow('?page=statute-seo-search-console&gsc_error=Call%20this%20number')

        expect(takeGscCallback(win)).toBe('Google Search Console did not connect. Connect again.')
    })
})

describe('coverageColumns', () => {
    it('shows only the columns the rows carry', () => {
        const columns = coverageColumns([ { url: 'https://example.com/a', error_type: 'Not found (404)' } ])

        expect(columns.map((c) => c.key)).toEqual(['error_type'])
    })

    it('adds reason and last crawl when the rows have them', () => {
        const columns = coverageColumns([
            { url: 'https://example.com/a', error_type: 'Soft 404' },
            { url: 'https://example.com/b', reason: 'Blocked', last_crawl: '2026-11-01' },
        ])

        expect(columns.map((c) => c.key)).toEqual(['error_type', 'reason', 'last_crawl'])
    })

    it('shows no extra columns without rows', () => {
        expect(coverageColumns(undefined)).toEqual([])
    })
})
