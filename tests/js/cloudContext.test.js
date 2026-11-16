/**
 * Tests for the cost, affordability and balance re-check helpers of the cloud context.
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { actionCost, canAfford, FREE_CREDITS, freeCreditOffer, cloudRequest, confirmCredits, confirmPlan, planIncludes, pricingPageUrl, requiredPlan, startCloudConnect, useCloudContext } from '@/js/cloud/cloudContext'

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

describe('freeCreditOffer', () => {
    it('names the fixed free credits of a new account', () => {
        expect(FREE_CREDITS).toBe(100)
        expect(freeCreditOffer()).toBe('New Statute Cloud accounts get 100 free credits.')
    })
})

describe('pricingPageUrl', () => {
    it('returns the public pricing page the context links', () => {
        expect(pricingPageUrl({ urls: { pricing: 'https://statuteseo.com/pricing/' } })).toBe('https://statuteseo.com/pricing/')
    })

    it('is empty when the link is missing or not http(s)', () => {
        expect(pricingPageUrl({ urls: { pricing: 'javascript:alert(1)' } })).toBe('')
        expect(pricingPageUrl({ urls: {} })).toBe('')
        expect(pricingPageUrl(null)).toBe('')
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

describe('confirmCredits', () => {
    /**
     * Stub fetch so the context route answers with the given balance.
     *
     * @param {number} balance Balance the server reports.
     * @returns {Function} The fetch mock.
     */
    function serverBalance(balance) {
        const fetchMock = vi.fn().mockResolvedValue({ ok: true, json: () => Promise.resolve({ connected: true, credit_balance: balance }) })
        vi.stubGlobal('fetch', fetchMock)
        return fetchMock
    }

    afterEach(() => {
        vi.unstubAllGlobals()
    })

    it('does not ask the server when the cached balance covers the cost', async () => {
        Object.assign(useCloudContext(), { credit_balance: 10 })
        const fetchMock = serverBalance(10)

        expect(await confirmCredits(() => 5)).toBe(true)
        expect(fetchMock).not.toHaveBeenCalled()
    })

    it('does not ask the server when the cost is unknown', async () => {
        Object.assign(useCloudContext(), { credit_balance: 0 })
        const fetchMock = serverBalance(0)

        expect(await confirmCredits(() => null)).toBe(true)
        expect(fetchMock).not.toHaveBeenCalled()
    })

    it('checks with the server once when the cached balance is too low', async () => {
        Object.assign(useCloudContext(), { credit_balance: 0 })
        const fetchMock = serverBalance(500)

        expect(await confirmCredits(() => 5)).toBe(true)
        expect(fetchMock).toHaveBeenCalledTimes(1)
        expect(fetchMock.mock.calls[0][0]).toBe('/wp-json/statute-seo/v1/cloud/context?refresh=1')
        expect(useCloudContext().credit_balance).toBe(500)
    })

    it('reports false when the server confirms the balance is too low', async () => {
        Object.assign(useCloudContext(), { credit_balance: 0 })
        const fetchMock = serverBalance(2)

        expect(await confirmCredits(() => 5)).toBe(false)
        expect(fetchMock).toHaveBeenCalledTimes(1)
    })
})

describe('planIncludes', () => {
    const pricing = { plan_order: ['free', 'payg', 'starter', 'business', 'agency'] }

    it('compares the current plan with a plan by rank', () => {
        expect(planIncludes({ plan: 'starter', pricing }, 'starter')).toBe(true)
        expect(planIncludes({ plan: 'agency', pricing }, 'starter')).toBe(true)
        expect(planIncludes({ plan: 'payg', pricing }, 'starter')).toBe(false)
    })

    it('returns null when the order is missing or a plan is not in it', () => {
        expect(planIncludes({ plan: 'free', pricing: { plan_order: null } }, 'starter')).toBeNull()
        expect(planIncludes({ plan: 'free' }, 'starter')).toBeNull()
        expect(planIncludes({ plan: 'free', pricing }, null)).toBeNull()
        expect(planIncludes({ plan: 'legacy', pricing }, 'starter')).toBeNull()
        expect(planIncludes({ plan: 'free', pricing }, 'enterprise')).toBeNull()
    })
})

