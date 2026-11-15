/**
 * Tests that an AI button recovers from a short Statute Cloud outage without a page reload.
 *
 * Renders the real AI action button against the real cloud context and
 * dialogs, with `fetch` stubbed, so the context requests can be counted. The
 * suite runs without a DOM, so the button is rendered on the server and its
 * click handler is called from the rendered component.
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { useCloudContext } from '@/js/cloud/cloudContext'
import { closeCloudDialog, useCloudDialogs } from '@/js/cloud/cloudDialogs'
import AiActionButton from '@/js/components/ai/AiActionButton.vue'

/**
 * Render a button with no priced action and return its click handler and run spy.
 *
 * Without a cost key the button checks neither plan nor balance with the
 * server, so every context request comes from the connection check.
 *
 * @since 1.0.0
 *
 * @returns {Promise<{click: Function, run: Function}>}
 */
async function renderButton() {
    const run = vi.fn(async () => ({ ok: true }))
    const vnode = h(AiActionButton, { label: 'Suggest links', run })
    await renderToString(vnode)
    return { click: vnode.component.setupState.onClick, run }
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

describe('AI button after a Statute Cloud outage', () => {
    it('runs the action with one context request once the cloud is back', async () => {
        Object.assign(useCloudContext(), { connected: false, unreachable: true, site_moved: false })
        const fetchMock = serverContext({ connected: true, unreachable: false })
        const { click, run } = await renderButton()

        await click()

        expect(run).toHaveBeenCalledTimes(1)
        expect(fetchMock).toHaveBeenCalledTimes(1)
        expect(useCloudDialogs().dialog).toBe('')
    })

    it('opens the Connect dialog and does not run while the cloud is still unreachable', async () => {
        Object.assign(useCloudContext(), { connected: false, unreachable: true, site_moved: false })
        const fetchMock = serverContext({ connected: false, unreachable: true })
        const { click, run } = await renderButton()

        await click()

        expect(run).not.toHaveBeenCalled()
        expect(fetchMock).toHaveBeenCalledTimes(1)
        expect(useCloudDialogs().dialog).toBe('connect')
    })

    it('opens the Connect dialog without asking the server when the site is not connected', async () => {
        Object.assign(useCloudContext(), { connected: false, unreachable: false, site_moved: false })
        const fetchMock = serverContext({ connected: false, unreachable: false })
        const { click, run } = await renderButton()

        await click()
        await click()

        expect(run).not.toHaveBeenCalled()
        expect(fetchMock).not.toHaveBeenCalled()
        expect(useCloudDialogs().dialog).toBe('connect')
    })

    it('ignores a second click while the cloud is checked again', async () => {
        Object.assign(useCloudContext(), { connected: false, unreachable: true, site_moved: false })
        const fetchMock = serverContext({ connected: true, unreachable: false })
        const { click, run } = await renderButton()

        await Promise.all([click(), click()])

        expect(run).toHaveBeenCalledTimes(1)
        expect(fetchMock).toHaveBeenCalledTimes(1)
    })
})
