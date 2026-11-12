/**
 * Tests for the redirect header code helper used by the Redirections screen.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { codeNeedsTarget } from '@/js/lib/redirectCodes'

describe('codeNeedsTarget', () => {
    it('needs a target for redirect codes given as numbers or strings', () => {
        for (const code of [301, 302, 307, '301', '302', '307']) {
            expect(codeNeedsTarget(code)).toBe(true)
        }
    })

    it('needs no target for gone and legal codes given as numbers or strings', () => {
        for (const code of [410, 451, '410', '451']) {
            expect(codeNeedsTarget(code)).toBe(false)
        }
    })
})
