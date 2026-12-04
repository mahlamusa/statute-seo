/**
 * Statute SEO - AI agent log: REST client and display helpers.
 *
 * Reads `statute-seo/v1/ability-log` for the Status & Tools > Logs > AI agent
 * tab: one row per run of a Statute SEO ability that writes, made by an AI
 * agent through the Abilities API.
 *
 * @since 1.0.0
 */
import { __, _n, sprintf } from '@wordpress/i18n'
import api from '@/js/api'

/**
 * Namespace of the plugin's own abilities, left out of the labels.
 *
 * @since 1.0.0
 *
 * @type {string}
 */
const OWN_NAMESPACE = 'statute-seo/'

/**
 * Object IDs listed before the rest are counted.
 *
 * Keep it equal to `AbilityLogPresenter::SHOWN_IDS` in PHP, which gives edit
 * links for this many IDs only.
 *
 * @since 1.0.0
 *
 * @type {number}
 */
const SHOWN_IDS = 5

/**
 * The query for a page of rows: the page and every filter that is set.
 *
 * @since 1.0.0
 *
 * @param {{user_id?: number, ability?: string}} filters Filters; zero and empty strings are left out.
 * @param {number} page Page number, from 1.
 * @returns {Object} Query parameters.
 */
export function agentLogQuery(filters, page = 1) {
    const query = { page: Math.max(1, Number(page) || 1) }
    const userId = Number(filters?.user_id) || 0
    const ability = typeof filters?.ability === 'string' ? filters.ability.trim() : ''
    if (userId > 0) query.user_id = userId
    if (ability) query.ability = ability
    return query
}

/**
 * A page of rows, newest first.
 *
 * @since 1.0.0
 *
 * @param {{user_id?: number, ability?: string}} filters Filters.
 * @param {number} page Page number, from 1.
 * @returns {Promise<{items: Object[], total: number, page: number, per_page: number, pages: number}>} The page.
 */
export async function listAgentLog(filters, page = 1) {
    const { data } = await api.get('/ability-log', { params: agentLogQuery(filters, page) })
    return data
}

/**
 * The filter options.
 *
 * @since 1.0.0
 *
 * @returns {Promise<{users: Array<{id: number, name: string}>, abilities: string[]}>} Options.
 */
export async function agentLogFilters() {
    const { data } = await api.get('/ability-log/filters')
    return data
}

/**
 * The name of an ability as the tab shows it: without the plugin's own namespace.
 *
 * @since 1.0.0
 *
 * @param {string} name Full ability name, for example `statute-seo/update-post-seo`.
 * @returns {string} Label.
 */
export function abilityLabel(name) {
    const text = String(name || '')
    return text.startsWith(OWN_NAMESPACE) ? text.slice(OWN_NAMESPACE.length) : text
}

/**
 * The label of a result.
 *
 * @since 1.0.0
 *
 * @param {string} result `success`, `partial` or `error`.
 * @returns {string} Label.
 */
export function resultLabel(result) {
    if ('success' === result) return __( 'Done', 'statute-seo' )
    if ('partial' === result) return __( 'Partly done', 'statute-seo' )
    return __( 'Failed', 'statute-seo' )
}

/**
 * The pill tone of a result.
 *
 * @since 1.0.0
 *
 * @param {string} result `success`, `partial` or `error`.
 * @returns {string} `green`, `gold` or `red`.
 */
export function resultTone(result) {
    if ('success' === result) return 'green'
    if ('partial' === result) return 'gold'
    return 'red'
}

/**
 * Characters of a job ID the tab shows.
 *
 * @since 1.0.0
 *
 * @type {number}
 */
const SHORT_JOB_ID = 8

/**
 * The translated name of an object type, singular or plural.
 *
 * @since 1.0.0
 *
 * @param {string} type Object type: post, term, user, redirect, 404_entry, setting or job.
 * @param {number} count Number of objects.
 * @returns {string} Label; an unknown type is returned as it is.
 */
export function objectTypeLabel(type, count) {
    switch (type) {
        case 'post': return _n( 'Post', 'Posts', count, 'statute-seo' )
        case 'term': return _n( 'Term', 'Terms', count, 'statute-seo' )
        case 'user': return _n( 'User', 'Users', count, 'statute-seo' )
        case 'redirect': return _n( 'Redirect', 'Redirects', count, 'statute-seo' )
        case '404_entry': return _n( '404 entry', '404 entries', count, 'statute-seo' )
        case 'setting': return _n( 'Setting', 'Settings', count, 'statute-seo' )
        case 'job': return _n( 'Job', 'Jobs', count, 'statute-seo' )
        default: return String(type || '')
    }
}

/**
 * The objects a run touched, as the tab lists them.
 *
 * @since 1.0.0
 *
 * @param {string} type Object type: post, term, user, redirect, 404_entry, setting, job or none.
 * @param {Array<number|string>} ids Object IDs, or setting keys.
 * @param {Array<{id: number, url: string}>} links Edit links the server gave for the posts the viewer may edit.
 * @returns {{label: string, items: Array<{id: number|string, url: string}>, more: string}|null} The type label, the first IDs with their edit link (empty when there is none) and the count of the rest; null when there are no objects.
 */
export function objectsSummary(type, ids, links = []) {
    const list = Array.isArray(ids) ? ids : []
    if (!list.length || !type || 'none' === type) return null
    const urls = new Map((Array.isArray(links) ? links : []).map((link) => [String(link.id), link.url]))
    const rest = list.length - SHOWN_IDS
    return {
        label: objectTypeLabel(type, list.length),
        items: list.slice(0, SHOWN_IDS).map((id) => ({ id, url: urls.get(String(id)) || '' })),
        /* translators: %d: number of other objects. */
        more: rest > 0 ? sprintf( _n( 'and %d more', 'and %d more', rest, 'statute-seo' ), rest ) : '',
    }
}

/**
 * A job ID shortened for the table.
 *
 * @since 1.0.0
 *
 * @param {string} jobId Job ID (a UUID).
 * @returns {string} For example `Job 1f0c2a9b`; an empty string when there is no job.
 */
export function jobLabel(jobId) {
    const id = String(jobId || '')
    if (!id) return ''
    /* translators: %s: the first characters of a job ID. */
    return sprintf( __( 'Job %s', 'statute-seo' ), id.slice(0, SHORT_JOB_ID) )
}

/**
 * The credits of a run as the tab shows them.
 *
 * Runs billed as they finish charge nothing by the time the log row is
 * written, so for them the tab shows the most the run could charge.
 *
 * @since 1.0.0
 *
 * @param {number} credits Credits charged.
 * @param {number|null} estimate The credit guard's estimate, or null for a run that spends no credits.
 * @returns {string} The credits, or `up to N` when nothing was charged yet and the estimate is above 0.
 */
export function creditsLabel(credits, estimate) {
    const charged = Number(credits) || 0
    const most = Number(estimate) || 0
    if (charged > 0 || most <= 0) return String(charged)
    /* translators: %d: the most credits the run could charge. */
    return sprintf( __( 'up to %d', 'statute-seo' ), most )
}
