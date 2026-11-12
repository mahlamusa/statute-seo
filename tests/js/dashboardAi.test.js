/**
 * Tests for the Dashboard AI card data and labels.
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/js/api', () => ({ default: { get: vi.fn() } }))

const { default: api } = await import('@/js/api')
const { LOW_SCORE_MAX, LOW_SCORE_RUN_SIZE, fetchLowScorePostIds, lowScoreLabel, optimizePriceLabel, perPostLabel } = await import('@/js/pages/dashboard/dashboardAi')

afterEach(() => vi.clearAllMocks())

describe('fetchLowScorePostIds', () => {
    it('asks the posts endpoint for scores under 40 and returns their IDs', async () => {
        api.get.mockResolvedValue({ data: { posts: [{ id: 4 }, { id: 9 }] } })

        await expect(fetchLowScorePostIds()).resolves.toEqual([4, 9])
        expect(api.get).toHaveBeenCalledWith('/posts', { params: { score_max: 39 } })
        expect(LOW_SCORE_MAX).toBe(39)
    })

    it('returns no IDs when the response has no posts', async () => {
        api.get.mockResolvedValue({ data: {} })

        await expect(fetchLowScorePostIds()).resolves.toEqual([])
    })
})

describe('perPostLabel', () => {
    it('labels a per-post price', () => {
        expect(perPostLabel(1)).toBe('1 credit a post')
        expect(perPostLabel(3)).toBe('3 credits a post')
    })

    it('is empty when the cloud does not report the price', () => {
        expect(perPostLabel(null)).toBe('')
    })
})

describe('optimizePriceLabel', () => {
    it('labels the range from one failing check to the cap', () => {
        expect(optimizePriceLabel({ base: 1, per_metric: 1, max: 6 })).toBe('2 to 6 credits a post')
    })

    it('labels a single price when one check already reaches the cap', () => {
        expect(optimizePriceLabel({ base: 5, per_metric: 2, max: 6 })).toBe('6 credits a post')
    })

    it('is empty when the cloud does not report optimize pricing', () => {
        expect(optimizePriceLabel(null)).toBe('')
        expect(optimizePriceLabel({})).toBe('')
    })
})

describe('lowScoreLabel', () => {
    it('counts the posts when one run takes them all', () => {
        expect(lowScoreLabel(1, null)).toBe('1 post scores under 40.')
        expect(lowScoreLabel(50, null)).toBe('50 posts score under 40.')
    })

    it('says only the newest posts are optimized per run when there are more than one run takes', () => {
        expect(LOW_SCORE_RUN_SIZE).toBe(50)
        expect(lowScoreLabel(51, null)).toBe('51 posts score under 40. The 50 newest are optimized per run.')
    })

    it('adds the price when the cloud reports it', () => {
        expect(lowScoreLabel(70, { base: 1, per_metric: 1, max: 6 })).toBe('70 posts score under 40. The 50 newest are optimized per run. 2 to 6 credits a post.')
        expect(lowScoreLabel(3, { base: 1, per_metric: 1, max: 6 })).toBe('3 posts score under 40. 2 to 6 credits a post.')
    })
})
