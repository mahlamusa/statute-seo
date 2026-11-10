/**
 * Tests for handleCloudError and normalizeCloudError.
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it } from 'vitest'
import { handleCloudError, normalizeCloudError } from '@/js/cloud/handleCloudError'
import { closeCloudDialog, useCloudDialogs } from '@/js/cloud/cloudDialogs'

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
        })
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

    it('opens the credits dialog for missing credits and plan gates', () => {
        expect(handleCloudError(body('insufficient_credits'))).toBe(true)
        expect(useCloudDialogs().dialog).toBe('credits')

        closeCloudDialog()
        expect(handleCloudError({ response: { data: body('plan_required') } })).toBe(true)
        expect(useCloudDialogs().dialog).toBe('credits')
        expect(useCloudDialogs().error.code).toBe('plan_required')
    })

    it('leaves other errors to the caller', () => {
        expect(handleCloudError(new Error('network'))).toBe(false)
        expect(useCloudDialogs().dialog).toBe('')
    })
})
