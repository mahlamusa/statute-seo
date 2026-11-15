/**
 * Tests for the shared AI action button: the checks it runs before a paid action.
 *
 * The suite runs without a DOM, so the button is rendered on the server and
 * its click handler is called from the rendered component.
 *
 * @since 1.0.0
 */
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { h, reactive } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { confirmCredits, confirmPlan, refreshCloudContext } from '@/js/cloud/cloudContext'
import { openConnectWhenNeeded, openCreditsDialog } from '@/js/cloud/cloudDialogs'
import { handleCloudError } from '@/js/cloud/handleCloudError'
import AiActionButton from '@/js/components/ai/AiActionButton.vue'

const cloud = reactive({})

vi.mock('@/js/cloud/cloudContext', () => ({
    actionCost: vi.fn((context, action) => (action === 'optimize' ? 3 : null)),
    confirmCredits: vi.fn(),
    confirmPlan: vi.fn(),
    ensureCloudContext: vi.fn(),
    refreshCloudContext: vi.fn(),
    useCloudContext: () => cloud,
}))
vi.mock('@/js/cloud/cloudDialogs', () => ({
    openConnectWhenNeeded: vi.fn(),
    openCreditsDialog: vi.fn(),
}))
vi.mock('@/js/cloud/handleCloudError', () => ({ handleCloudError: vi.fn() }))

/**
 * Render the button and return its markup and click handler.
 *
 * @since 1.0.0
 *
 * @param {Object} props Button props; `run` defaults to a resolving stub.
 * @returns {Promise<{html: string, click: Function, run: Function, onDone: Function, onError: Function}>}
 */
async function renderButton(props = {}) {
    const run = props.run || vi.fn(async () => ({ ok: true }))
    const onDone = vi.fn()
    const onError = vi.fn()
    const vnode = h(AiActionButton, { label: 'Optimize', action: 'optimize', ...props, run, onDone, onError })
    const html = await renderToString(vnode)
    return { html, click: vnode.component.setupState.onClick, run, onDone, onError }
}

describe('AiActionButton', () => {
    beforeEach(() => {
        vi.clearAllMocks()
        Object.keys(cloud).forEach((key) => delete cloud[key])
        Object.assign(cloud, { connected: true, plan: 'free', credit_balance: 10 })
        openConnectWhenNeeded.mockResolvedValue(false)
        confirmPlan.mockResolvedValue('')
        confirmCredits.mockResolvedValue(true)
        handleCloudError.mockReturnValue(false)
    })

    it('shows the cost and the balance left', async () => {
        const { html } = await renderButton()

        expect(html).toContain('Optimize')
        expect(html).toContain('3 credits')
        expect(html).toContain('10 left')
    })

    it('runs the action and refreshes the balance when every check passes', async () => {
        const { click, run, onDone } = await renderButton()

        await click()

        expect(run).toHaveBeenCalledTimes(1)
        expect(onDone).toHaveBeenCalledWith({ ok: true })
        expect(refreshCloudContext).toHaveBeenCalledWith(true)
    })

    it('opens the Connect dialog instead of running when the site cannot use Statute Cloud', async () => {
        openConnectWhenNeeded.mockResolvedValue(true)
        const { click, run } = await renderButton()

        await click()

        expect(openConnectWhenNeeded).toHaveBeenCalledTimes(1)
        expect(confirmPlan).not.toHaveBeenCalled()
        expect(run).not.toHaveBeenCalled()
    })

    it('opens the plan gate when the action needs a higher plan', async () => {
        confirmPlan.mockResolvedValue('starter')
        const { click, run } = await renderButton()

        await click()

        expect(confirmPlan).toHaveBeenCalledWith('optimize')
        expect(openCreditsDialog).toHaveBeenCalledWith({ code: 'plan_required', current_plan: 'free', required_plan: 'starter' })
        expect(confirmCredits).not.toHaveBeenCalled()
        expect(run).not.toHaveBeenCalled()
    })

    it('opens the top-up dialog when the balance is below the cost', async () => {
        cloud.credit_balance = 1
        confirmCredits.mockResolvedValue(false)
        const { click, run } = await renderButton()

        await click()

        expect(confirmCredits.mock.calls[0][0]()).toBe(3)
        expect(openCreditsDialog).toHaveBeenCalledWith({ code: 'insufficient_credits', credit_balance: 1 })
        expect(run).not.toHaveBeenCalled()
    })

    it('leaves the balance to the server when it may answer from a free cached result', async () => {
        const { click, run } = await renderButton({ serverChecksCredits: true })

        await click()

        expect(confirmCredits).not.toHaveBeenCalled()
        expect(run).toHaveBeenCalledTimes(1)
    })

    it('leaves a cloud error to its dialog', async () => {
        const err = new Error('credits_exhausted')
        handleCloudError.mockReturnValue(true)
        const { click, onError, onDone } = await renderButton({ run: vi.fn(async () => { throw err }) })

        await click()

        expect(handleCloudError).toHaveBeenCalledWith(err)
        expect(onError).not.toHaveBeenCalled()
        expect(onDone).not.toHaveBeenCalled()
    })

    it('emits any other error for the caller to show', async () => {
        const err = new Error('empty content')
        const { click, onError, onDone } = await renderButton({ run: vi.fn(async () => { throw err }) })

        await click()

        expect(onError).toHaveBeenCalledWith(err)
        expect(onDone).not.toHaveBeenCalled()
        expect(refreshCloudContext).not.toHaveBeenCalled()
    })
})
