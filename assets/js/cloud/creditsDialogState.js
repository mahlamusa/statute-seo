/**
 * Statute SEO - What the credits dialog shows after a billing return.
 *
 * The dialog opens with the balance and plan from the error that caused it.
 * When the user comes back from billing the cloud context is refreshed; once
 * the balance rises above that snapshot, or for a plan gate the plan now
 * ranks at or above the required plan, the dialog stops asking for a top-up
 * and confirms the change instead. When the required plan or the plan order
 * is unknown, any plan change resolves a plan gate. Also
 * picks the dialog wording: free accounts are offered Subscribe, subscribers
 * Upgrade, for a plan gate as for a low balance. Top up is offered for a low
 * balance only, because a top-up never unlocks a plan-gated action. Users who
 * cannot manage the connection are asked to contact a site administrator
 * instead. Used by the credits dialog only.
 *
 * @since 1.0.0
 */
import { computed, reactive, watch } from 'vue'
import { __ } from '@wordpress/i18n'
import { planIncludes } from './cloudContext'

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
    const opened = reactive({ balance: null, plan: null, requiredPlan: null })

    watch(
        () => [dialogs.dialog, dialogs.error],
        ([dialog, error]) => {
            if (dialog !== 'credits') return
            const live = typeof cloud.credit_balance === 'number' ? cloud.credit_balance : null
            opened.balance = error && typeof error.credit_balance === 'number' ? error.credit_balance : live
            opened.plan = (error && error.current_plan) || cloud.plan || null
            opened.requiredPlan = (error && error.required_plan) || null
        },
        { immediate: true, flush: 'sync' }
    )

    const planRequired = computed(() => Boolean(dialogs.error && dialogs.error.code === 'plan_required'))

    const live = computed(() => (typeof cloud.credit_balance === 'number' ? cloud.credit_balance : null))

    const resolved = computed(() => {
        if (planRequired.value) {
            const included = planIncludes(cloud, opened.requiredPlan)
            return included !== null ? included : Boolean(cloud.plan) && cloud.plan !== opened.plan
        }
        return live.value !== null && opened.balance !== null && live.value > opened.balance
    })

    const balance = computed(() => {
        if (resolved.value && live.value !== null) return live.value
        return opened.balance !== null ? opened.balance : live.value
    })

    return { planRequired, resolved, balance }
}

/**
 * Title, lead and buttons of the credits dialog.
 *
 * A plan gate never offers Top up: every plan-gated action needs a
 * subscription, and buying credits only moves a free account to pay as you
 * go, which still fails the gate. A user who cannot manage the Statute Cloud
 * connection is told to ask a site administrator and offered no billing
 * button, because the billing pages need a Statute Cloud login they do not
 * have.
 *
 * @since 1.0.0
 *
 * @param {Object}  state              Dialog state.
 * @param {boolean} state.planRequired The dialog is a plan gate.
 * @param {boolean} state.resolved     Billing resolved it.
 * @param {boolean} state.subscribed   The account has a paid plan.
 * @param {boolean} state.canManage    The user can manage the Statute Cloud connection and billing.
 * @returns {{title: string, lead: string, planLabel: string, planLink: string, topUp: boolean, plan: boolean}} Wording, `planLink` naming the cloud link of the plan button (`upgrade` or `subscribe`), whether to offer Top up, and whether to offer the plan button.
 */
export function creditsDialogCopy({ planRequired, resolved, subscribed, canManage }) {
    const plan = {
        ...(subscribed
            ? { planLabel: __( 'Upgrade plan', 'statute-seo' ), planLink: 'upgrade' }
            : { planLabel: __( 'Subscribe', 'statute-seo' ), planLink: 'subscribe' }),
        topUp: canManage && !planRequired,
        plan: canManage,
    }

    if (resolved) {
        return {
            title: planRequired ? __( 'Plan updated', 'statute-seo' ) : __( 'Credits added', 'statute-seo' ),
            lead: __( 'Thanks. You can carry on where you left off.', 'statute-seo' ),
            ...plan,
        }
    }
    if (planRequired && !canManage) {
        return {
            title: subscribed ? __( 'Upgrade your plan', 'statute-seo' ) : __( 'Subscribe to use this', 'statute-seo' ),
            lead: __( 'Your Statute Cloud plan does not include this. Ask a site administrator to top up or change the Statute Cloud plan.', 'statute-seo' ),
            ...plan,
        }
    }
    if (planRequired && subscribed) {
        return {
            title: __( 'Upgrade your plan', 'statute-seo' ),
            lead: __( 'Your Statute Cloud plan does not include this. Upgrade your plan to use it.', 'statute-seo' ),
            ...plan,
        }
    }
    if (planRequired) {
        return {
            title: __( 'Subscribe to use this', 'statute-seo' ),
            lead: __( 'Your Statute Cloud plan does not include this. Subscribe to a plan that does to use it.', 'statute-seo' ),
            ...plan,
        }
    }
    if (!canManage) {
        return {
            title: __( 'Not enough credits', 'statute-seo' ),
            lead: __( 'You do not have enough credits for this. Ask a site administrator to top up or change the Statute Cloud plan.', 'statute-seo' ),
            ...plan,
        }
    }
    return {
        title: __( 'Not enough credits', 'statute-seo' ),
        lead: subscribed
            ? __( 'You do not have enough credits for this. Top up, or upgrade for a bigger monthly allowance.', 'statute-seo' )
            : __( 'You do not have enough credits for this. Top up, or subscribe for a monthly allowance.', 'statute-seo' ),
        ...plan,
    }
}
