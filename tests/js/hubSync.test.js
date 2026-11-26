/**
 * Tests the Hub sync notice shown before connecting and the Send daily site stats to the Hub switch.
 *
 * @vitest-environment jsdom
 *
 * @since 1.0.0
 */
import { createApp, h, nextTick } from 'vue'
import { afterEach, describe, expect, it, vi } from 'vitest'

const api = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn() }))
vi.mock('@/js/api', () => ({ default: api }))
vi.mock('ant-design-vue', () => ({ message: { success: vi.fn() } }))

const { default: HubSyncNote } = await import('@/js/components/ai/HubSyncNote.vue')
const { default: AiSettings } = await import('@/js/pages/ai/AiSettings.vue')

const HUB_SCHEMA = {
    fields: {
        send_daily_stats: { label: 'Send daily site stats to the Hub', help: '', type: 'boolean', default: false },
    },
}

/**
 * Mount a component and let its first requests settle.
 *
 * @param {Object} component The component.
 * @param {Object} props     Its props.
 * @returns {Promise<HTMLElement>} Element the component is mounted in.
 */
async function mount(component, props = {}) {
    const el = document.createElement('div')
    document.body.appendChild(el)
    createApp({ render: () => h(component, props) }).mount(el)
    await new Promise((resolve) => setTimeout(resolve, 0))
    await nextTick()
    return el
}

describe('Hub sync consent', () => {
    afterEach(() => {
        document.body.innerHTML = ''
        vi.clearAllMocks()
    })

    it('says connecting sends nothing, what the daily summary holds and where to turn it on', async () => {
        const text = (await mount(HubSyncNote)).textContent

        expect(text).toContain('Connecting sends nothing to the Statute SEO Hub')
        expect(text).toContain('daily summary')
        expect(text).toContain('average SEO score')
        expect(text).toContain('no content')
        expect(text).toContain('Send daily site stats to the Hub')
    })

    it('shows the switch off by default and saves it on', async () => {
        api.get.mockResolvedValue({ data: { schema: { hub: HUB_SCHEMA }, values: { hub: {} } } })
        api.post.mockResolvedValue({ data: { settings: { values: { hub: { send_daily_stats: true } } } } })
        const el = await mount(AiSettings, { group: 'hub', title: 'Hub sync' })

        const toggle = el.querySelector('[role="switch"]')
        expect(toggle.getAttribute('aria-label')).toBe('Send daily site stats to the Hub')
        expect(toggle.getAttribute('aria-checked')).toBe('false')

        toggle.click()
        await nextTick()
        el.querySelector('.ai-settings__head .btn--primary').click()
        await nextTick()

        expect(api.post).toHaveBeenCalledWith('/settings', { settings: { hub: { send_daily_stats: true } } })
    })
})
