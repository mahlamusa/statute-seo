/**
 * Statute SEO - Site Auditor cloud audit requests and display helpers.
 *
 * Reads and starts the site-level cloud audit through
 * `statute-seo/v1/site-audit/cloud`, and turns its stored result into the
 * authority, backlinks and referring domains figures the Site Auditor shows.
 * Nothing here hardcodes a price; the cost comes from the cloud context.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'
import { cloudRequest } from '@/js/cloud/cloudContext'

/**
 * Pricing key of the cloud audit.
 *
 * @since 1.0.0
 *
 * @type {string}
 */
export const CLOUD_AUDIT_ACTION = 'cloud_audit'

/**
 * State of the latest cloud audit and the stored result.
 *
 * @since 1.0.0
 *
 * @returns {Promise<{status: string, message: string, started_at: string, audit: Object|null}>} State.
 * @throws {Error} With the HTTP `status` and the body as `payload`, on a failed request.
 */
export function fetchCloudAudit() {
    return cloudRequest('site-audit/cloud')
}

/**
 * Start a site-level cloud audit.
 *
 * @since 1.0.0
 *
 * @returns {Promise<{status: string, message: string, started_at: string, audit: Object|null}>} State after starting.
 * @throws {Error} A mapped cloud error (Connect, credits, plan) or another failure, with the body as `payload`.
 */
export function startCloudAudit() {
    return cloudRequest('site-audit/cloud', { method: 'POST' })
}

/**
 * A metric for display, or a dash when the data provider did not report it.
 *
 * @since 1.0.0
 *
 * @param {*} value Metric value.
 * @returns {string} Formatted number, or an em dash.
 */
export function formatMetric(value) {
    return typeof value === 'number' && Number.isFinite(value) ? value.toLocaleString() : '—'
}

/**
 * The summary figures of a cloud audit, in display order.
 *
 * Authority, backlinks and referring domains always show, with a dash when
 * not reported. The traffic and keyword estimates show only when reported:
 * the DataForSEO backlinks data Statute Cloud uses has none.
 *
 * @since 1.0.0
 *
 * @param {Object|null} audit Cloud audit from the REST state.
 * @returns {Array<{key: string, label: string, hint: string, value: string, reported: boolean}>} Figures; empty without an audit.
 */
export function summaryMetrics(audit) {
    const summary = (audit && audit.summary) || null
    if (!summary) return []

    return [
        {
            key: 'authority',
            label: __( 'Authority', 'statute-seo' ),
            hint: __( 'Domain authority, 0 to 100', 'statute-seo' ),
        },
        {
            key: 'backlinks',
            label: __( 'Backlinks', 'statute-seo' ),
            hint: __( 'Links from other sites', 'statute-seo' ),
        },
        {
            key: 'referring_domains',
            label: __( 'Referring domains', 'statute-seo' ),
            hint: __( 'Sites that link to you', 'statute-seo' ),
        },
        {
            key: 'organic_traffic_estimate',
            label: __( 'Organic traffic', 'statute-seo' ),
            hint: __( 'Estimated monthly visits from search', 'statute-seo' ),
            optional: true,
        },
        {
            key: 'organic_keywords_estimate',
            label: __( 'Organic keywords', 'statute-seo' ),
            hint: __( 'Estimated keywords you rank for', 'statute-seo' ),
            optional: true,
        },
    ]
        .filter((metric) => !metric.optional || typeof summary[metric.key] === 'number')
        .map(({ optional, ...metric }) => ({
            ...metric,
            value: formatMetric(summary[metric.key]),
            reported: typeof summary[metric.key] === 'number',
        }))
}

/**
 * Whether a cloud audit state means the latest run is still waiting for its result.
 *
 * @since 1.0.0
 *
 * @param {Object|null} state REST state.
 * @returns {boolean} True while pending.
 */
export function isPending(state) {
    return Boolean(state) && state.status === 'pending'
}
