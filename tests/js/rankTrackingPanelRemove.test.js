/**
 * Tests that the rank tracking panel offers Stop tracking only on keywords the user may remove.
 *
 * @vitest-environment jsdom
 *
 * @since 1.0.0
 */
import { createApp, nextTick } from 'vue'
import { afterEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/js/cloud/rankTracking', async (importOriginal) => ({
    ...(await importOriginal()),
    fetchRankTracking: vi.fn(async () => ({
        keywords: [
            { keyword: 'own shoes', post_id: 5, post_title: 'Shoes', country: 'US', language: 'en', current_position: 3, previous_position: null, delta: null, url: '', history: [], can_remove: true },
            { keyword: 'their boots', post_id: 0, post_title: '', country: 'US', language: 'en', current_position: 7, previous_position: null, delta: null, url: '', history: [], can_remove: false },
        ],
        count: 2,
        data_available: true,
        cloud_error: null,
        tracking: null,
        locale: { country: 'US', language: 'en' },
    })),
}))
vi.mock('@/js/cloud/cloudDialogs', () => ({ openCreditsDialog: vi.fn() }))
vi.mock('@/js/cloud/handleCloudError', () => ({ handleCloudError: vi.fn(() => false) }))
vi.mock('@/js/cloud/rankNoticeReload', () => ({ useRankNoticeReload: vi.fn() }))

const { default: RankTrackingPanel } = await import('@/js/components/rank-tracking/RankTrackingPanel.vue')

/**
 * Mount the panel and wait for its keywords to load.
 *
 * @returns {Promise<HTMLElement>} Element the panel is mounted in.
 */
async function mountPanel() {
    const el = document.createElement('div')
    document.body.appendChild(el)
    createApp(RankTrackingPanel).mount(el)
    await new Promise((resolve) => setTimeout(resolve, 0))
    await nextTick()
    return el
}

describe('RankTrackingPanel Stop tracking button', () => {
    afterEach(() => {
        document.body.innerHTML = ''
    })

    it('shows the button on rows the user may remove and hides it on the others', async () => {
        const el = await mountPanel()
        const rows = [...el.querySelectorAll('.rank__table tbody tr')]

        expect(rows).toHaveLength(2)
        expect(rows[0].textContent).toContain('own shoes')
        expect(rows[0].querySelector('.rank__action button')).not.toBeNull()
        expect(rows[1].textContent).toContain('their boots')
        expect(rows[1].querySelector('.rank__action button')).toBeNull()
    })
})
