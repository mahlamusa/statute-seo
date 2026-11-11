/**
 * Tests for the Posts-list "Optimize SEO" bulk action dialogs.
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it } from 'vitest'
import { openBulkOptimize, showBulkOptimizeError } from '@/js/seo-drawer/triggers/bulkOptimize'
import { closeOptimizeScope, openOptimizeScope, useOptimizeScope } from '@/js/seo-drawer/optimize/useOptimizeScope'
import { closeCloudDialog, useCloudDialogs } from '@/js/cloud/cloudDialogs'

afterEach(() => {
    closeOptimizeScope()
    closeCloudDialog()
})

describe('openBulkOptimize', () => {
    it('opens the scope modal when the site is connected', () => {
        const onConfirm = () => {}

        expect(openBulkOptimize(['4', '7'], onConfirm, { connected: true })).toBe(true)
        expect(useOptimizeScope().open).toBe(true)
        expect(useOptimizeScope().postIds).toEqual([4, 7])
        expect(useOptimizeScope().bulk).toBe(true)
        expect(useCloudDialogs().dialog).toBe('')
    })

    it('leaves the single-post scope modal as a fresh-audit preview', () => {
        openOptimizeScope({ postIds: [4], onConfirm: () => {} })

        expect(useOptimizeScope().bulk).toBe(false)
    })

    it('opens the Connect dialog instead when the site is not connected', () => {
        expect(openBulkOptimize(['4'], () => {}, { connected: false, unreachable: false })).toBe(false)
        expect(useOptimizeScope().open).toBe(false)
        expect(useCloudDialogs().dialog).toBe('connect')
    })

    it('opens the Connect dialog when Statute Cloud is unreachable', () => {
        expect(openBulkOptimize(['4'], () => {}, { connected: false, unreachable: true })).toBe(false)
        expect(useCloudDialogs().dialog).toBe('connect')
    })
})

describe('showBulkOptimizeError', () => {
    it('opens the credits dialog for a credit shortfall', () => {
        const error = { code: 'insufficient_credits', message: 'Top up.', cta: 'top_up', credit_balance: 2 }

        expect(showBulkOptimizeError({ bulkOptimizeError: error })).toBe(true)
        expect(useCloudDialogs().dialog).toBe('credits')
        expect(useCloudDialogs().error.credit_balance).toBe(2)
    })

    it('opens the credits dialog for a plan gate', () => {
        expect(showBulkOptimizeError({ bulkOptimizeError: { code: 'plan_required', message: 'Upgrade.', cta: 'upgrade' } })).toBe(true)
        expect(useCloudDialogs().dialog).toBe('credits')
        expect(useCloudDialogs().error.code).toBe('plan_required')
    })

    it('opens the Connect dialog when the connection was lost', () => {
        expect(showBulkOptimizeError({ bulkOptimizeError: { code: 'not_connected', message: 'Connect.', cta: 'connect' } })).toBe(true)
        expect(useCloudDialogs().dialog).toBe('connect')
    })

    it('does nothing without a pending error', () => {
        expect(showBulkOptimizeError({})).toBe(false)
        expect(showBulkOptimizeError(undefined)).toBe(false)
        expect(useCloudDialogs().dialog).toBe('')
    })
})
