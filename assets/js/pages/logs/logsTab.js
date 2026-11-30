/**
 * Statute SEO - sub-tab of Status & Tools > Logs, kept in the URL hash.
 *
 * The AI agent tab is `#logs/agent`, so a link such as
 * `admin.php?page=statute-seo-status-tools&tab=logs#logs/agent` opens it.
 * Activity, the default, has no hash.
 *
 * @since 1.0.0
 */

/**
 * The default sub-tab.
 *
 * @since 1.0.0
 *
 * @type {string}
 */
export const DEFAULT_LOGS_TAB = 'activity'

/**
 * Sub-tabs other than the default, as named in the hash.
 *
 * @since 1.0.0
 *
 * @type {string[]}
 */
const HASH_TABS = ['agent']

/**
 * Hash prefix of the sub-tabs.
 *
 * @since 1.0.0
 *
 * @type {string}
 */
const PREFIX = '#logs/'

/**
 * The sub-tab a URL hash names.
 *
 * @since 1.0.0
 *
 * @param {string} hash URL hash, for example `#logs/agent`.
 * @returns {string} The sub-tab, or the default when the hash names none.
 */
export function logsTabFromHash(hash) {
    const text = String(hash || '')
    const tab = text.startsWith(PREFIX) ? text.slice(PREFIX.length) : ''
    return HASH_TABS.includes(tab) ? tab : DEFAULT_LOGS_TAB
}

/**
 * The URL hash of a sub-tab.
 *
 * @since 1.0.0
 *
 * @param {string} tab Sub-tab.
 * @returns {string} For example `#logs/agent`; an empty string for the default.
 */
export function logsTabHash(tab) {
    return HASH_TABS.includes(tab) ? PREFIX + tab : ''
}
