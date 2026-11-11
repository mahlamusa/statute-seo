/**
 * Tests for reading the Search Console REST errors.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { defaultProperty, isNotCovering, needsStatusReload, selectPropertyErrorMessage } from '@/js/cloud/searchConsole'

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
