/**
 * Tests for the credits dialog state after a billing return.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { reactive } from 'vue'
import { useCreditsDialogState } from '@/js/cloud/creditsDialogState'

/**
 * Reactive cloud context and dialog state stand-ins.
 *
 * @param {Object} context Cloud context fields.
 * @returns {{cloud: Object, dialogs: Object}}
 */
function setup(context = {}) {
    const cloud = reactive({ plan: 'free', credit_balance: 0, ...context })
    const dialogs = reactive({ dialog: '', error: null })
    return { cloud, dialogs }
}

/**
 * Open the credits dialog the way `openCreditsDialog()` does.
 *
 * @param {Object}      dialogs Dialog state.
 * @param {Object|null} error   Error that opened it.
 * @returns {void}
 */
function open(dialogs, error) {
    dialogs.error = error
    dialogs.dialog = 'credits'
}

describe('useCreditsDialogState', () => {
    it('resolves with the live balance once credits are added', () => {
        const { cloud, dialogs } = setup()
        const state = useCreditsDialogState(cloud, dialogs)
        open(dialogs, { code: 'insufficient_credits', credit_balance: 0 })

        expect(state.resolved.value).toBe(false)
        expect(state.balance.value).toBe(0)

        cloud.credit_balance = 500
        expect(state.resolved.value).toBe(true)
        expect(state.balance.value).toBe(500)
    })

    it('stays as it is when the balance does not change', () => {
        const { cloud, dialogs } = setup()
        const state = useCreditsDialogState(cloud, dialogs)
        open(dialogs, { code: 'insufficient_credits', credit_balance: 0 })

        cloud.credit_balance = 0
        expect(state.resolved.value).toBe(false)
        expect(state.balance.value).toBe(0)
    })

    it('snapshots the live balance when the error has none', () => {
        const { cloud, dialogs } = setup({ credit_balance: 3 })
        const state = useCreditsDialogState(cloud, dialogs)
        open(dialogs, { code: 'insufficient_credits', credit_balance: null })

        expect(state.balance.value).toBe(3)
        cloud.credit_balance = 100
        expect(state.resolved.value).toBe(true)
    })

    it('resolves a plan gate when the plan changes', () => {
        const { cloud, dialogs } = setup()
        const state = useCreditsDialogState(cloud, dialogs)
        open(dialogs, { code: 'plan_required', current_plan: 'free' })

        expect(state.planRequired.value).toBe(true)
        cloud.credit_balance = 500
        expect(state.resolved.value).toBe(false)

        cloud.plan = 'pro'
        expect(state.resolved.value).toBe(true)
    })

    it('takes a fresh snapshot each time the dialog opens', () => {
        const { cloud, dialogs } = setup()
        const state = useCreditsDialogState(cloud, dialogs)
        open(dialogs, { code: 'insufficient_credits', credit_balance: 0 })
        dialogs.dialog = ''
        dialogs.error = null

        cloud.credit_balance = 500
        open(dialogs, { code: 'insufficient_credits', credit_balance: 500 })
        expect(state.resolved.value).toBe(false)
        expect(state.balance.value).toBe(500)
    })
})
