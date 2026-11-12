/**
 * Statute SEO - Backoff for the bulk progress banner on the posts list.
 *
 * Plain JS with no DOM or Vue so the list table entry can bundle it and the
 * decision stays testable. A failed status request does not end the banner:
 * polling backs off and gives up only after several failures in a row.
 *
 * @since 1.0.0
 */

/**
 * Status requests in a row that may fail before polling gives up.
 *
 * @since 1.0.0
 */
export const MAX_POLL_FAILURES = 3

/**
 * Delay before the next bulk status poll.
 *
 * Doubles the interval for every failure in a row.
 *
 * @since 1.0.0
 *
 * @param {number} failures   Status requests in a row that failed.
 * @param {number} intervalMs Delay between polls when nothing failed.
 * @returns {number|null} Delay in milliseconds, or null when polling should stop.
 */
export function bulkPollDelay(failures, intervalMs) {
    if (failures >= MAX_POLL_FAILURES) {
        return null
    }
    return intervalMs * 2 ** failures
}
