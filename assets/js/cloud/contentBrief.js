/**
 * Statute SEO - Content brief requests and helpers.
 *
 * Talks to `statute-seo/v1/content-brief` (start a brief, read the user's
 * latest brief, turn it into a draft post) and holds the small rules the
 * content brief panel shows: which countries Statute Cloud reads search
 * results for, and whether live search data is not configured yet.
 *
 * @since 1.0.0
 */
import { cloudConfig, cloudRequest } from './cloudContext'

/**
 * ID of the content brief tool in the AI tools registry.
 *
 * @since 1.0.0
 */
export const CONTENT_BRIEF_TOOL = 'content-brief'

/**
 * Cost key of a content brief in the cloud price list.
 *
 * @since 1.0.0
 */
export const CONTENT_BRIEF_ACTION = 'content_brief'

/**
 * Error code Statute Cloud answers with when live search data is not set up.
 *
 * @since 1.0.0
 */
export const SERP_NOT_CONFIGURED = 'serp_not_configured'

/**
 * Countries Statute Cloud reads search results for (ISO 3166-1 alpha-2).
 *
 * @since 1.0.0
 */
export const COUNTRIES = [
    'AE', 'AR', 'AT', 'AU', 'BD', 'BE', 'BR', 'CA', 'CH', 'CL', 'CO', 'CZ', 'DE', 'DK', 'EG', 'ES',
    'FI', 'FR', 'GB', 'GH', 'GR', 'HK', 'HU', 'ID', 'IE', 'IL', 'IN', 'IT', 'JP', 'KE', 'KR', 'MX',
    'MY', 'NG', 'NL', 'NO', 'NZ', 'PH', 'PK', 'PL', 'PT', 'RO', 'SA', 'SE', 'SG', 'TH', 'TR', 'TW',
    'UA', 'US', 'VN', 'ZA',
]

/**
 * The current user's latest brief.
 *
 * @since 1.0.0
 *
 * @returns {Promise<Object>} `{ status, keyword, country, job_id, brief, message, draft_post_id, updated_at }`.
 */
export function fetchContentBrief() {
    return cloudRequest('content-brief')
}

/**
 * Start a brief.
 *
 * @since 1.0.0
 *
 * @param {string} keyword Target keyword.
 * @param {string} country Country code of the search results.
 * @returns {Promise<Object>} The brief record, usually with status `pending`.
 * @throws {Error} The mapped cloud error, with the body as `payload` and the HTTP status as `status`.
 */
export function startContentBrief(keyword, country) {
    return cloudRequest('content-brief', {
        method: 'POST',
        body: JSON.stringify({ keyword, country }),
    })
}

/**
 * Create a draft post from the user's latest brief.
 *
 * @since 1.0.0
 *
 * @returns {Promise<{post_id: number, edit_url: string}>} The draft.
 * @throws {Error} With the server message when there is no brief to draft from.
 */
export function createContentBriefDraft() {
    return cloudRequest('content-brief/draft', { method: 'POST' })
}

/**
 * Whether a request error means live search data is not configured on Statute Cloud.
 *
 * @since 1.0.0
 *
 * @param {*} error Error thrown by `cloudRequest()`.
 * @returns {boolean} True for the `serp_not_configured` answer.
 */
export function isSerpNotConfigured(error) {
    return Boolean(error && error.payload && error.payload.code === SERP_NOT_CONFIGURED)
}

/**
 * Country to start from: the one in the site language tag when the cloud supports it.
 *
 * @since 1.0.0
 *
 * @param {string} languageTag Language tag, for example `en-GB`.
 * @returns {string} Country code; `US` when the tag names no supported country.
 */
export function defaultCountry(languageTag) {
    const region = String(languageTag || '').split(/[-_]/)[1] || ''
    const code = region.toUpperCase()
    return COUNTRIES.includes(code) ? code : 'US'
}

/**
 * Country choices with names in the given language, sorted by name.
 *
 * @since 1.0.0
 *
 * @param {string} languageTag Language tag for the names, for example `en-GB`.
 * @returns {Array<{value: string, label: string}>} Choices; the code is the label where names are unavailable.
 */
export function countryOptions(languageTag) {
    let names = null
    try {
        names = new Intl.DisplayNames([languageTag || 'en'], { type: 'region' })
    } catch (err) {
        names = null
    }
    return COUNTRIES
        .map((code) => ({ value: code, label: (names && names.of(code)) || code }))
        .sort((a, b) => a.label.localeCompare(b.label))
}

/**
 * Whether the current user may use the content brief.
 *
 * Reads the tools PHP localized, which leave out the tool for users without
 * the capability to run it, so the panel never shows a button that the
 * server would refuse.
 *
 * @since 1.0.0
 *
 * @returns {boolean} True when PHP registered the tool for this user.
 */
export function contentBriefAvailable() {
    const cloud = cloudConfig().cloud
    const tools = cloud && Array.isArray(cloud.tools) ? cloud.tools : []
    return tools.some((tool) => tool && tool.id === CONTENT_BRIEF_TOOL)
}
