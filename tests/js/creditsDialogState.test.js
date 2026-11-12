/**
 * Tests for the credits dialog state after a billing return.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { reactive } from 'vue'
import { creditsDialogCopy, useCreditsDialogState } from '@/js/cloud/creditsDialogState'

const PLAN_ORDER = ['free', 'payg', 'starter', 'business', 'agency']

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

    it('keeps a plan gate open when a top-up moves a free account to pay as you go', () => {
        const { cloud, dialogs } = setup({ pricing: { plan_order: PLAN_ORDER } })
        const state = useCreditsDialogState(cloud, dialogs)
        open(dialogs, { code: 'plan_required', current_plan: 'free', required_plan: 'starter' })

        expect(state.planRequired.value).toBe(true)
        cloud.credit_balance = 500
        cloud.plan = 'payg'
        expect(state.resolved.value).toBe(false)
        expect(creditsDialogCopy({ planRequired: true, resolved: state.resolved.value, subscribed: false, canManage: true })).toMatchObject({
            title: 'Subscribe to use this',
            planLabel: 'Subscribe',
        })
    })

    it('resolves a plan gate once the plan ranks at or above the required plan', () => {
        const { cloud, dialogs } = setup({ pricing: { plan_order: PLAN_ORDER } })
        const state = useCreditsDialogState(cloud, dialogs)
        open(dialogs, { code: 'plan_required', current_plan: 'free', required_plan: 'starter' })

        cloud.plan = 'starter'
        expect(state.resolved.value).toBe(true)
        cloud.plan = 'agency'
        expect(state.resolved.value).toBe(true)
    })

    it('never resolves a plan gate on a downgrade', () => {
        const { cloud, dialogs } = setup({ plan: 'starter', pricing: { plan_order: PLAN_ORDER } })
        const state = useCreditsDialogState(cloud, dialogs)
        open(dialogs, { code: 'plan_required', current_plan: 'starter', required_plan: 'business' })

        cloud.plan = 'payg'
        expect(state.resolved.value).toBe(false)
        cloud.plan = 'free'
        expect(state.resolved.value).toBe(false)
    })

    it('resolves a plan gate on any plan change when the required plan or plan order is unknown', () => {
        const withoutRequired = setup({ pricing: { plan_order: PLAN_ORDER } })
        const first = useCreditsDialogState(withoutRequired.cloud, withoutRequired.dialogs)
        open(withoutRequired.dialogs, { code: 'plan_required', current_plan: 'free' })
        withoutRequired.cloud.plan = 'payg'
        expect(first.resolved.value).toBe(true)

        const withoutOrder = setup()
        const second = useCreditsDialogState(withoutOrder.cloud, withoutOrder.dialogs)
        open(withoutOrder.dialogs, { code: 'plan_required', current_plan: 'free', required_plan: 'starter' })
        expect(second.resolved.value).toBe(false)
        withoutOrder.cloud.plan = 'payg'
        expect(second.resolved.value).toBe(true)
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

describe('creditsDialogCopy', () => {
    it('offers a free account Subscribe on a plan gate', () => {
        const copy = creditsDialogCopy({ planRequired: true, resolved: false, subscribed: false, canManage: true })

        expect(copy.title).toBe('Subscribe to use this')
        expect(copy.planLabel).toBe('Subscribe')
        expect(copy.planLink).toBe('subscribe')
    })

    it('offers a subscriber Upgrade on a plan gate', () => {
        const copy = creditsDialogCopy({ planRequired: true, resolved: false, subscribed: true, canManage: true })

        expect(copy.title).toBe('Upgrade your plan')
        expect(copy.planLabel).toBe('Upgrade plan')
        expect(copy.planLink).toBe('upgrade')
    })

    it('says Not enough credits when the balance is short', () => {
        expect(creditsDialogCopy({ planRequired: false, resolved: false, subscribed: false, canManage: true })).toMatchObject({
            title: 'Not enough credits',
            planLabel: 'Subscribe',
            planLink: 'subscribe',
        })
        expect(creditsDialogCopy({ planRequired: false, resolved: false, subscribed: true, canManage: true })).toMatchObject({
            title: 'Not enough credits',
            planLabel: 'Upgrade plan',
            planLink: 'upgrade',
        })
    })

    it('never offers Top up on a plan gate', () => {
        expect(creditsDialogCopy({ planRequired: true, resolved: false, subscribed: false, canManage: true }).topUp).toBe(false)
        expect(creditsDialogCopy({ planRequired: true, resolved: false, subscribed: true, canManage: true }).topUp).toBe(false)
    })

    it('offers Top up when the balance is short', () => {
        expect(creditsDialogCopy({ planRequired: false, resolved: false, subscribed: false, canManage: true }).topUp).toBe(true)
        expect(creditsDialogCopy({ planRequired: false, resolved: false, subscribed: true, canManage: true }).topUp).toBe(true)
    })

    it('confirms the change once billing resolved it', () => {
        expect(creditsDialogCopy({ planRequired: true, resolved: true, subscribed: true, canManage: true }).title).toBe('Plan updated')
        expect(creditsDialogCopy({ planRequired: false, resolved: true, subscribed: false, canManage: true }).title).toBe('Credits added')
    })

    it('asks an administrator instead of offering billing when the user cannot manage it', () => {
        const short = creditsDialogCopy({ planRequired: false, resolved: false, subscribed: true, canManage: false })
        const gate = creditsDialogCopy({ planRequired: true, resolved: false, subscribed: false, canManage: false })

        expect(short).toMatchObject({
            title: 'Not enough credits',
            lead: 'You do not have enough credits for this. Ask a site administrator to top up or change the Statute Cloud plan.',
            topUp: false,
            plan: false,
        })
        expect(gate).toMatchObject({
            title: 'Subscribe to use this',
            lead: 'Your Statute Cloud plan does not include this. Ask a site administrator to change the Statute Cloud plan.',
            topUp: false,
            plan: false,
        })
    })

    it('offers the plan button to users who manage billing', () => {
        expect(creditsDialogCopy({ planRequired: true, resolved: false, subscribed: true, canManage: true }).plan).toBe(true)
        expect(creditsDialogCopy({ planRequired: false, resolved: false, subscribed: false, canManage: true }).plan).toBe(true)
    })

    it('confirms a resolved change the same way for every user', () => {
        expect(creditsDialogCopy({ planRequired: false, resolved: true, subscribed: false, canManage: false }).title).toBe('Credits added')
    })
})

describe('a locked organization', () => {
    it('never reads as resolved and shows no balance, even when credits are added', () => {
        const { cloud, dialogs } = setup({ credit_balance: 10 })
        const state = useCreditsDialogState(cloud, dialogs)
        open(dialogs, { code: 'organization_locked', message: 'Suspended.' })

        expect(state.organizationLocked.value).toBe(true)
        cloud.credit_balance = 500
        expect(state.resolved.value).toBe(false)
        expect(state.balance.value).toBeNull()
    })

    it('shows the server explanation with no top-up or plan button', () => {
        expect(creditsDialogCopy({ planRequired: false, organizationLocked: true, message: 'Suspended.', resolved: false, subscribed: true, canManage: true })).toEqual({
            eyebrow: 'Statute Cloud',
            title: 'Statute Cloud organization locked',
            lead: 'Suspended.',
            planLabel: '',
            planLink: '',
            topUp: false,
            plan: false,
        })
    })

    it('asks users who cannot manage the connection to tell a site administrator', () => {
        const copy = creditsDialogCopy({ planRequired: false, organizationLocked: true, message: 'Suspended.', resolved: false, subscribed: false, canManage: false })

        expect(copy.lead).toBe('Suspended. Ask a site administrator to contact Statute Cloud support.')
        expect(copy.topUp).toBe(false)
        expect(copy.plan).toBe(false)
    })

    it('keeps the credits eyebrow for a low balance', () => {
        expect(creditsDialogCopy({ planRequired: false, resolved: false, subscribed: false, canManage: true }).eyebrow).toBe('Statute Cloud credits')
    })
})
