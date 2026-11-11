/**
 * Statute SEO - Which bulk batches the posts list progress banner shows.
 *
 * Plain JS with no DOM or Vue so the list table entry can bundle it and the
 * decisions stay testable. A user can run several bulk batches at once; the
 * banner shows one line per batch. A running batch is always shown; a
 * finished or cancelled one only while its line is already on the banner,
 * so a page load never brings back a batch that ended before it.
 *
 * @since 1.0.0
 */

/**
 * Batches the banner shows, in the order the server lists them.
 *
 * @since 1.0.0
 *
 * @param {Array<{batch_id: string, active: boolean}>} batches  Batches from the bulk status endpoint.
 * @param {Set<string>}                                 shownIds Batch IDs whose line is on the banner.
 * @returns {Array<{batch_id: string, active: boolean}>} Batches to show.
 */
export function batchesToShow(batches, shownIds) {
    return (Array.isArray(batches) ? batches : []).filter(
        (batch) => batch && batch.batch_id && (batch.active || shownIds.has(batch.batch_id))
    )
}

/**
 * Whether any batch is still running, so polling goes on.
 *
 * @since 1.0.0
 *
 * @param {Array<{active: boolean}>} batches Batches the banner shows.
 * @returns {boolean} True when at least one batch is running.
 */
export function anyActive(batches) {
    return batches.some((batch) => batch.active)
}
