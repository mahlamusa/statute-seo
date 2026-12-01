/**
 * Tests for reading the Statute Cloud connect result from the URL.
 *
 * @since 1.0.0
 */
import { describe, expect, it, vi } from 'vitest'
import { connectErrorMessage, takeConnectCallback } from '@/js/cloud/connectCallback'

/**
 * A window stub at the given query string.
 *
 * @param {string} search Query string, with the leading question mark.
 * @returns {Object} Window with location and a spied history.
 */
function fakeWindow(search) {
    return {
        location: { search, pathname: '/wp-admin/admin.php', hash: '#top' },
        history: { replaceState: vi.fn() },
    }
}

describe('takeConnectCallback', () => {
    it('returns null and leaves the URL alone when the page did not come back from connecting', () => {
        const win = fakeWindow('?page=statute-seo')

        expect(takeConnectCallback(win)).toBeNull()
        expect(win.history.replaceState).not.toHaveBeenCalled()
    })

    it('reports a successful connect and drops the flag from the URL', () => {
        const win = fakeWindow('?page=statute-seo&cloud_connected=1')

        expect(takeConnectCallback(win)).toEqual({ connected: true, error: '' })
        expect(win.history.replaceState).toHaveBeenCalledWith(null, '', '/wp-admin/admin.php?page=statute-seo#top')
    })

    it('explains a known error code and drops it from the URL', () => {
        const win = fakeWindow('?page=statute-seo&cloud_error=invalid_state')

        expect(takeConnectCallback(win)).toEqual({ connected: false, error: connectErrorMessage('invalid_state') })
        expect(connectErrorMessage('invalid_state')).toContain('expired')
        expect(win.history.replaceState).toHaveBeenCalledWith(null, '', '/wp-admin/admin.php?page=statute-seo#top')
    })

    it('never shows the text of an unknown error', () => {
        const win = fakeWindow('?page=statute-seo&cloud_error=Call%20555%201234')

        const result = takeConnectCallback(win)
        expect(result.error).toBe('Statute Cloud did not connect. Connect again.')
        expect(result.error).not.toContain('555')
        expect(win.history.replaceState).toHaveBeenCalledWith(null, '', '/wp-admin/admin.php?page=statute-seo#top')
    })

    it.each(['invalid_state', 'token_request_failed', 'token_exchange_failed'])('gives %s its own sentence', (code) => {
        expect(connectErrorMessage(code)).not.toBe(connectErrorMessage('other'))
    })
})

describe('connectErrorMessage', () => {
    it('explains a return this site could not confirm the user started', () => {
        expect(connectErrorMessage('return_not_verified')).toContain('could not confirm that you started the connection')
    })
})
