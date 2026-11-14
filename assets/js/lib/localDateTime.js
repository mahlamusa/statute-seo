/**
 * Statute SEO - Show a stored UTC time in the browser's time zone.
 *
 * @since 1.0.0
 */

/**
 * Format an ISO 8601 time with its offset as a local date and time.
 *
 * @since 1.0.0
 *
 * @param {string} iso    ISO 8601 time, e.g. 2026-11-14T12:00:00+00:00.
 * @param {string} locale Optional locale; the browser's when omitted.
 * @returns {string} Local date and time, or an empty string when the time is missing or invalid.
 */
export function localDateTime(iso, locale) {
    if (!iso) return ''
    const date = new Date(iso)
    if (Number.isNaN(date.getTime())) return ''
    return date.toLocaleString(locale, { dateStyle: 'medium', timeStyle: 'short' })
}
