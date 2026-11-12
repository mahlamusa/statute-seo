/**
 * Statute SEO - Keyword research requests and helpers.
 *
 * Talks to `statute-seo/v1/keyword-research` (start a run, read the user's
 * latest run) and holds the small rules the keyword research panel shows:
 * whether live DataForSEO data is offered and whether a keyword is already
 * one of a post's focus keywords.
 *
 * @since 1.0.0
 */
import { actionCost, cloudConfig, cloudRequest } from './cloudContext'

/**
 * Most focus keywords a post holds, as the General tab allows.
 *
 * @since 1.0.0
 */
export const MAX_FOCUS_KEYWORDS = 5

/**
 * ID of the keyword research tool in the AI tools registry.
 *
 * @since 1.0.0
 */
export const KEYWORD_RESEARCH_TOOL = 'keyword-research'

/**
 * Cost key of the live DataForSEO keyword ideas lookup.
 *
 * @since 1.0.0
 */
export const DATAFORSEO_ACTION = 'dataforseo_keyword_ideas'

/**
 * The current user's latest run.
 *
 * @since 1.0.0
 *
 * @returns {Promise<Object>} `{ status, source, seed, job_id, keywords, message, updated_at }`.
 */
export function fetchKeywordResearch() {
    return cloudRequest('keyword-research')
}

/**
 * Start a run.
 *
 * @since 1.0.0
 *
 * @param {string} seed   Seed keyword.
 * @param {string} source `ai` or `dataforseo`.
 * @returns {Promise<Object>} The run, usually with status `pending`.
 * @throws {Error} The mapped cloud error, with the body as `payload` and the HTTP status as `status`.
 */
export function startKeywordResearch(seed, source) {
    return cloudRequest('keyword-research', {
        method: 'POST',
        body: JSON.stringify({ seed, source }),
    })
}

/**
 * Whether the cloud offers live DataForSEO keyword ideas.
 *
 * Feature-detected from the price list: no price means the cloud does not
 * offer it yet.
 *
 * @since 1.0.0
 *
 * @param {Object} context Cloud context.
 * @returns {boolean} True when the lookup has a price.
 */
export function liveDataOffered(context) {
    return actionCost(context, DATAFORSEO_ACTION) !== null
}

/**
 * Whether a term is one of the focus keywords, ignoring case.
 *
 * @since 1.0.0
 *
 * @param {string[]|*} current Focus keywords.
 * @param {string}     term    Keyword.
 * @returns {boolean} True when the term is already a focus keyword.
 */
export function hasFocusKeyword(current, term) {
    const value = String(term || '').toLowerCase()
    return Array.isArray(current) && current.some((keyword) => String(keyword).toLowerCase() === value)
}

/**
 * Whether the current user may use keyword research.
 *
 * Reads the tools PHP localized, which leave out the tool for users without
 * the capability to run it, so the panel never shows a button that the
 * server would refuse.
 *
 * @since 1.0.0
 *
 * @returns {boolean} True when PHP registered the tool for this user.
 */
export function keywordResearchAvailable() {
    const cloud = cloudConfig().cloud
    const tools = cloud && Array.isArray(cloud.tools) ? cloud.tools : []
    return tools.some((tool) => tool && tool.id === KEYWORD_RESEARCH_TOOL)
}
