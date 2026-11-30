/**
 * Statute SEO - AI agent log: REST client and display helpers.
 *
 * Reads `statute-seo/v1/ability-log` for the Status & Tools > Logs > AI agent
 * tab: one row per run of a Statute SEO ability that writes, made by an AI
 * agent through the Abilities API.
 *
 * @since 1.0.0
 */
import { __, sprintf } from '@wordpress/i18n'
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
 * The objects a run touched, in a few words.
 *
 * @since 1.0.0
 *
 * @param {string} type Object type: post, term, user, redirect, setting, job or none.
 * @param {Array<number|string>} ids Object IDs, or setting keys.
 * @returns {string} For example `post 12, 14` or `post 1, 2, 3, 4, 5 and 7 more`; an empty string when there are none.
 */
export function objectsLabel(type, ids) {
    const list = Array.isArray(ids) ? ids : []
    if (!list.length || !type || 'none' === type) return ''
    const shown = list.slice(0, SHOWN_IDS).join(', ')
    if (list.length <= SHOWN_IDS) return `${type} ${shown}`
    /* translators: 1: object type and the first IDs, 2: number of other IDs. */
    return sprintf( __( '%1$s and %2$d more', 'statute-seo' ), `${type} ${shown}`, list.length - SHOWN_IDS )
}
