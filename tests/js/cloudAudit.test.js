/**
 * Tests for the Site Auditor cloud audit helpers.
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { fetchCloudAudit, formatMetric, isPending, startCloudAudit, summaryMetrics } from '@/js/pages/site-auditor/cloudAudit'

describe('formatMetric', () => {
    it('formats numbers and shows a dash for missing values', () => {
        expect(formatMetric(42)).toBe((42).toLocaleString())
        expect(formatMetric(0)).toBe('0')
        expect(formatMetric(null)).toBe('—')
        expect(formatMetric(undefined)).toBe('—')
        expect(formatMetric('12')).toBe('—')
        expect(formatMetric(Number.NaN)).toBe('—')
    })
})

describe('summaryMetrics', () => {
    it('lists authority, backlinks, referring domains and a reported estimate in order', () => {
        const metrics = summaryMetrics({
            summary: {
                authority: 42,
                backlinks: 1200,
                referring_domains: null,
                organic_traffic_estimate: 3400,
                organic_keywords_estimate: null,
            },
        })

        expect(metrics.map((metric) => metric.key)).toEqual([
            'authority',
            'backlinks',
            'referring_domains',
            'organic_traffic_estimate',
        ])
        expect(metrics[0]).toMatchObject({ value: '42', reported: true })
        expect(metrics[1]).toMatchObject({ value: (1200).toLocaleString(), reported: true })
        expect(metrics[2]).toMatchObject({ value: '—', reported: false })
        expect(metrics.every((metric) => metric.label && metric.hint)).toBe(true)
    })

    it('leaves out the traffic and keyword estimates when they are not reported', () => {
        const metrics = summaryMetrics({
            summary: { authority: 30, backlinks: 10, referring_domains: 4, organic_traffic_estimate: null },
        })

        expect(metrics.map((metric) => metric.key)).toEqual(['authority', 'backlinks', 'referring_domains'])
    })

    it('is empty without an audit or summary', () => {
        expect(summaryMetrics(null)).toEqual([])
        expect(summaryMetrics({})).toEqual([])
    })
})

describe('isPending', () => {
    it('is true only for a pending state', () => {
        expect(isPending({ status: 'pending' })).toBe(true)
        expect(isPending({ status: 'completed' })).toBe(false)
        expect(isPending(null)).toBe(false)
    })
})

describe('requests', () => {
    afterEach(() => {
        vi.unstubAllGlobals()
    })

    it('reads with GET and starts with POST on the site audit cloud route', async () => {
        const fetchMock = vi.fn(() => Promise.resolve({ ok: true, json: () => Promise.resolve({ status: 'pending' }) }))
        vi.stubGlobal('fetch', fetchMock)

        await fetchCloudAudit()
        await startCloudAudit()

        expect(fetchMock.mock.calls[0][0]).toBe('/wp-json/statute-seo/v1/site-audit/cloud')
        expect(fetchMock.mock.calls[0][1].method).toBeUndefined()
        expect(fetchMock.mock.calls[1][0]).toBe('/wp-json/statute-seo/v1/site-audit/cloud')
        expect(fetchMock.mock.calls[1][1].method).toBe('POST')
    })

    it('throws the mapped error body so the cloud dialogs can open', async () => {
        const body = { code: 'plan_required', message: 'Upgrade', cta: 'upgrade' }
        vi.stubGlobal('fetch', vi.fn(() => Promise.resolve({ ok: false, status: 426, json: () => Promise.resolve(body) })))

        await expect(startCloudAudit()).rejects.toMatchObject({ status: 426, payload: body })
    })
})
