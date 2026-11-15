/**
 * Tests for the article wizard's progress stages and the elapsed time format.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { initialRunState } from '@/js/writing/createWritingRun'
import { runProgress } from '@/js/writing/wizard/wizardProgress'
import { formatElapsed } from '@/js/lib/elapsed'

/**
 * A run state with some fields changed.
 *
 * @since 1.0.0
 *
 * @param {Object} changes Fields to set.
 * @returns {Object} Run state.
 */
function run(changes = {}) {
    return { ...initialRunState(), ...changes }
}

const SOURCE = { id: 1, url: 'https://a.test', title: 'A', domain: 'a.test', description: '' }

describe('runProgress', () => {
    it('says the run is starting while the ticket is requested', () => {
        expect(runProgress('research', run({ status: 'preparing' }))).toEqual({ stage: 'starting', label: 'Contacting Statute Cloud…' })
    })

    it('stays on starting until the meta event arrives', () => {
        expect(runProgress('titles', run({ status: 'streaming' })).stage).toBe('starting')
    })

    it('shows the search after the meta event and before the sources', () => {
        expect(runProgress('research', run({ status: 'streaming', tier: 'standard' }))).toEqual({
            stage: 'searching',
            label: 'Searching for your keyword and reading the top pages…',
        })
    })

    it('counts the pages once the sources event arrives', () => {
        const progress = runProgress('research', run({ status: 'streaming', tier: 'standard', sources: [SOURCE, { ...SOURCE, id: 2 }] }))
        expect(progress).toEqual({ stage: 'summarising', label: 'Found 2 pages. Summarising what they cover…' })
    })

    it('uses the singular for one page', () => {
        expect(runProgress('research', run({ status: 'streaming', tier: 'standard', sources: [SOURCE] })).label).toBe('Found 1 page. Summarising what it covers…')
    })

    it('keeps the summarising stage while the summary streams, so the live region is not repeated', () => {
        expect(runProgress('research', run({ status: 'streaming', tier: 'standard', sources: [SOURCE], text: '{"topics"' })).stage).toBe('summarising')
    })

    it('says a title or outline run is writing once it has started, with no extra stage for the first text', () => {
        expect(runProgress('titles', run({ status: 'streaming', tier: 'standard' }))).toEqual({ stage: 'writing', label: 'Writing title ideas…' })
        expect(runProgress('titles', run({ status: 'streaming', tier: 'standard', text: '[' })).stage).toBe('writing')
        expect(runProgress('outline', run({ status: 'streaming', tier: 'premium' }))).toEqual({ stage: 'writing', label: 'Writing the outline…' })
    })

    it('goes back to starting when a retry forgot the first attempt', () => {
        expect(runProgress('research', run({ status: 'streaming', tier: '', sources: [] })).stage).toBe('starting')
    })
})

describe('formatElapsed', () => {
    it('formats minutes and two-digit seconds', () => {
        expect(formatElapsed(0)).toBe('0:00')
        expect(formatElapsed(7.9)).toBe('0:07')
        expect(formatElapsed(65)).toBe('1:05')
        expect(formatElapsed(600)).toBe('10:00')
    })

    it('shows 0:00 for a negative or missing value', () => {
        expect(formatElapsed(-3)).toBe('0:00')
        expect(formatElapsed(Number.NaN)).toBe('0:00')
        expect(formatElapsed(undefined)).toBe('0:00')
    })
})
