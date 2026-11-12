/**
 * Statute SEO - Rank tracking requests and helpers.
 *
 * Talks to `statute-seo/v1/rank-tracking` (tracked keywords with their
 * positions, add, remove, the country and language setting, focus keyword
 * candidates, one post's keywords) and
 * holds the small rules the rank tracking panel and the editor drawer show:
 * how typed keywords are split, the change arrow, the history chart points,
 * the plan's keyword limit and where the tracked keywords stand against it,
 * the rank check price, whether Statute Cloud
 * limited or paused the daily check for lack of credits and the wording of
 * the plan gate.
 *
 * @since 1.0.0
 */
import { __, _n, sprintf } from '@wordpress/i18n'
import { cloudConfig, cloudRequest } from './cloudContext'
import { isSubscribed } from '@/js/pages/ai/aiCatalog'

/**
 * ID of the rank tracking tool in the AI tools registry.
 *
 * @since 1.0.0
 */
export const RANK_TRACKING_TOOL = 'rank-tracking'

/**
 * History ranges offered, in days.
 *
 * @since 1.0.0
 */
export const RANK_RANGES = [30, 90]

/**
 * Deepest position Statute Cloud reports; the chart draws "not ranking" below it.
 *
 * @since 1.0.0
 */
const DEEPEST_POSITION = 100

/**
 * Every tracked keyword with its position, change and history.
 *
 * @since 1.0.0
 *
 * @param {number} days Days of history.
 * @returns {Promise<Object>} `{ keywords, count, limit, data_available, cloud_error, tracking }`.
 */
export function fetchRankTracking(days) {
    return cloudRequest('rank-tracking', { query: { days } })
}

/**
 * Start tracking keywords.
 *
 * @since 1.0.0
 *
 * @param {string[]} keywords Keywords.
 * @param {number}   postId   Post they are added for, 0 for none.
 * @param {number}   days     Days of history in the returned overview.
 * @returns {Promise<Object>} The overview.
 * @throws {Error} The mapped cloud error, with the body as `payload` and the HTTP status as `status`.
 */
export function trackKeywords(keywords, postId, days) {
    return cloudRequest('rank-tracking', {
        method: 'POST',
        body: JSON.stringify({ keywords, post_id: postId || 0, days }),
    })
}

/**
 * Stop tracking a keyword.
 *
 * @since 1.0.0
 *
 * @param {string} keyword Keyword.
 * @param {number} days    Days of history in the returned overview.
 * @returns {Promise<Object>} The overview.
 * @throws {Error} The mapped cloud error, with the body as `payload` and the HTTP status as `status`.
 */
export function untrackKeyword(keyword, days) {
    return cloudRequest('rank-tracking', {
        method: 'DELETE',
        body: JSON.stringify({ keyword, days }),
    })
}

/**
 * Languages rank tracking can check results in (ISO 639-1); the same list PHP accepts.
 *
 * @since 1.0.0
 */
export const RANK_LANGUAGES = [
    'ar', 'cs', 'da', 'de', 'el', 'en', 'es', 'fi', 'fr', 'hu', 'id', 'it',
    'ja', 'ko', 'ms', 'nl', 'pl', 'pt', 'ro', 'sv', 'th', 'tr', 'uk', 'vi',
]

/**
 * Save the country and language new keywords are checked for.
 *
 * @since 1.0.0
 *
 * @param {string} country  Country code, for example `GB`.
 * @param {string} language Language code, for example `en`.
 * @returns {Promise<{country: string, language: string}>} The saved setting.
 * @throws {Error} With the server message when the setting is refused.
 */
export function saveRankLocale(country, language) {
    return cloudRequest('rank-tracking/locale', {
        method: 'POST',
        body: JSON.stringify({ country, language }),
    })
}

/**
 * Language choices with names in the given language, sorted by name.
 *
 * @since 1.0.0
 *
 * @param {string} languageTag Language tag for the names, for example `en-GB`.
 * @returns {Array<{value: string, label: string}>} Choices; the code is the label where names are unavailable.
 */
