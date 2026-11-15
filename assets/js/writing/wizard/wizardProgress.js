/**
 * Statute SEO - What the article wizard says while a step's run is working.
 *
 * Maps a run's state (see `createWritingRun.js`) to the stage the user sees
 * under the progress bar. The stages come from the events Statute Cloud
 * already streams: no `meta` event yet means the run is still starting;
 * for research, the time before the `sources` event is the search and the
 * reading of the pages (Statute Cloud only sends keepalives then), and after
 * it the AI summarises them; the other JSON steps are being written once the
 * run has started. Each stage changes at most twice per run, so a polite
 * live region can announce it without chatter.
 *
 * @since 1.0.0
 */
import { __, _n, sprintf } from '@wordpress/i18n'

/**
 * What each JSON step says once its run has started.
 *
 * @since 1.0.0
 */
const WRITING_LABELS = {
    titles: () => __( 'Writing title ideas…', 'statute-seo' ),
    outline: () => __( 'Writing the outline…', 'statute-seo' ),
}

/**
 * The stage of a wizard step's run, in words.
 *
 * @since 1.0.0
 *
 * @param {string} step `research`, `titles` or `outline`.
 * @param {Object} run  The run's state: `status`, `tier` (set by the `meta` event) and `sources`.
 * @returns {{stage: string, label: string}} Stage key (`starting`, `searching`, `summarising` or `writing`) and its label.
 */
export function runProgress(step, run) {
    if (run.status === 'preparing' || run.tier === '') {
        return { stage: 'starting', label: __( 'Contacting Statute Cloud…', 'statute-seo' ) }
    }
    if (step === 'research') {
        const count = run.sources.length
        if (count === 0) return { stage: 'searching', label: __( 'Searching for your keyword and reading the top pages…', 'statute-seo' ) }
        return {
            stage: 'summarising',
            /* translators: %d: number of pages found */
            label: sprintf( _n( 'Found %d page. Summarising what it covers…', 'Found %d pages. Summarising what they cover…', count, 'statute-seo' ), count ),
        }
    }
    return { stage: 'writing', label: WRITING_LABELS[step]() }
}
