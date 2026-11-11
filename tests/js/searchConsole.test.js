/**
 * Tests for reading the Search Console REST errors.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { needsStatusReload, selectPropertyErrorMessage } from '@/js/cloud/searchConsole'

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
        const owned = selectPropertyErrorMessage(restError({ code: 'property_not_owned', message: 'Raw' }))
        const forSite = selectPropertyErrorMessage(restError({ code: 'property_not_for_site', message: 'Raw' }))
        expect(owned).toContain('cannot use that property for this site')
        expect(forSite).toBe(owned)
    })

    it('falls back to the server message, then a generic one', () => {
        expect(selectPropertyErrorMessage(restError({ code: 'unknown_property', message: 'Not in account.' }))).toBe('Not in account.')
        expect(selectPropertyErrorMessage(new Error('Network Error'))).toBe('Could not select that property.')
    })
})
