/**
 * Tests for which bulk batches the posts list progress banner shows.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { anyActive, batchesToShow } from '@/js/lib/bulkBatches'

const running = { batch_id: 'a', active: true }
const finished = { batch_id: 'b', active: false }

describe('batchesToShow', () => {
    it('shows every running batch, in server order', () => {
        const second = { batch_id: 'c', active: true }
        expect(batchesToShow([running, second], new Set())).toEqual([running, second])
    })

    it('does not bring back a batch that ended before its line was shown', () => {
        expect(batchesToShow([finished, running], new Set())).toEqual([running])
    })

    it('keeps the finished state of a batch already on the banner', () => {
        expect(batchesToShow([finished, running], new Set(['b', 'a']))).toEqual([finished, running])
    })

    it('drops a batch the server no longer lists', () => {
        expect(batchesToShow([running], new Set(['a', 'b']))).toEqual([running])
    })

    it('reads a missing list as no batches', () => {
        expect(batchesToShow(undefined, new Set(['a']))).toEqual([])
    })
})

describe('anyActive', () => {
    it('is true while one batch runs', () => {
        expect(anyActive([finished, running])).toBe(true)
    })

    it('is false once every batch ended', () => {
        expect(anyActive([finished])).toBe(false)
        expect(anyActive([])).toBe(false)
    })
})