export function languageOptions(languageTag) {
    const names = displayNames(languageTag, 'language')
    return RANK_LANGUAGES
        .map((code) => ({ value: code, label: (names && names.of(code)) || code }))
        .sort((a, b) => a.label.localeCompare(b.label))
}

/**
 * Country and language a keyword is checked for, when they differ from the setting.
 *
 * Keywords keep the country and language they were added with, so after the
 * setting changes the older ones say where they are checked.
 *
 * @since 1.0.0
 *
 * @param {{country: string, language: string}} row         Keyword row.
 * @param {{country: string, language: string}|null} locale Current setting.
 * @param {string} languageTag Language tag for the names, for example `en-GB`.
 * @returns {string} For example "Germany, German", or '' when the row matches the setting or names no country.
 */
export function rowLocaleLabel(row, locale, languageTag) {
    if (!row || !row.country || !locale) return ''
    if (row.country === locale.country && row.language === locale.language) return ''
    const regions = displayNames(languageTag, 'region')
    const languages = displayNames(languageTag, 'language')
    const country = (regions && regions.of(row.country)) || row.country
    const language = (row.language && languages && languages.of(row.language)) || row.language
    /* translators: 1: country name, 2: language name */
    return language ? sprintf( __( '%1$s, %2$s', 'statute-seo' ), country, language ) : country
}

/**
 * Localized names of codes, when the browser has them.
 *
 * @since 1.0.0
 *
 * @param {string} languageTag Language tag for the names.
 * @param {string} type        `region` or `language`.
 * @returns {Intl.DisplayNames|null} Names, or null when unavailable.
 */
function displayNames(languageTag, type) {
    try {
        return new Intl.DisplayNames([languageTag || 'en'], { type })
    } catch (err) {
        return null
    }
}

/**
 * Focus keywords of published content not tracked yet.
 *
 * @since 1.0.0
 *
 * @returns {Promise<{candidates: Array<{keyword: string, post_id: number, post_title: string}>}>}
 */
export function fetchRankCandidates() {
    return cloudRequest('rank-tracking/candidates')
}

/**
 * A post's tracked keywords with their positions.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post ID.
 * @param {number} days   Days of history.
 * @returns {Promise<Object>} The overview plus `untracked_focus_keywords`.
 */
export function fetchPostRankings(postId, days) {
    return cloudRequest(`rank-tracking/posts/${encodeURIComponent(postId)}`, { query: { days } })
}

/**
 * Split typed keywords on commas and new lines, trimmed, lower case and unique.
 *
 * Statute Cloud stores keywords in lower case, so the list shows what is tracked.
 *
 * @since 1.0.0
 *
 * @param {string} text Typed keywords.
 * @returns {string[]} Keywords.
 */
export function parseKeywords(text) {
    const keywords = String(text || '')
        .split(/[,\r\n]+/)
        .map((keyword) => keyword.trim().toLowerCase())
        .filter(Boolean)
    return [...new Set(keywords)]
}

/**
 * Direction of a change in position.
 *
 * Statute Cloud reports a positive change when the keyword moved up (a
 * smaller position number).
 *
 * @since 1.0.0
 *
 * @param {number|null} delta Change since the previous check.
 * @returns {string} `up`, `down`, `same`, or '' when unknown.
 */
export function deltaDirection(delta) {
    if (typeof delta !== 'number') return ''
    if (delta > 0) return 'up'
    if (delta < 0) return 'down'
    return 'same'
}

/**
 * Chart points for a keyword's history, higher meaning a better position.
 *
 * A day without a position (not ranking) is drawn at the bottom.
 *
 * @since 1.0.0
 *
 * @param {Array<{date: string, position: number|null}>} history History, oldest first.
 * @returns {number[]} Points from 0 (not ranking) to 100 (first place).
 */
