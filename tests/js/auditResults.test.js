/**
 * Tests for whether the Site Auditor has results to show.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { hasAuditResults } from '@/js/pages/site-auditor/auditResults'

describe('hasAuditResults', () => {
    it('is false before the first audit completes', () => {
        expect(hasAuditResults({})).toBe(false)
        expect(hasAuditResults([])).toBe(false)
        expect(hasAuditResults(null)).toBe(false)
    })

    it('is true once an audit stored its completion time', () => {
        expect(hasAuditResults({ completed_at: '2026-11-14T12:00:00+00:00', issues: {} })).toBe(true)
    })
})
