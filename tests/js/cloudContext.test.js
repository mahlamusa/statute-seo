/**
 * Tests for the cost and affordability helpers of the cloud context.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { actionCost, canAfford } from '@/js/cloud/cloudContext'

describe('actionCost', () => {
    const context = { pricing: { actions: { generate_meta: 1, free_thing: 0, broken: '3' } } }

    it('returns the cost of a priced action', () => {
        expect(actionCost(context, 'generate_meta')).toBe(1)
        expect(actionCost(context, 'free_thing')).toBe(0)
    })

    it('returns null when the cost is unknown', () => {
        expect(actionCost(context, 'missing')).toBeNull()
        expect(actionCost(context, 'broken')).toBeNull()
        expect(actionCost(context, '')).toBeNull()
        expect(actionCost({ pricing: { actions: null } }, 'generate_meta')).toBeNull()
        expect(actionCost({}, 'generate_meta')).toBeNull()
        expect(actionCost(null, 'generate_meta')).toBeNull()
    })
})

describe('canAfford', () => {
    it('compares the balance with the cost', () => {
        expect(canAfford({ credit_balance: 5 }, 5)).toBe(true)
        expect(canAfford({ credit_balance: 4 }, 5)).toBe(false)
        expect(canAfford({ credit_balance: 0 }, 0)).toBe(true)
    })

    it('returns null when the balance or cost is unknown', () => {
        expect(canAfford({ credit_balance: 5 }, null)).toBeNull()
        expect(canAfford({ credit_balance: null }, 1)).toBeNull()
        expect(canAfford(null, 1)).toBeNull()
    })
})