describe('requiredPlan', () => {
    const pricing = {
        required_plans: { internal_links: 'starter', hub: 'business' },
        plan_order: ['free', 'payg', 'starter', 'business', 'agency'],
    }

    it('returns the plan an action needs when the current plan ranks below it', () => {
        expect(requiredPlan({ plan: 'free', pricing }, 'internal_links')).toBe('starter')
        expect(requiredPlan({ plan: 'payg', pricing }, 'internal_links')).toBe('starter')
        expect(requiredPlan({ plan: 'starter', pricing }, 'hub')).toBe('business')
    })

    it('returns null when the current plan includes the action', () => {
        expect(requiredPlan({ plan: 'starter', pricing }, 'internal_links')).toBeNull()
        expect(requiredPlan({ plan: 'agency', pricing }, 'hub')).toBeNull()
    })

    it('returns null for an action that is not plan-gated', () => {
        expect(requiredPlan({ plan: 'free', pricing }, 'generate_meta')).toBeNull()
        expect(requiredPlan({ plan: 'free', pricing }, '')).toBeNull()
    })

    it('returns null when the cloud does not send the plan keys', () => {
        expect(requiredPlan({ plan: 'free', pricing: { actions: {} } }, 'internal_links')).toBeNull()
        expect(requiredPlan({ plan: 'free', pricing: { required_plans: pricing.required_plans, plan_order: null } }, 'internal_links')).toBeNull()
        expect(requiredPlan({ plan: 'free', pricing: { required_plans: null, plan_order: pricing.plan_order } }, 'internal_links')).toBeNull()
        expect(requiredPlan({ plan: 'free' }, 'internal_links')).toBeNull()
        expect(requiredPlan(null, 'internal_links')).toBeNull()
    })

    it('returns null when the current or required plan is not in the order', () => {
        expect(requiredPlan({ plan: null, pricing }, 'internal_links')).toBeNull()
        expect(requiredPlan({ plan: 'legacy', pricing }, 'internal_links')).toBeNull()
        expect(requiredPlan({ plan: 'free', pricing: { ...pricing, required_plans: { internal_links: 'enterprise' } } }, 'internal_links')).toBeNull()
    })
})

describe('confirmPlan', () => {
    const pricing = { required_plans: { internal_links: 'starter' }, plan_order: ['free', 'payg', 'starter'] }

    /**
     * Stub fetch so the context route answers with the given plan.
     *
     * @param {string} plan Plan the server reports.
     * @returns {Function} The fetch mock.
     */
    function serverPlan(plan) {
        const fetchMock = vi.fn().mockResolvedValue({ ok: true, json: () => Promise.resolve({ connected: true, plan, pricing }) })
        vi.stubGlobal('fetch', fetchMock)
        return fetchMock
    }

    afterEach(() => {
        vi.unstubAllGlobals()
    })

    it('does not ask the server when the cached plan includes the action', async () => {
        Object.assign(useCloudContext(), { plan: 'starter', pricing })
        const fetchMock = serverPlan('starter')

        expect(await confirmPlan('internal_links')).toBeNull()
        expect(fetchMock).not.toHaveBeenCalled()
    })

    it('checks with the server once when the cached plan is too low', async () => {
        Object.assign(useCloudContext(), { plan: 'free', pricing })
        const fetchMock = serverPlan('starter')

        expect(await confirmPlan('internal_links')).toBeNull()
        expect(fetchMock).toHaveBeenCalledTimes(1)
        expect(useCloudContext().plan).toBe('starter')
    })

    it('reports the required plan when the server confirms the plan is too low', async () => {
        Object.assign(useCloudContext(), { plan: 'free', pricing })
        const fetchMock = serverPlan('free')

        expect(await confirmPlan('internal_links')).toBe('starter')
        expect(fetchMock).toHaveBeenCalledTimes(1)
    })
})

