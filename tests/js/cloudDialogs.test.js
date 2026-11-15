/**
 * Tests for openConnectWhenNeeded and the Try again check of the Connect dialog.
 *
 * Runs against the real shared cloud context with `fetch` stubbed, so each
 * test can count the context requests the helpers send.
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { useCloudContext } from '@/js/cloud/cloudContext'
import { closeCloudDialog, openConnectDialog, openConnectWhenNeeded, retryCloudConnection, useCloudDialogs } from '@/js/cloud/cloudDialogs'

/**
 * Put the shared cloud context in a state.
 *
 * @since 1.0.0
 *
 * @param {Object} context Context fields to set.
 * @returns {void}
 */
function cloudState(context) {
    Object.assign(useCloudContext(), { connected: true, unreachable: false, site_moved: false }, context)
}

/**
 * Stub fetch so the context route answers with a context.
 *
 * @since 1.0.0
 *
 * @param {Object} context Context the server returns.
 * @returns {Function} The fetch mock.
 */
function serverContext(context) {
    const fetchMock = vi.fn().mockResolvedValue({ ok: true, json: () => Promise.resolve(context) })
    vi.stubGlobal('fetch', fetchMock)
    return fetchMock
}

afterEach(() => {
    closeCloudDialog()
    vi.unstubAllGlobals()
})

describe('openConnectWhenNeeded', () => {
    it('opens the Connect dialog without asking the server when the site is not connected', async () => {
        cloudState({ connected: false })
        const fetchMock = serverContext({ connected: false, unreachable: false })

        expect(await openConnectWhenNeeded()).toBe(true)
        expect(useCloudDialogs().dialog).toBe('connect')
        expect(useCloudDialogs().error).toBeNull()
        expect(fetchMock).not.toHaveBeenCalled()
    })

    it('opens the Connect dialog with the reconnect explanation when the site address changed', async () => {
        cloudState({ site_moved: true })
        const fetchMock = serverContext({})

        expect(await openConnectWhenNeeded()).toBe(true)
        expect(useCloudDialogs().dialog).toBe('connect')
        expect(useCloudDialogs().error.code).toBe('site_moved')
        expect(useCloudDialogs().error.cta).toBe('connect')
        expect(useCloudDialogs().error.message).toContain('Reconnect to keep using AI.')
        expect(fetchMock).not.toHaveBeenCalled()
    })

    it('lets the action run when the site is connected from the same address', async () => {
        cloudState({})
        const fetchMock = serverContext({})

        expect(await openConnectWhenNeeded()).toBe(false)
        expect(useCloudDialogs().dialog).toBe('')
        expect(fetchMock).not.toHaveBeenCalled()
    })

    it('lets the action run with one context request when Statute Cloud is back after an outage', async () => {
        cloudState({ connected: false, unreachable: true })
        const fetchMock = serverContext({ connected: true, unreachable: false })

        expect(await openConnectWhenNeeded()).toBe(false)
        expect(useCloudDialogs().dialog).toBe('')
        expect(fetchMock).toHaveBeenCalledTimes(1)
        expect(fetchMock.mock.calls[0][0]).toContain('cloud/context')
        expect(fetchMock.mock.calls[0][0]).toContain('refresh=1')
        expect(useCloudContext().connected).toBe(true)
    })

    it('opens the Connect dialog when Statute Cloud is still unreachable', async () => {
        cloudState({ connected: false, unreachable: true })
        const fetchMock = serverContext({ connected: false, unreachable: true })

        expect(await openConnectWhenNeeded()).toBe(true)
        expect(useCloudDialogs().dialog).toBe('connect')
        expect(fetchMock).toHaveBeenCalledTimes(1)
    })

    it('opens the Connect dialog when the context request fails during the outage', async () => {
        cloudState({ connected: false, unreachable: true })
        const fetchMock = vi.fn().mockRejectedValue(new TypeError('Failed to fetch'))
        vi.stubGlobal('fetch', fetchMock)

        expect(await openConnectWhenNeeded()).toBe(true)
        expect(useCloudDialogs().dialog).toBe('connect')
        expect(fetchMock).toHaveBeenCalledTimes(1)
    })
})

describe('retryCloudConnection', () => {
    it('closes the dialog when Statute Cloud is back', async () => {
        cloudState({ connected: false, unreachable: true })
        openConnectDialog()
        const fetchMock = serverContext({ connected: true, unreachable: false })

        expect(await retryCloudConnection()).toBe(true)
        expect(useCloudDialogs().dialog).toBe('')
        expect(fetchMock).toHaveBeenCalledTimes(1)
    })

    it('keeps the dialog open while Statute Cloud is still unreachable', async () => {
        cloudState({ connected: false, unreachable: true })
        openConnectDialog()
        serverContext({ connected: false, unreachable: true })

        expect(await retryCloudConnection()).toBe(false)
        expect(useCloudDialogs().dialog).toBe('connect')
    })

    it('keeps the dialog open as the Connect prompt when the cloud answers but the site is not connected', async () => {
        cloudState({ connected: false, unreachable: true })
        openConnectDialog()
        serverContext({ connected: false, unreachable: false })

        expect(await retryCloudConnection()).toBe(false)
        expect(useCloudDialogs().dialog).toBe('connect')
        expect(useCloudContext().unreachable).toBe(false)
    })

    it('shows the reconnect explanation when the cloud is back but the site address changed', async () => {
        cloudState({ connected: false, unreachable: true })
        openConnectDialog()
        serverContext({ connected: true, unreachable: false, site_moved: true })

        expect(await retryCloudConnection()).toBe(false)
        expect(useCloudDialogs().dialog).toBe('connect')
        expect(useCloudDialogs().error.code).toBe('site_moved')
    })
})
