/**
 * Statute SEO - What the credits dialog shows after a billing return.
 *
 * The dialog opens with the balance and plan from the error that caused it.
 * When the user comes back from billing the cloud context is refreshed; once
 * the balance rises above that snapshot, or the plan changes for a plan gate,
 * the dialog stops asking for a top-up and confirms the change instead. Used
 * by the credits dialog only.
 *
 * @since 1.0.0
 */
import { computed, reactive, watch } from 'vue'

/**
 * Track the credits dialog snapshot against the live cloud context.
 *
 * Call it from a component setup so the watcher stops on unmount.
 *
 * @since 1.0.0
 *
 * @param {Object} cloud   Reactive cloud context (`useCloudContext()`).
 * @param {Object} dialogs Reactive dialog state (`useCloudDialogs()`).
 * @returns {{planRequired: Object, resolved: Object, balance: Object}} Computed refs: the dialog is a plan gate, billing resolved it, and the balance to show (or null).
 */
export function useCreditsDialogState(cloud, dialogs) {
    const opened = reactive({ balance: null, plan: null })

    watch(
        () => [dialogs.dialog, dialogs.error],
        ([dialog, error]) => {
            if (dialog !== 'credits') return
            const live = typeof cloud.credit_balance === 'number' ? cloud.credit_balance : null
            opened.balance = error && typeof error.credit_balance === 'number' ? error.credit_balance : live
            opened.plan = (error && error.current_plan) || cloud.plan || null
        },
        { immediate: true, flush: 'sync' }
    )

    const planRequired = computed(() => Boolean(dialogs.error && dialogs.error.code === 'plan_required'))

    const live = computed(() => (typeof cloud.credit_balance === 'number' ? cloud.credit_balance : null))

    const resolved = computed(() => {
        if (planRequired.value) return Boolean(cloud.plan) && cloud.plan !== opened.plan
        return live.value !== null && opened.balance !== null && live.value > opened.balance
    })

    const balance = computed(() => {
        if (resolved.value && live.value !== null) return live.value
        return opened.balance !== null ? opened.balance : live.value
    })

    return { planRequired, resolved, balance }
}
