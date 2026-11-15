/**
 * Tests for the writing credit estimate and word counting.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { aboutCreditsLabel, countWords, creditRangeLabel, estimateCredits, estimatedCostLabel, estimateFromContext } from '@/js/writing/estimate'

const writing = {
    tiers: {
        standard: { words_per_credit: 1000, input_words_per_credit: 20000, minimum_credits: 1 },
        premium: { words_per_credit: 250, input_words_per_credit: 8000, minimum_credits: 1 },
    },
}

describe('estimateCredits', () => {
    it('prices the words to generate and the input, never below the minimum', () => {
        expect(estimateCredits(writing, { tier: 'standard', maxWords: 50 })).toEqual({ min: 1, max: 1 })
        expect(estimateCredits(writing, { tier: 'premium', maxWords: 1500, inputWords: 9000 })).toEqual({ min: 1, max: 8 })
        expect(estimateCredits(writing, { tier: 'standard', maxWords: 3000, inputWords: 0 })).toEqual({ min: 1, max: 3 })
    })

    it('is null when the price is unknown', () => {
        expect(estimateCredits(null, { tier: 'standard', maxWords: 100 })).toBeNull()
        expect(estimateCredits(writing, { tier: 'ultra', maxWords: 100 })).toBeNull()
        expect(estimateCredits({ tiers: { standard: { words_per_credit: 0, input_words_per_credit: 1 } } }, { tier: 'standard', maxWords: 1 })).toBeNull()
    })

    it('reads the block from the cloud context', () => {
        expect(estimateFromContext({ pricing: { writing } }, { tier: 'standard', maxWords: 2000 })).toEqual({ min: 1, max: 2 })
        expect(estimateFromContext({ pricing: { writing: null } }, { tier: 'standard', maxWords: 2000 })).toBeNull()
        expect(estimateFromContext(null, { tier: 'standard', maxWords: 2000 })).toBeNull()
    })
})

describe('countWords', () => {
    it('counts whitespace separated words', () => {
        expect(countWords('one two  three\nfour')).toBe(4)
        expect(countWords('   ')).toBe(0)
        expect(countWords(null)).toBe(0)
    })

    it('counts Chinese, Japanese and Thai characters as half a word', () => {
        expect(countWords('日本語です')).toBe(3)
        expect(countWords('hello 日本')).toBe(2)
    })
})

describe('credit range labels', () => {
    it('names one value once, not as a range from it to itself', () => {
        expect(creditRangeLabel({ min: 2, max: 2 })).toBe('2 credits')
        expect(creditRangeLabel({ min: 1, max: 1 })).toBe('1 credit')
        expect(aboutCreditsLabel({ min: 2, max: 2 })).toBe('About 2 credits')
        expect(estimatedCostLabel({ min: 1, max: 1 })).toBe('Estimated cost: 1 credit')
    })

    it('names a range from the fewest to the most credits', () => {
        expect(aboutCreditsLabel({ min: 1, max: 3 })).toBe('About 1 to 3 credits')
        expect(estimatedCostLabel({ min: 1, max: 3 })).toBe('Estimated cost: 1 to 3 credits')
    })

    it('is empty when the cost is unknown', () => {
        expect(aboutCreditsLabel(null)).toBe('')
        expect(estimatedCostLabel(null)).toBe('')
    })
})
