/**
 * Tests for reloading the rank tracking overview after a top-up or a plan change.
 *
 * @since 1.0.0
 */
import { describe, expect, it, vi } from 'vitest'
import { computed, nextTick, reactive, ref } from 'vue'
import { trackingNotice } from '@/js/cloud/rankTracking'
import { useRankNoticeReload } from '@/js/cloud/rankNoticeReload'

/**
 * Panel stand-in: an overview, its notice, its plan gate and a reload that returns the next overview.
 *
 * @param {Object} tracking Tracking status of the first overview.
 * @param {Object} next     Tracking status the reload returns.
 * @param {Object} [cloudError] Cloud error of the first overview; the reload clears it.
 * @returns {{cloud: Object, overview: Object, notice: Object, planGated: Object, reload: Function}}
 */
function setup(tracking, next, cloudError = null) {
    const cloud = reactive({ credit_balance: 0, plan: 'payg' })
    const overview = ref({ tracking, cloud_error: cloudError })
    const notice = computed(() => trackingNotice(overview.value.tracking))
    const planGated = computed(() => Boolean(overview.value.cloud_error) && overview.value.cloud_error.code === 'plan_required')
    const reload = vi.fn(() => {
        overview.value = { tracking: next, cloud_error: null }
    })
    useRankNoticeReload(cloud, notice, planGated, reload)
    return { cloud, overview, notice, planGated, reload }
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

    it('reloads once when the plan changes while the plan gate shows and the gate goes away', async () => {
        const { cloud, planGated, reload } = setup(null, { status: 'active' }, { code: 'plan_required' })
        expect(planGated.value).toBe(true)

        cloud.plan = 'starter'
        await nextTick()
        cloud.plan = 'pro'
        await nextTick()

        expect(reload).toHaveBeenCalledTimes(1)
        expect(planGated.value).toBe(false)
    })

    it('does not reload when the context loads its first plan', async () => {
        const { cloud, reload } = setup(null, { status: 'active' }, { code: 'plan_required' })
        cloud.plan = null
        await nextTick()

        cloud.plan = 'starter'
        await nextTick()

        expect(reload).not.toHaveBeenCalled()
    })

    it('does not reload on a plan change without a plan gate', async () => {
        const { cloud, reload } = setup(null, { status: 'active' }, { code: 'cloud_unavailable' })

        cloud.plan = 'starter'
        await nextTick()

        expect(reload).not.toHaveBeenCalled()
    })
})
