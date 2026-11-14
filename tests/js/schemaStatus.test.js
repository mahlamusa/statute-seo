/**
 * Tests for the JSON-LD check pill in the drawer Schema tab.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { jsonLdStatus } from '@/js/seo-drawer/schemaStatus'

/**
 * Criteria map holding one schema_jsonld_valid result.
 *
 * @param {string} status Criterion status.
 * @returns {Object} Criteria keyed by section.
 */
function criteriaWith(status) {
    return {
        basic_seo: [ { id: 'focus_keyword_set', status: 'pass', message: 'ok' } ],
        technical: [ { id: 'schema_jsonld_valid', status, message: 'From the audit.' } ],
    }
}

describe('jsonLdStatus', () => {
    it('shows Valid only when the audit passed the JSON-LD check', () => {
        expect(jsonLdStatus(criteriaWith('pass'))).toEqual({
            tone: 'green',
            icon: 'check',
            label: 'Valid',
            message: 'From the audit.',
        })
    })

    it('shows Invalid when a JSON-LD block is malformed', () => {
        expect(jsonLdStatus(criteriaWith('warning'))).toMatchObject({ tone: 'red', label: 'Invalid' })
    })

    it('shows Not found when the page has no JSON-LD', () => {
        expect(jsonLdStatus(criteriaWith('fail'))).toMatchObject({ tone: 'gold', label: 'Not found' })
    })

    it('shows nothing when the page could not be checked', () => {
        expect(jsonLdStatus(criteriaWith('info'))).toBeNull()
    })

    it('shows nothing before an audit has run', () => {
        expect(jsonLdStatus({})).toBeNull()
        expect(jsonLdStatus(undefined)).toBeNull()
    })
})
