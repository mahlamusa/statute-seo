/**
 * Statute SEO - Reload the rank tracking overview after a top-up or a plan change.
 *
 * Statute Cloud works out whether rank tracking is paused or limited from the
 * live credit balance, and whether the plan includes rank tracking at all,
 * each time the overview is read, but the rank tracking panel reads it only
 * when it opens or the history range changes. When the user tops up or
 * subscribes from the panel, the billing return refreshes the cloud context
 * only. This watches that context and reloads the overview once the balance
 * rises while a paused or limited notice shows, or once the plan changes
 * while the plan gate shows, so the notice goes away without a page reload.
 * The first balance or plan the context loads is not a change, so opening
 * the panel never loads the overview twice. Used by the rank tracking panel only.
 *
 * @since 1.0.0
 */
import { watch } from 'vue'

/**
 * Reload the overview when the balance rises under a tracking notice or the plan changes under the plan gate.
 *
 * Call it from a component setup so the watchers stop on unmount.
 *
 * @since 1.0.0
 *
 * @param {Object}   cloud     Reactive cloud context (`useCloudContext()`).
 * @param {Object}   notice    Computed ref of the tracking notice, null when tracking is active.
 * @param {Object}   planGated Computed ref, true while the overview says the plan does not include rank tracking.
 * @param {Function} reload    Loads the overview again.
 * @returns {void}
 */
export function useRankNoticeReload(cloud, notice, planGated, reload) {
    watch(
        () => cloud.credit_balance,
        (balance, previous) => {
            if (!notice.value || typeof balance !== 'number' || typeof previous !== 'number') return
            if (balance > previous) reload()
        }
    )
    watch(
        () => cloud.plan,
        (plan, previous) => {
            if (planGated.value && typeof plan === 'string' && typeof previous === 'string') reload()
        }
    )
}
