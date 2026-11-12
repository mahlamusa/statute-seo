/**
 * Tests for handleCloudError and normalizeCloudError.
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it } from 'vitest'
import { handleCloudError, normalizeCloudError } from '@/js/cloud/handleCloudError'
import { closeCloudDialog, useCloudDialogs } from '@/js/cloud/cloudDialogs'
import { useCloudContext } from '@/js/cloud/cloudContext'
import { creditsDialogCopy, useCreditsDialogState } from '@/js/cloud/creditsDialogState'

const body = (code, extra = {}) => ({ code, message: 'Message', cta: 'cta', ...extra })

describe('normalizeCloudError', () => {
    it('reads a response body', () => {
        expect(normalizeCloudError(body('insufficient_credits', { credit_balance: 2 }))).toEqual({
            code: 'insufficient_credits',
            message: 'Message',
            cta: 'cta',
            credit_balance: 2,
            current_plan: null,
            required_plan: null,
            support_email: '',
        })
    })

    it('keeps the support email of a locked organization', () => {
        expect(normalizeCloudError(body('organization_locked', { support_email: 'support@statute.test' })).support_email).toBe('support@statute.test')
        expect(normalizeCloudError(body('organization_locked', { support_email: 42 })).support_email).toBe('')
    })

    it('reads an axios error', () => {
        const mapped = normalizeCloudError({ response: { data: body('plan_required', { required_plan: 'pro', current_plan: 'free' }) } })
        expect(mapped.code).toBe('plan_required')
        expect(mapped.required_plan).toBe('pro')
        expect(mapped.current_plan).toBe('free')
    })

    it('reads an Error carrying the body as payload', () => {
        const error = new Error('x')
        error.payload = body('not_connected')
        expect(normalizeCloudError(error).code).toBe('not_connected')
    })

    it('ignores errors the dialogs do not handle', () => {
        expect(normalizeCloudError(null)).toBeNull()
        expect(normalizeCloudError('boom')).toBeNull()
        expect(normalizeCloudError(body('rate_limited'))).toBeNull()
        expect(normalizeCloudError(new Error('network'))).toBeNull()
    })

    it('drops a balance that is not a number', () => {
        expect(normalizeCloudError(body('insufficient_credits', { credit_balance: '5' })).credit_balance).toBeNull()
    })
})

describe('handleCloudError', () => {
    afterEach(() => closeCloudDialog())

    it('opens the Connect dialog when not connected', () => {
        expect(handleCloudError(body('not_connected'))).toBe(true)
        expect(useCloudDialogs().dialog).toBe('connect')
        expect(useCloudDialogs().error.code).toBe('not_connected')
    })

    it('opens the Connect dialog when the site was removed from or paused in Statute Cloud', () => {
        expect(handleCloudError(body('site_locked'))).toBe(true)
        expect(useCloudDialogs().dialog).toBe('connect')
        expect(useCloudDialogs().error.code).toBe('site_locked')
        expect(useCloudDialogs().error.message).toBe('Message')
    })

    it('opens the Connect dialog with the explanation when the site address changed', () => {
        expect(handleCloudError(body('site_moved'))).toBe(true)
        expect(useCloudDialogs().dialog).toBe('connect')
        expect(useCloudDialogs().error.code).toBe('site_moved')
        expect(useCloudDialogs().error.message).toBe('Message')
    })

    it('opens the credits dialog for missing credits and plan gates', () => {
        expect(handleCloudError(body('insufficient_credits'))).toBe(true)
        expect(useCloudDialogs().dialog).toBe('credits')

        closeCloudDialog()
        expect(handleCloudError({ response: { data: body('plan_required') } })).toBe(true)
        expect(useCloudDialogs().dialog).toBe('credits')
        expect(useCloudDialogs().error.code).toBe('plan_required')
    })

    it('opens the credits dialog with the explanation when the organization is locked', () => {
        expect(handleCloudError(body('organization_locked'))).toBe(true)
        expect(useCloudDialogs().dialog).toBe('credits')
        expect(useCloudDialogs().error.code).toBe('organization_locked')
        expect(useCloudDialogs().error.message).toBe('Message')
    })

    it('leaves other errors to the caller', () => {
        expect(handleCloudError(new Error('network'))).toBe(false)
        expect(useCloudDialogs().dialog).toBe('')
    })
})

describe('handleCloudError and the cached cloud context', () => {
    const cloud = useCloudContext()
    const cached = { plan: cloud.plan, credit_balance: cloud.credit_balance, pricing: cloud.pricing }

    afterEach(() => {
        closeCloudDialog()
        Object.assign(cloud, cached)
    })

    it('opens a plan gate with Subscribe when the cached plan is out of date', () => {
        Object.assign(cloud, { plan: 'starter', credit_balance: 5, pricing: { plan_order: ['free', 'payg', 'starter', 'business'] } })
        const state = useCreditsDialogState(cloud, useCloudDialogs())

        handleCloudError(body('plan_required', { current_plan: 'free', required_plan: 'starter' }))

        expect(cloud.plan).toBe('free')
        expect(cloud.credit_balance).toBe(5)
        expect(state.resolved.value).toBe(false)
        expect(creditsDialogCopy({ planRequired: state.planRequired.value, resolved: false, subscribed: false, canManage: true })).toMatchObject({
            title: 'Subscribe to use this',
            planLink: 'subscribe',
        })

        cloud.plan = 'starter'
        expect(state.resolved.value).toBe(true)
    })

    it('opens Not enough credits with the server balance when the cached balance is out of date', () => {
        Object.assign(cloud, { plan: 'free', credit_balance: 5 })
        const state = useCreditsDialogState(cloud, useCloudDialogs())

        handleCloudError(body('insufficient_credits', { credit_balance: 1 }))

        expect(cloud.credit_balance).toBe(1)
        expect(state.resolved.value).toBe(false)
        expect(state.balance.value).toBe(1)
        expect(creditsDialogCopy({ planRequired: false, resolved: false, subscribed: false, canManage: true }).title).toBe('Not enough credits')

        cloud.credit_balance = 51
        expect(state.resolved.value).toBe(true)
        expect(state.balance.value).toBe(51)
    })

    it('keeps the cached plan and balance when the error does not report them', () => {
        Object.assign(cloud, { plan: 'starter', credit_balance: 5 })

        handleCloudError(body('insufficient_credits'))

        expect(cloud.plan).toBe('starter')
        expect(cloud.credit_balance).toBe(5)
    })
})
