/**
 * Tests the 404 Monitor settings tab: the save request, its error and the values it loads back.
 *
 * @vitest-environment jsdom
 *
 * @since 1.0.0
 */
import { createApp, h, nextTick } from 'vue'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const api = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn() }))
const message = vi.hoisted(() => ({ success: vi.fn(), error: vi.fn() }))
vi.mock('@/js/api', () => ({ default: api }))
vi.mock('ant-design-vue', () => ({ message }))

const STORED = {
    mode: 'simple',
    ignore_query_params: true,
    exclude_patterns: '/wp-admin/',
    log_limit: 500,
}

// The part of the settings schema the save response carries that bounds the log limit.
const SCHEMA = { '404_monitor': { fields: { log_limit: { type: 'integer', min: 10, max: 100000 } } } }

/**
 * Let pending requests and renders settle.
 *
 * @returns {Promise<void>}
 */
async function settle() {
    await new Promise((resolve) => setTimeout(resolve, 0))
    await nextTick()
}

/**
 * Mount the 404 Monitor page and open its Settings tab.
 *
 * The page reads the page config when its module loads, so the module is
 * imported fresh for each mount.
 *
 * @returns {Promise<HTMLElement>} Element the page is mounted in.
 */
async function mountSettingsTab() {
    vi.resetModules()
    const { default: Monitor404 } = await import('@/js/pages/Monitor404.vue')
    const el = document.createElement('div')
    document.body.appendChild(el)
    createApp({ render: () => h(Monitor404) }).mount(el)
    await settle()
    const tab = [...el.querySelectorAll('.tab')].find((b) => b.textContent.trim() === 'Settings')
    tab.click()
    await settle()
    return el
}

/**
 * Click the Save Settings button.
 *
 * @param {HTMLElement} el Element the page is mounted in.
 * @returns {Promise<void>}
 */
async function save(el) {
    el.querySelector('.btn--primary').click()
    await settle()
}

describe('404 Monitor settings tab', () => {
    beforeEach(() => {
        window.statuteSeoConfig = {
            currentUser: { canManageSiteWide: true },
            settings: { '404_monitor': { ...STORED } },
        }
        api.get.mockResolvedValue({ data: { logs: [], total: 0, page: 1 } })
    })

    afterEach(() => {
        document.body.innerHTML = ''
        delete window.statuteSeoConfig
        vi.clearAllMocks()
    })

    it('posts the 404 Monitor group inside the settings wrapper', async () => {
        api.post.mockResolvedValue({ data: { success: true, settings: { values: { '404_monitor': STORED } } } })
        const el = await mountSettingsTab()

        await save(el)

        expect(api.post).toHaveBeenCalledWith('settings', { settings: { '404_monitor': STORED } })
        expect(message.success).toHaveBeenCalled()
        expect(message.error).not.toHaveBeenCalled()
    })

    it('shows the stored values and loads them back when the tab mounts again', async () => {
        const stored = { ...STORED, mode: 'advanced', log_limit: 2000 }
        api.post.mockResolvedValue({ data: { success: true, settings: { values: { '404_monitor': stored } } } })
        const el = await mountSettingsTab()
        const select = el.querySelector('select')
        select.value = 'advanced'
        select.dispatchEvent(new Event('change'))
        const limit = el.querySelector('input[type="number"]')
        limit.value = '2000'
        limit.dispatchEvent(new Event('input'))
        await nextTick()

        await save(el)
        expect(api.post.mock.calls[0][1].settings['404_monitor']).toEqual(stored)
        expect(el.querySelector('select').value).toBe('advanced')
        expect(el.querySelector('input[type="number"]').value).toBe('2000')

        document.body.innerHTML = ''
        const again = await mountSettingsTab()
        expect(again.querySelector('select').value).toBe('advanced')
        expect(again.querySelector('input[type="number"]').value).toBe('2000')
    })

    it('shows the error the endpoint returns when the save fails', async () => {
        api.post.mockRejectedValue({ response: { data: { message: 'Sorry, you are not allowed to do that.' } } })
        const el = await mountSettingsTab()

        await save(el)

        expect(message.error).toHaveBeenCalledWith('Sorry, you are not allowed to do that.')
        expect(message.success).not.toHaveBeenCalled()
    })

    it('shows an error when the response does not carry the saved values', async () => {
        api.post.mockResolvedValue({ data: { success: true, settings: { values: { '404_monitor': { ...STORED, mode: 'simple' } } } } })
        const el = await mountSettingsTab()
        const select = el.querySelector('select')
        select.value = 'advanced'
        select.dispatchEvent(new Event('change'))
        await nextTick()

        await save(el)

        expect(api.post.mock.calls[0][1].settings['404_monitor'].mode).toBe('advanced')
        expect(message.error).toHaveBeenCalledWith('Failed to save settings.')
        expect(message.success).not.toHaveBeenCalled()
    })

    it('shows a cleared exclude list as stored, not as the default', async () => {
        const stored = { ...STORED, exclude_patterns: '' }
        api.post.mockResolvedValue({ data: { success: true, settings: { values: { '404_monitor': stored } } } })
        const el = await mountSettingsTab()
        const patterns = el.querySelector('textarea')
        patterns.value = ''
        patterns.dispatchEvent(new Event('input'))
        await nextTick()

        await save(el)

        expect(message.success).toHaveBeenCalled()
        expect(el.querySelector('textarea').value).toBe('')

        document.body.innerHTML = ''
        const again = await mountSettingsTab()
        expect(again.querySelector('textarea').value).toBe('')
    })

    it.each([
        ['5', 10],
        ['', 10],
        ['999999', 100000],
    ])('accepts the log limit %j clamped by the server to %i', async (typed, clamped) => {
        api.post.mockResolvedValue({ data: { success: true, settings: { schema: SCHEMA, values: { '404_monitor': { ...STORED, log_limit: clamped } } } } })
        const el = await mountSettingsTab()
        const limit = el.querySelector('input[type="number"]')
        limit.value = typed
        limit.dispatchEvent(new Event('input'))
        await nextTick()

        await save(el)

        expect(message.success).toHaveBeenCalled()
        expect(message.error).not.toHaveBeenCalled()
        expect(el.querySelector('input[type="number"]').value).toBe(String(clamped))
    })

    it('shows an error when the stored log limit is not the clamped value sent', async () => {
        api.post.mockResolvedValue({ data: { success: true, settings: { schema: SCHEMA, values: { '404_monitor': { ...STORED, log_limit: 500 } } } } })
        const el = await mountSettingsTab()
        const limit = el.querySelector('input[type="number"]')
        limit.value = '2000'
        limit.dispatchEvent(new Event('input'))
        await nextTick()

        await save(el)

        expect(message.error).toHaveBeenCalledWith('Failed to save settings.')
        expect(message.success).not.toHaveBeenCalled()
    })
})