describe('startCloudConnect', () => {
    afterEach(() => {
        vi.unstubAllGlobals()
    })

    /**
     * Stub the browser on the given screen and a server that returns an authorize URL.
     *
     * @param {string} href URL of the current admin screen.
     * @returns {{ fetchMock: Function, location: Object }} The fetch mock and the stubbed location.
     */
    function onScreen(href) {
        const location = { href, search: new URL(href).search }
        vi.stubGlobal('window', { location })
        const fetchMock = vi.fn().mockResolvedValue({ ok: true, json: () => Promise.resolve({ authorize_url: 'https://connect.test/oauth/authorize?state=abc' }) })
        vi.stubGlobal('fetch', fetchMock)
        return { fetchMock, location }
    }

    it('sends the post editor URL as the return URL and the AI page as the callback page', async () => {
        const href = 'https://example.test/wp-admin/post.php?post=5&action=edit'
        const { fetchMock, location } = onScreen(href)

        await startCloudConnect()

        expect(JSON.parse(fetchMock.mock.calls[0][1].body)).toEqual({ return_page: 'statute-seo-ai', return_url: href })
        expect(location.href).toBe('https://connect.test/oauth/authorize?state=abc')
    })

    it('keeps the current Statute SEO page as the callback page', async () => {
        const href = 'https://example.test/wp-admin/admin.php?page=statute-seo-search-console'
        const { fetchMock } = onScreen(href)

        await startCloudConnect()

        expect(JSON.parse(fetchMock.mock.calls[0][1].body)).toEqual({ return_page: 'statute-seo-search-console', return_url: href })
    })
})

describe('cloudRequest', () => {
    afterEach(() => {
        vi.unstubAllGlobals()
    })

    it('joins the query with an ampersand on a plain permalinks REST URL', async () => {
        vi.stubGlobal('window', { statuteSeoDrawer: { restUrl: 'https://example.test/?rest_route=/statute-seo/v1/', nonce: 'n' } })
        const fetchMock = vi.fn().mockResolvedValue({ ok: true, json: () => Promise.resolve({}) })
        vi.stubGlobal('fetch', fetchMock)

        await cloudRequest('rank-tracking', { query: { days: 30 } })

        expect(fetchMock.mock.calls[0][0]).toBe('https://example.test/?rest_route=/statute-seo/v1/rank-tracking&days=30')
        expect(fetchMock.mock.calls[0][1]).not.toHaveProperty('query')
    })

    it('turns a body that is not JSON into a plain message', async () => {
        vi.stubGlobal('window', { statuteSeoDrawer: { restUrl: '/wp-json/statute-seo/v1/', nonce: 'n' } })
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: false, status: 500, json: () => Promise.reject(new SyntaxError('Unexpected token <')) }))

        const error = await cloudRequest('images/generate', { method: 'POST' }).catch((e) => e)

        expect(error.message).toBe('The site stopped the request before it finished. Try again.')
        expect(error.siteStopped).toBe(true)
        expect(error.status).toBe(500)
        expect(error.payload).toEqual({})
    })

    it('does not show the HTML message of the WordPress critical error answer', async () => {
        vi.stubGlobal('window', { statuteSeoDrawer: { restUrl: '/wp-json/statute-seo/v1/', nonce: 'n' } })
        const body = { code: 'internal_server_error', message: '<p>There has been a critical error on this website.</p>', data: { status: 500 } }
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: false, status: 500, json: () => Promise.resolve(body) }))

        const error = await cloudRequest('images/generate', { method: 'POST' }).catch((e) => e)

        expect(error.message).not.toContain('<p>')
        expect(error.siteStopped).toBe(true)
    })

    it('keeps the message of a coded error', async () => {
        vi.stubGlobal('window', { statuteSeoDrawer: { restUrl: '/wp-json/statute-seo/v1/', nonce: 'n' } })
        const body = { code: 'cloud_timeout', message: 'Statute Cloud took too long to answer. Try again in a moment.' }
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: false, status: 504, json: () => Promise.resolve(body) }))

        const error = await cloudRequest('images/generate', { method: 'POST' }).catch((e) => e)

        expect(error.message).toBe(body.message)
        expect(error.siteStopped).toBe(false)
        expect(error.payload).toEqual(body)
    })
})
