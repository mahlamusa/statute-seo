/**
 * Tests for the cloud audit AI tool card link.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { CLOUD_AUDIT_TOOL_ID, cloudAuditToolUrl } from '@/js/cloud/tools/cloud-audit'

const listed = { cloud: { tools: [{ id: CLOUD_AUDIT_TOOL_ID, label: 'Cloud audit' }] } }

describe('cloudAuditToolUrl', () => {
    it('links to the Site Auditor page from the absolute admin URL', () => {
        expect(cloudAuditToolUrl({ ...listed, adminUrl: 'https://example.test/wp-admin/' }))
            .toBe('https://example.test/wp-admin/admin.php?page=statute-seo-site-auditor')
        expect(cloudAuditToolUrl({ ...listed, adminUrl: 'http://example.test/wp-admin' }))
            .toBe('http://example.test/wp-admin/admin.php?page=statute-seo-site-auditor')
    })

    it('is empty when PHP did not list the tool for this user', () => {
        expect(cloudAuditToolUrl({ cloud: { tools: [] }, adminUrl: 'https://example.test/wp-admin/' })).toBe('')
        expect(cloudAuditToolUrl({ adminUrl: 'https://example.test/wp-admin/' })).toBe('')
        expect(cloudAuditToolUrl(undefined)).toBe('')
    })

    it('is empty without an absolute http(s) admin URL', () => {
        expect(cloudAuditToolUrl(listed)).toBe('')
        expect(cloudAuditToolUrl({ ...listed, adminUrl: '/wp-admin/' })).toBe('')
        expect(cloudAuditToolUrl({ ...listed, adminUrl: 'javascript:alert(1)//' })).toBe('')
    })
})