export function historyPoints(history) {
    if (!Array.isArray(history)) return []
    return history.map((point) => {
        const position = point && typeof point.position === 'number' ? point.position : null
        return position === null ? 0 : Math.max(0, DEEPEST_POSITION + 1 - position)
    })
}

/**
 * The keyword limit of the account's plan, from the cloud context.
 *
 * Statute Cloud reports it on the account once the site is connected; 0
 * means the plan cannot track keywords.
 *
 * @since 1.0.0
 *
 * @param {Object} context Cloud context.
 * @returns {number|null} Limit, or null when unknown.
 */
export function keywordLimit(context) {
    const limit = context && context.rankings ? context.rankings.keyword_limit : null
    return typeof limit === 'number' && limit >= 0 ? limit : null
}

/**
 * Where the tracked keywords stand against the plan's keyword limit.
 *
 * The count is the keywords tracked on this site while the limit covers
 * every site of the account, so a count below the limit may still be refused;
 * Statute Cloud then answers with the keyword limit error.
 *
 * @since 1.0.0
 *
 * @param {number}      count Keywords tracked on this site.
 * @param {number|null} limit Plan's keyword limit, null when unknown.
 * @returns {string} `none` (the plan cannot track keywords), `reached`, `below`, or '' when the limit is unknown.
 */
export function keywordLimitState(count, limit) {
    if (typeof limit !== 'number') return ''
    if (limit === 0) return 'none'
    return (Number(count) || 0) >= limit ? 'reached' : 'below'
}

/**
 * The plan's keyword limit and the keywords this site tracks.
 *
 * The limit covers every site of the account while the count is this
 * site's only, so the two are stated apart rather than as "X of Y".
 *
 * @since 1.0.0
 *
 * @param {number} count Keywords tracked on this site.
 * @param {number} limit Plan's keyword limit.
 * @returns {string} For example "Your plan tracks up to 50 keywords across all your sites. This site tracks 3."
 */
export function keywordUsageLabel(count, limit) {
    /* translators: %d: keywords the plan may track across all sites */
    const plan = sprintf( _n( 'Your plan tracks up to %d keyword across all your sites.', 'Your plan tracks up to %d keywords across all your sites.', limit, 'statute-seo' ), limit )
    /* translators: %d: keywords tracked on this site */
    const site = sprintf( _n( 'This site tracks %d.', 'This site tracks %d.', count, 'statute-seo' ), count )
    return `${plan} ${site}`
}

/**
 * Wording of the notice shown once the plan's keyword limit is reached.
 *
 * The button matches the credits dialog it opens: Subscribe for the free
 * plan and pay as you go, Upgrade for a paid plan.
 *
 * @since 1.0.0
 *
 * @param {Object} context Cloud context.
 * @param {number} limit   Plan's keyword limit.
 * @returns {{text: string, button: string}} Notice text and its button label.
 */
export function keywordLimitReachedCopy(context, limit) {
    return {
        /* translators: %d: keywords the plan may track */
        text: sprintf( _n( 'You have reached the keyword limit of your Statute Cloud plan (%d keyword). Upgrade your plan to track more keywords, or stop tracking some.', 'You have reached the keyword limit of your Statute Cloud plan (%d keywords). Upgrade your plan to track more keywords, or stop tracking some.', limit, 'statute-seo' ), limit ),
        button: rankPlanGateCopy(context).button,
    }
}

/**
 * A rank check price, when it is well formed.
 *
 * @since 1.0.0
 *
 * @param {*} price `{ credits, per_keywords }` from Statute Cloud.
 * @returns {{credits: number, per_keywords: number}|null} Price, or null when missing or malformed.
 */
function validPrice(price) {
    if (!price || typeof price.credits !== 'number' || typeof price.per_keywords !== 'number' || price.per_keywords < 1) return null
    return { credits: price.credits, per_keywords: price.per_keywords }
}

/**
 * The rank check price Statute Cloud reports on the account.
 *
 * Each daily check costs `credits` for every started batch of
 * `per_keywords` keywords. A free check (0 credits) has no price to show.
 *
 * @since 1.0.0
 *
 * @param {Object} context Cloud context.
 * @returns {{credits: number, per_keywords: number}|null} Price, or null when unknown or free.
 */
