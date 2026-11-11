/**
 * Tests for the AI page cost table and credit meter helpers.
 *
 * @since 1.0.0
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { builtInFeatures, costRows, creditMeter, humanizeAction, isSubscribed, planLabel, planNote } from '@/js/pages/ai/aiCatalog'

describe('costRows', () => {
    it('lists optimize, then known actions in catalog order, then new actions', () => {
        const rows = costRows({
            pricing: {
                optimize: { base: 1, per_metric: 1, max: 10 },
                actions: { bulk_alt_text: 1, suggest_keywords: 1, generate_meta: 2, dataforseo_keywords: 1 },
            },
        })

        expect(rows.map((row) => row.action)).toEqual(['optimize', 'generate_meta', 'suggest_keywords', 'dataforseo_keywords', 'bulk_alt_text'])
        expect(rows[0]).toMatchObject({ kind: 'optimize', base: 1, perMetric: 1, max: 10 })
        expect(rows[1]).toMatchObject({ kind: 'flat', cost: 2 })
        expect(rows[3]).toMatchObject({ kind: 'per_ten', cost: 1 })
        expect(rows[4]).toMatchObject({ kind: 'flat', cost: 1, label: 'Bulk alt text', description: '' })
    })

    it('uses the costs exactly as the cloud reports them', () => {
        const rows = costRows({ pricing: { actions: { generate_meta: 0, cloud_audit: 7 }, optimize: null } })

        expect(rows).toEqual([
            expect.objectContaining({ action: 'generate_meta', cost: 0 }),
            expect.objectContaining({ action: 'cloud_audit', cost: 7 }),
        ])
    })

    it('is empty when the cloud reports no prices', () => {
        expect(costRows({ pricing: { actions: null, optimize: null } })).toEqual([])
        expect(costRows({})).toEqual([])
        expect(costRows(null)).toEqual([])
    })

    it('skips an incomplete optimize price and non-numeric costs', () => {
        const rows = costRows({ pricing: { optimize: { base: 1 }, actions: { generate_meta: '1' } } })

        expect(rows).toEqual([])
    })
    it('names the content brief action', () => {
        const rows = costRows({ pricing: { actions: { content_brief: 5 } } })

        expect(rows).toEqual([expect.objectContaining({ action: 'content_brief', label: 'Content brief', kind: 'flat', cost: 5 })])
        expect(rows[0].description).not.toBe('')
    })
})

describe('creditMeter', () => {
    beforeEach(() => {
        vi.useFakeTimers()
        vi.setSystemTime(new Date('2026-11-11T12:00:00Z'))
    })

    afterEach(() => {
        vi.useRealTimers()
    })

    it('reports balance, allowance, share left and renewal date', () => {
        const meter = creditMeter({ credit_balance: 312, credits_per_period: 500, period_renews_at: '2026-12-03T00:00:00+00:00' })

        expect(meter.balance).toBe(312)
        expect(meter.allowance).toBe(500)
        expect(meter.percent).toBe(62)
        expect(meter.renewsAt.toISOString()).toBe('2026-12-03T00:00:00.000Z')
    })

    it('hides the renewal date when the plan has no monthly allowance', () => {
        expect(creditMeter({ credit_balance: 100, credits_per_period: 0, period_renews_at: '2026-12-03T00:00:00+00:00' }).renewsAt).toBeNull()
        expect(creditMeter({ credit_balance: 100, period_renews_at: '2026-12-03T00:00:00+00:00' }).renewsAt).toBeNull()
    })

    it('hides a renewal date that has passed', () => {
        expect(creditMeter({ credit_balance: 100, credits_per_period: 500, period_renews_at: '2026-10-03T00:00:00+00:00' }).renewsAt).toBeNull()
    })

    it('caps the share at 100 when top-ups exceed the allowance', () => {
        expect(creditMeter({ credit_balance: 900, credits_per_period: 500 }).percent).toBe(100)
    })

    it('leaves unknown parts null', () => {
        expect(creditMeter({ credit_balance: 100, credits_per_period: 0, period_renews_at: 'not a date' })).toEqual({
            balance: 100,
            allowance: null,
            percent: null,
            topUp: null,
            renewsAt: null,
        })
        expect(creditMeter(null)).toEqual({ balance: null, allowance: null, percent: null, topUp: null, renewsAt: null })
    })

    it('splits the monthly allowance from top-up credits when the cloud sends both', () => {
        const meter = creditMeter({ credit_balance: 2450, allowance_balance: 450, top_up_balance: 2000, credits_per_period: 500 })

        expect(meter.balance).toBe(450)
        expect(meter.allowance).toBe(500)
        expect(meter.percent).toBe(90)
        expect(meter.topUp).toBe(2000)
    })

    it('shows an empty allowance when only top-up credits are left', () => {
        const meter = creditMeter({ credit_balance: 100, allowance_balance: 0, top_up_balance: 100, credits_per_period: 500 })

        expect(meter.balance).toBe(0)
        expect(meter.percent).toBe(0)
        expect(meter.topUp).toBe(100)
    })

    it('keeps the total when the split is missing or the plan has no allowance', () => {
        expect(creditMeter({ credit_balance: 2450, credits_per_period: 500 })).toMatchObject({ balance: 2450, percent: 100, topUp: null })
        expect(creditMeter({ credit_balance: 2450, allowance_balance: null, top_up_balance: null, credits_per_period: 500 }).topUp).toBeNull()
        expect(creditMeter({ credit_balance: 120, allowance_balance: 0, top_up_balance: 120, credits_per_period: 0 })).toMatchObject({ balance: 120, allowance: null, topUp: null })
    })
})

describe('humanizeAction', () => {
    it('turns a key into a sentence-case name', () => {
        expect(humanizeAction('faq_schema')).toBe('Faq schema')
        expect(humanizeAction('content-brief')).toBe('Content brief')
        expect(humanizeAction('')).toBe('')
    })
})

describe('isSubscribed', () => {
    it('is true for any plan but free', () => {
        expect(isSubscribed({ plan: 'starter' })).toBe(true)
        expect(isSubscribed({ plan: 'free' })).toBe(false)
        expect(isSubscribed({ plan: 'payg' })).toBe(false)
        expect(isSubscribed({ plan: null })).toBe(false)
        expect(isSubscribed(null)).toBe(false)
    })
})

describe('builtInFeatures', () => {
    it('describes the AI features the plugin ships', () => {
        const features = builtInFeatures()

        expect(features.map((feature) => feature.action)).toEqual(['optimize', 'generate_meta', 'suggest_keywords', 'analyze_readability'])
        features.forEach((feature) => {
            expect(feature.label).toBeTruthy()
            expect(feature.description).toBeTruthy()
        })
    })
})

describe('planLabel', () => {
    it('names each plan, and free for anything else', () => {
        expect(planLabel('starter')).toBe('Solo')
        expect(planLabel('business')).toBe('Business')
        expect(planLabel('agency')).toBe('Agency')
        expect(planLabel('free')).toBe('Free')
        expect(planLabel(undefined)).toBe('Free')
    })
})

describe('planNote', () => {
    const pricing = {
        required_plans: { content_brief: 'starter', hub: 'business' },
        plan_order: ['free', 'payg', 'starter', 'business', 'agency'],
    }

    it('names the plan a gated action needs on a lower plan', () => {
        expect(planNote({ plan: 'free', pricing }, 'content_brief')).toBe('Needs the Solo plan')
        expect(planNote({ plan: 'payg', pricing }, 'content_brief')).toBe('Needs the Solo plan')
        expect(planNote({ plan: 'starter', pricing }, 'hub')).toBe('Needs the Business plan')
    })

    it('is empty on a plan that allows the action', () => {
        expect(planNote({ plan: 'starter', pricing }, 'content_brief')).toBe('')
        expect(planNote({ plan: 'agency', pricing }, 'hub')).toBe('')
    })

    it('is empty for an action without a plan gate', () => {
        expect(planNote({ plan: 'free', pricing }, 'generate_meta')).toBe('')
        expect(planNote({ plan: 'free', pricing }, undefined)).toBe('')
    })

    it('is empty when the cloud does not report plans', () => {
        expect(planNote({ plan: 'free', pricing: { required_plans: null, plan_order: null } }, 'content_brief')).toBe('')
        expect(planNote({ plan: 'free', pricing: { required_plans: pricing.required_plans } }, 'content_brief')).toBe('')
        expect(planNote({ plan: 'free' }, 'content_brief')).toBe('')
        expect(planNote(null, 'content_brief')).toBe('')
    })
})
