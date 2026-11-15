/**
 * Statute SEO - Show how long something has been running.
 *
 * @since 1.0.0
 */

/**
 * Format a number of seconds as minutes and seconds, for example 1:05.
 *
 * @since 1.0.0
 *
 * @param {number} seconds Seconds since it started.
 * @returns {string} Minutes and two-digit seconds; 0:00 for a negative or missing value.
 */
export function formatElapsed(seconds) {
    const total = Number.isFinite(seconds) && seconds > 0 ? Math.floor(seconds) : 0
    const minutes = Math.floor(total / 60)
    const rest = total % 60
    return `${minutes}:${rest < 10 ? '0' : ''}${rest}`
}
