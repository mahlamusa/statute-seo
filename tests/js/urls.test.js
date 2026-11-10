/**
 * Tests for the shared cloud URL helpers.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { httpUrl } from '@/js/cloud/urls'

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
