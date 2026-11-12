/**
 * Tests for which Site Auditor findings offer Optimize with AI.
 *
 * @since 1.0.0
 */
import { readFileSync } from 'fs'
import path from 'path'
import { fileURLToPath } from 'url'
import { describe, expect, it } from 'vitest'
import { POST_FINDING_TYPES, isPostFinding } from '@/js/pages/site-auditor/auditOptimize'

const engine = readFileSync(path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../src/PHP/Audit/SiteAuditEngine.php'), 'utf8')

describe('isPostFinding', () => {
    it('offers Optimize with AI on post findings', () => {
        expect(isPostFinding({ type: 'missing_meta_description' })).toBe(true)
        expect(isPostFinding({ type: 'thin_content' })).toBe(true)
    })

    it('leaves author, term and site findings out', () => {
        expect(isPostFinding({ type: 'users_missing_meta_description' })).toBe(false)
        expect(isPostFinding({ type: 'terms_missing_seo_title' })).toBe(false)
        expect(isPostFinding({ type: 'no_ssl' })).toBe(false)
        expect(isPostFinding(null)).toBe(false)
    })

    it('names only finding types the Site Auditor reports', () => {
        POST_FINDING_TYPES.forEach((type) => expect(engine).toContain(`'type'    => '${type}'`))
    })
})
