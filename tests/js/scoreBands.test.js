/**
 * Tests for the shared JS score band helper and its parity with the PHP bands.
 *
 * @since 1.0.0
 */
import { readFileSync } from 'fs'
import path from 'path'
import { fileURLToPath } from 'url'
import { describe, expect, it } from 'vitest'
import { scoreBand, scoreBandKey } from '@/js/lib/scoreBands'

const php = readFileSync(
    path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../src/PHP/Utils/ScoreBands.php'),
    'utf8',
)

/**
 * Read the `$score >= N` thresholds from `ScoreBands::band_key()`.
 *
 * @since 1.0.0
 *
 * @returns {Array<{min: number, band: string}>} Thresholds in source order.
 */
function phpThresholds() {
    return [...php.matchAll(/\$score >= (\d+) \) \{\s*return '([a-z-]+)';/g)]
        .map(([, min, band]) => ({ min: Number(min), band }))
}

/**
 * Read the label, tone and soft strings for every band in `ScoreBands::classify()`.
 *
 * @since 1.0.0
 *
 * @returns {object} Band key mapped to its `{ label, tone, soft }`.
 */
function phpBands() {
    const pattern = /case '([a-z-]+)':\s*(?:default:\s*)?return array\(\s*'band'\s*=> [^,]+,\s*'label' => __\( '([^']+)', 'statute-seo' \),\s*'tone'\s*=> '([^']+)',\s*'soft'\s*=> '([^']+)',/g
    return Object.fromEntries(
        [...php.matchAll(pattern)].map(([, band, label, tone, soft]) => [band, { label, tone, soft }]),
    )
}

describe('scoreBand', () => {
    it('labels a score of 45 Poor for the editor chip and the drawer header alike', () => {
        expect(scoreBand(45)).toMatchObject({ band: 'poor', label: 'Poor' })
    })

    it('treats null and undefined as no data and 0 as critical', () => {
        expect(scoreBand(null).label).toBe('No data')
        expect(scoreBand(undefined).label).toBe('No data')
        expect(scoreBand(0).label).toBe('Critical')
    })

    it('uses the same thresholds as the PHP ScoreBands class', () => {
        const thresholds = phpThresholds()
        expect(thresholds.map((t) => t.band)).toEqual(['excellent', 'good', 'needs-work', 'poor'])
        for (const { min, band } of thresholds) {
            expect(scoreBandKey(min)).toBe(band)
            expect(scoreBandKey(min - 1)).not.toBe(band)
        }
    })

    it('uses the same labels and colours as the PHP ScoreBands class', () => {
        const bands = phpBands()
        const samples = { 'no-data': null, excellent: 95, good: 75, 'needs-work': 55, poor: 45, critical: 10 }
        expect(Object.keys(bands).sort()).toEqual(Object.keys(samples).sort())
        for (const [band, score] of Object.entries(samples)) {
            expect(scoreBand(score)).toEqual({ band, ...bands[band] })
        }
    })
})
