/**
 * Tests for openConnectWhenNeeded.
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it } from 'vitest'
import { closeCloudDialog, openConnectWhenNeeded, useCloudDialogs } from '@/js/cloud/cloudDialogs'

describe('openConnectWhenNeeded', () => {
    afterEach(() => closeCloudDialog())

    it('opens the Connect dialog when the site is not connected', () => {
        expect(openConnectWhenNeeded({ connected: false, site_moved: false })).toBe(true)
        expect(useCloudDialogs().dialog).toBe('connect')
        expect(useCloudDialogs().error).toBeNull()
    })

    it('opens the Connect dialog with the reconnect explanation when the site address changed', () => {
        expect(openConnectWhenNeeded({ connected: true, site_moved: true })).toBe(true)
        expect(useCloudDialogs().dialog).toBe('connect')
        expect(useCloudDialogs().error.code).toBe('site_moved')
        expect(useCloudDialogs().error.cta).toBe('connect')
        expect(useCloudDialogs().error.message).toContain('Reconnect to keep using AI.')
    })

    it('lets the action run when the site is connected from the same address', () => {
        expect(openConnectWhenNeeded({ connected: true, site_moved: false })).toBe(false)
        expect(useCloudDialogs().dialog).toBe('')
    })
})
