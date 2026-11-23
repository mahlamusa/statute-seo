/**
 * Tests for the Dashboard state built from its settled requests.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { dashboardState, PAGES_TABLE_QUERY } from '@/js/pages/dashboard/dashboardData'

/**
 * A request that answered with the given body.
 *
 * @param {Object} data Response body.
 * @returns {PromiseFulfilledResult} Settled result.
 */
const ok = (data) => ({ status: 'fulfilled', value: { data } })

/**
 * A request the server refused.
 *
 * @returns {PromiseRejectedResult} Settled result.
 */
const refused = () => ({ status: 'rejected', reason: new Error('Request failed with status code 403') })

describe('dashboardState', () => {
    it('fills every panel when all requests load', () => {
        const state = dashboardState([
            ok({ stats: { avgScore: 70 } }),
            ok({ total: 4, missingMeta: 1 }),
            ok({ posts: [{ id: 1 }] }),
            ok({ series: [{ avgScore: 60 }, { avgScore: 70 }] }),
        ])

        expect(state.error).toBe(false)
        expect(state.stats).toEqual({ avgScore: 70 })
        expect(state.contentHealth.total).toBe(4)
        expect(state.contentHealth.missingMeta).toBe(1)
        expect(state.posts).toEqual([{ id: 1 }])
        expect(state.history).toHaveLength(2)
    })

    it('hides only the posts when a Dashboard-only role cannot load them', () => {
        const state = dashboardState([
            ok({ stats: { avgScore: 70 } }),
            ok({ total: 4 }),
            refused(),
            ok({ series: [] }),
        ])

        expect(state.error).toBe(false)
        expect(state.posts).toBeNull()
        expect(state.stats).toEqual({ avgScore: 70 })
    })

    it('shows the error state when a Dashboard request fails', () => {
        const state = dashboardState([refused(), ok({ total: 4 }), ok({ posts: [] }), ok({ series: [] })])

        expect(state.error).toBe(true)
        expect(state.contentHealth.total).toBe(4)
    })
})

describe('PAGES_TABLE_QUERY', () => {
    it('asks for the 10 lowest scoring posts that have a score', () => {
        expect(PAGES_TABLE_QUERY).toEqual({ orderby: 'score', order: 'asc', per_page: 10, score_min: 0 })
    })
})
