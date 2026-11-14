/**
 * Tests for the Migrations confirm dialog text.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { dataImportDescription } from '@/js/pages/migrations/migrationCopy'

describe('dataImportDescription', () => {
    it('mentions redirects and the 404 log when the importer brings both (Rank Math)', () => {
        const text = dataImportDescription(['titles', 'redirects', '404_logs', 'settings'])
        expect(text).toContain('redirects')
        expect(text).toContain('404 log')
    })

    it('mentions redirects but not the 404 log for SureRank', () => {
        const text = dataImportDescription(['titles', 'redirects', 'robots_txt'])
        expect(text).toContain('redirects')
        expect(text).not.toContain('404')
    })

    it('promises neither redirects nor logs for Yoast, AIOSEO and SEOPress', () => {
        const text = dataImportDescription(['titles', 'descriptions', 'settings'])
        expect(text).toBe('Imports the SEO data stored on each post, term and author.')
    })

    it('falls back to the post data text when no keys are given', () => {
        expect(dataImportDescription(undefined)).toBe('Imports the SEO data stored on each post, term and author.')
    })
})
