/**
 * Statute SEO - Reload the rank tracking overview after a top-up.
 *
 * Statute Cloud works out whether rank tracking is paused or limited from the
 * live credit balance each time the overview is read, but the rank tracking
 * panel reads it only when it opens or the history range changes. When the
 * user tops up from the panel's paused or limited notice, the billing return
 * refreshes the cloud context only. This watches that balance and reloads the
 * overview once it rises while a notice is shown, so the notice goes away
 * without a page reload. The first balance the context loads is not a rise,
 * so opening the panel never loads the overview twice. Used by the rank tracking panel only.
 *
 * @since 1.0.0
 */
import { watch } from 'vue'

/**
 * Reload the overview when the credit balance rises while a tracking notice shows.
 *
 * Call it from a component setup so the watcher stops on unmount.
 *
 * @since 1.0.0
 *
 * @param {Object}   cloud  Reactive cloud context (`useCloudContext()`).
 * @param {Object}   notice Computed ref of the tracking notice, null when tracking is active.
 * @param {Function} reload Loads the overview again.
 * @returns {void}
 */
export function useRankNoticeReload(cloud, notice, reload) {
    watch(
        () => cloud.credit_balance,
        (balance, previous) => {
            if (!notice.value || typeof balance !== 'number' || typeof previous !== 'number') return
            if (balance > previous) reload()
        }
    )
}
