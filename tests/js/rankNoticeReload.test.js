/**
 * Tests for reloading the rank tracking overview after a top-up.
 *
 * @since 1.0.0
 */
import { describe, expect, it, vi } from 'vitest'
import { computed, nextTick, reactive, ref } from 'vue'
import { trackingNotice } from '@/js/cloud/rankTracking'
import { useRankNoticeReload } from '@/js/cloud/rankNoticeReload'

/**
 * Panel stand-in: an overview, its notice and a reload that returns the next overview.
 *
 * @param {Object} tracking Tracking status of the first overview.
 * @param {Object} next     Tracking status the reload returns.
 * @returns {{cloud: Object, overview: Object, notice: Object, reload: Function}}
 */
function setup(tracking, next) {
    const cloud = reactive({ credit_balance: 0 })
    const overview = ref({ tracking })
    const notice = computed(() => trackingNotice(overview.value.tracking))
    const reload = vi.fn(() => {
        overview.value = { tracking: next }
    })
    useRankNoticeReload(cloud, notice, reload)
    return { cloud, overview, notice, reload }
}

describe('useRankNoticeReload', () => {
    it('reloads a paused overview once the balance rises and the notice goes away', async () => {
        const { cloud, notice, reload } = setup({ status: 'paused', credit_balance: 0 }, { status: 'active', credit_balance: 500 })
        expect(notice.value).not.toBeNull()

        cloud.credit_balance = 500
        await nextTick()

        expect(reload).toHaveBeenCalledTimes(1)
        expect(notice.value).toBeNull()
    })

    it('does not reload when the context loads its first balance', async () => {
        const { cloud, reload } = setup({ status: 'limited', credit_balance: 5 }, { status: 'active' })
        cloud.credit_balance = null
        await nextTick()

        cloud.credit_balance = 50
        await nextTick()

        expect(reload).not.toHaveBeenCalled()
    })

    it('does not reload when there is no notice', async () => {
        const { cloud, reload } = setup({ status: 'active', credit_balance: 500 }, { status: 'active' })

        cloud.credit_balance = 900
        await nextTick()

        expect(reload).not.toHaveBeenCalled()
    })

    it('does not reload when the balance falls', async () => {
        const { cloud, notice, reload } = setup({ status: 'paused', credit_balance: 0 }, { status: 'paused', credit_balance: 10 })
        cloud.credit_balance = 10
        await nextTick()
        reload.mockClear()

        cloud.credit_balance = 5
        await nextTick()

        expect(notice.value).not.toBeNull()
        expect(reload).not.toHaveBeenCalled()
    })
})