export function rankCheckPrice(context) {
    const price = validPrice(context && context.pricing && context.pricing.rank_check)
    return price && price.credits > 0 ? price : null
}

/**
 * The notice to show when Statute Cloud limits or pauses the daily rank check.
 *
 * Paused means the balance does not cover one batch of keywords, so
 * nothing is checked. Limited means it does not cover the daily cost, so
 * only the oldest keywords it covers, in whole batches, are checked;
 * `covered` is that number of keywords, or null when the price is unknown.
 *
 * @since 1.0.0
 *
 * @param {Object|null} tracking `tracking` from the overview.
 * @returns {{status: string, balance: number|null, covered: number|null}|null} Notice, or null when tracking is active or unknown.
 */
export function trackingNotice(tracking) {
    if (!tracking || (tracking.status !== 'paused' && tracking.status !== 'limited')) return null
    const balance = typeof tracking.credit_balance === 'number' ? tracking.credit_balance : null
    if (tracking.status === 'paused') return { status: 'paused', balance, covered: 0 }

    const price = validPrice(tracking.price)
    const covered = price && price.credits > 0 && balance !== null
        ? Math.floor(Math.max(0, balance) / price.credits) * price.per_keywords
        : null
    return { status: 'limited', balance, covered }
}

/**
 * Whether an error is Statute Cloud refusing keywords over the plan's limit.
 *
 * @since 1.0.0
 *
 * @param {*} error Error thrown by a request.
 * @returns {boolean} True for the keyword limit error.
 */
export function isKeywordLimitError(error) {
    const body = error && typeof error === 'object' ? (error.payload || error) : null
    return Boolean(body) && body.code === 'keyword_limit_reached'
}

/**
 * Whether a keyword limit error says the account is already at its limit.
 *
 * Statute Cloud refuses keywords that would go over the limit, which does
 * not mean the account is full; it is when the keywords it already tracks
 * across all sites reach the limit.
 *
 * @since 1.0.0
 *
 * @param {*} error Error thrown by a request.
 * @returns {boolean} True when the error reports the account's keywords at or over a limit above 0.
 */
export function accountAtKeywordLimit(error) {
    if (!isKeywordLimitError(error)) return false
    const body = error.payload || error
    return typeof body.limit === 'number' && body.limit > 0 && typeof body.current_active === 'number' && body.current_active >= body.limit
}

/**
 * Whether the current user may use rank tracking.
 *
 * Reads the tools PHP localized, which leave out the tool for users without
 * the capability to manage tracked keywords.
 *
 * @since 1.0.0
 *
 * @returns {boolean} True when PHP registered the tool for this user.
 */
export function rankTrackingAvailable() {
    const cloud = cloudConfig().cloud
    const tools = cloud && Array.isArray(cloud.tools) ? cloud.tools : []
    return tools.some((tool) => tool && tool.id === RANK_TRACKING_TOOL)
}

/**
 * Wording of the notice shown when the plan does not include rank tracking.
 *
 * Matches the credits dialog the notice opens: Subscribe for the free plan
 * and pay as you go, Upgrade for a paid plan. Used by the rank tracking panel
 * and the editor drawer rankings.
 *
 * @since 1.0.0
 *
 * @param {Object} context Cloud context.
 * @returns {{text: string, button: string}} Notice text and its button label.
 */
export function rankPlanGateCopy(context) {
    if (isSubscribed(context)) {
        return {
            text: __( 'Your Statute Cloud plan does not include rank tracking. Upgrade your plan to see positions.', 'statute-seo' ),
            button: __( 'Upgrade plan', 'statute-seo' ),
        }
    }
    return {
        text: __( 'Your Statute Cloud plan does not include rank tracking. Subscribe to a plan that does to see positions.', 'statute-seo' ),
        button: __( 'Subscribe', 'statute-seo' ),
    }
}
