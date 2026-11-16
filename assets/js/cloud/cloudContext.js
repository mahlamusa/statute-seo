/**
 * Statute SEO - Statute Cloud context shared by every AI button.
 *
 * Holds the connection state, plan, credit balance, per-action costs and
 * billing links (once connected: also the keyword limit of the plan; before
 * connecting nothing is asked of Statute Cloud) that PHP localizes into `window.statuteSeoConfig.cloud` (page
 * apps) or `window.statuteSeoDrawer.cloud` (editor drawer), and refreshes them
 * from `GET statute-seo/v1/cloud/context`. Used by the Content AI page, the
 * editor drawer AI tab, the Posts list bulk actions and every AI tool.
 *
 * Page loads only get cached data; when `stale` is true call
 * `ensureCloudContext()` once to fetch the live balance and costs.
 *
 * @since 1.0.0
 */
import { reactive } from 'vue'
import { __, _n, sprintf } from '@wordpress/i18n'
import { httpUrl, withQuery } from './urls'

const EMPTY = {
    connected: false,
    unreachable: false,
    stale: false,
    plan: null,
    credit_balance: null,
    credits_per_period: null,
    period_renews_at: null,
    period_ends_at: null,
    allowance_balance: null,
    top_up_balance: null,
    rankings: { keyword_limit: null },
    pricing: { actions: null, optimize: null, rank_check: null, writing: null, required_plans: null, plan_order: null },
    urls: {},
    can_connect: false,
    site_moved: false,
}

/**
 * The localized config of the app on this screen.
 *
 * @since 1.0.0
 *
 * @returns {Object} `statuteSeoConfig` when it carries the cloud entry, else `statuteSeoDrawer`.
 */
export function cloudConfig() {
    if (typeof window === 'undefined') return {}
    if (window.statuteSeoConfig && window.statuteSeoConfig.cloud) return window.statuteSeoConfig
    return window.statuteSeoDrawer || {}
}

/**
 * Posts list URL of this site.
 *
 * @since 1.0.0
 *
 * @returns {string} Absolute URL, or empty when the admin URL is not localized.
 */
export function postsListUrl() {
    const admin = cloudConfig().adminUrl
    return typeof admin === 'string' && admin ? admin.replace(/\/?$/, '/') + 'edit.php' : ''
}

const state = reactive({
    ...EMPTY,
    ...((cloudConfig().cloud && cloudConfig().cloud.context) || {}),
    loading: false,
})

let inflight = null

/**
 * Reactive cloud context.
 *
 * @since 1.0.0
 *
 * @returns {Object} Context plus a `loading` flag.
 */
export function useCloudContext() {
    return state
}

/**
 * Call a plugin REST route with the localized nonce.
 *
 * @since 1.0.0
 *
 * @param {string} path    Route relative to the statute-seo/v1 namespace, without a query string.
 * @param {Object} options fetch options, plus `query` for the query parameters.
 * When the site itself stopped the request (a body that is not JSON, or the
 * WordPress critical error answer, whose message is HTML) the error gets a
 * plain message and `siteStopped`, so no screen shows the raw page.
 *
 * @returns {Promise<Object>} Decoded JSON body.
 * @throws {Error} With the server message, the HTTP status as `status`, the body as `payload` and `siteStopped`, on a non-2xx response.
 */
export async function cloudRequest(path, options = {}) {
    const config = cloudConfig()
    const base = (config.restUrl || '/wp-json/statute-seo/v1/').replace(/\/?$/, '/')
    const { query = {}, ...init } = options
    const res = await fetch(withQuery(base + path, query), {
        credentials: 'same-origin',
        ...init,
        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': config.nonce || '', ...(init.headers || {}) },
    })
    const decoded = await res.json().catch(() => null)
    const payload = decoded && typeof decoded === 'object' ? decoded : {}
    if (!res.ok) {
        const siteStopped = payload !== decoded || payload.code === 'internal_server_error'
        const error = new Error(siteStopped ? __( 'The site stopped the request before it finished. Try again.', 'statute-seo' ) : (payload.message || `Request failed: ${res.status}`))
        error.status = res.status
        error.payload = payload
        error.siteStopped = siteStopped
        throw error
    }
    return decoded === null ? {} : decoded
}

/**
 * Fetch the context from the server and update the shared state.
 *
 * The server lets each user skip its cache only every few seconds. A
 * refresh made when the user comes back from billing has its own allowance
 * there, so it is not held back by one that ran just before they left.
 *
 * @since 1.0.0
 *
 * @param {boolean} refresh      Skip the server cache, for example after credits were spent.
 * @param {boolean} afterBilling The user just came back from topping up, subscribing or upgrading.
 * @returns {Promise<void>}
 */
export function refreshCloudContext(refresh = false, afterBilling = false) {
    if (inflight) {
        return refresh ? inflight.then(() => refreshCloudContext(true, afterBilling)) : inflight
    }
    const query = {}
    if (refresh) query.refresh = 1
    if (refresh && afterBilling) query.billing = 1
    state.loading = true
    inflight = cloudRequest('cloud/context', { query })
        .then((context) => { Object.assign(state, EMPTY, context) })
        .catch(() => { /* Keep the last known context. */ })
        .finally(() => {
            state.loading = false
            inflight = null
        })
    return inflight
}

/**
 * Take the plan and balance a cloud error reports into the shared context.
 *
 * A credits or plan error comes straight from Statute Cloud, so its plan and
 * balance are newer than the cached context. Without this the credits dialog
 * compares the error with an out of date context and can read as resolved
 * before the user has paid. Fields the error does not report are left as
 * they are.
 *
 * @since 1.0.0
 *
 * @param {Object} error Normalized cloud error (`normalizeCloudError()`).
 * @returns {void}
 */
export function applyCloudError(error) {
    if (typeof error.current_plan === 'string') state.plan = error.current_plan
    if (typeof error.credit_balance === 'number') state.credit_balance = error.credit_balance
}

/**
 * Fetch the context once when the page only had cached data.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
export function ensureCloudContext() {
    return state.stale ? refreshCloudContext(false) : Promise.resolve()
}

/**
 * The error shown when the site address changed since the site connected to Statute Cloud.
 *
 * Matches the `site_moved` error the server returns for a job it did not
 * send, so a button can open the Connect dialog with the same explanation
 * before calling the server.
 *
 * @since 1.0.0
 *
 * @returns {Object} Normalized cloud error with the reconnect explanation.
 */
export function siteMovedError() {
    return {
        code: 'site_moved',
        message: __( 'This site’s address or permalink settings changed since it was connected to Statute Cloud. Reconnect to keep using AI.', 'statute-seo' ),
        cta: 'connect',
        credit_balance: null,
        current_plan: null,
        required_plan: null,
    }
}

/**
 * Credits an action costs.
 *
 * @since 1.0.0
 *
 * @param {Object} context Cloud context.
 * @param {string} action  Action key from `pricing.actions`.
 * @returns {number|null} Cost, or null when the cloud does not report it.
 */
export function actionCost(context, action) {
    const actions = context && context.pricing && context.pricing.actions
    if (!action || !actions || typeof actions[action] !== 'number') return null
    return actions[action]
}

/**
 * Free credits a new Statute Cloud account gets.
 *
 * Fixed text, because the plugin asks Statute Cloud for nothing before the
 * site connects. Keep it in step with the free_bonus_credits default of
 * Statute Cloud.
 *
 * @since 1.0.0
 */
export const FREE_CREDITS = 100

/**
 * Sentence offering the free credits of a new Statute Cloud account.
 *
 * @since 1.0.0
 *
 * @returns {string} For example "New Statute Cloud accounts get 100 free credits."
 */
export function freeCreditOffer() {
    /* translators: %d: free credits a new Statute Cloud account gets */
    return sprintf( _n( 'New Statute Cloud accounts get %d free credit.', 'New Statute Cloud accounts get %d free credits.', FREE_CREDITS, 'statute-seo' ), FREE_CREDITS )
}

/**
 * The public Statute Cloud pricing page, linked before the site connects.
 *
 * @since 1.0.0
 *
 * @param {Object} context Cloud context.
 * @returns {string} The http(s) URL, or an empty string.
 */
export function pricingPageUrl(context) {
    return httpUrl(context && context.urls && context.urls.pricing)
}

/**
 * Whether the balance covers a cost.
 *
 * @since 1.0.0
 *
 * @param {Object}      context Cloud context.
 * @param {number|null} cost    Credits needed.
 * @returns {boolean|null} True or false, or null when the balance or cost is unknown.
 */
export function canAfford(context, cost) {
    if (cost === null || !context || typeof context.credit_balance !== 'number') return null
    return context.credit_balance >= cost
}

/**
 * Whether the balance covers an action, asking the server once when the cached balance says no.
 *
 * The cached balance can be out of date, for example right after a top-up,
 * so a button checks with the server before showing the credits dialog.
 *
 * @since 1.0.0
 *
 * @param {Function} getCost Returns the credits the action costs, or null when unknown; read again after the refresh.
 * @returns {Promise<boolean>} False only when the balance is known to be too low after the check.
 */
export async function confirmCredits(getCost) {
    if (canAfford(state, getCost()) !== false) return true
    await refreshCloudContext(true)
    return canAfford(state, getCost()) !== false
}

/**
 * Whether the current plan ranks at or above a plan.
 *
 * Reads `pricing.plan_order`. Used to decide whether a plan-gated action
 * is included, and whether a plan gate in the credits dialog is resolved.
 *
 * @since 1.0.0
 *
 * @param {Object}      context Cloud context.
 * @param {string|null} plan    Plan slug to compare against.
 * @returns {boolean|null} Whether the current plan includes the plan, or null when the order is missing or either plan is not in it.
 */
export function planIncludes(context, plan) {
    const pricing = context && context.pricing
    const order = pricing && Array.isArray(pricing.plan_order) ? pricing.plan_order : null
    if (!order || typeof plan !== 'string') return null
    const current = order.indexOf(context.plan)
    const needed = order.indexOf(plan)
    return current !== -1 && needed !== -1 ? current >= needed : null
}

/**
 * The plan an action needs when the current plan ranks below it.
 *
 * Reads `pricing.required_plans` and `pricing.plan_order`. When either is
 * missing, or the current or required plan is not in the order, the plan is
 * unknown here and the cloud reports the gate itself when the action runs.
 *
 * @since 1.0.0
 *
 * @param {Object} context Cloud context.
 * @param {string} action  Action key from `pricing.actions`.
 * @returns {string|null} Required plan slug, or null when the plan allows the action or it is unknown.
 */
export function requiredPlan(context, action) {
    const pricing = context && context.pricing
    const required = action && pricing && pricing.required_plans ? pricing.required_plans[action] : null
    return planIncludes(context, required) === false ? required : null
}

/**
 * The plan an action needs, asking the server once when the cached plan is too low.
 *
 * The cached plan can be out of date, for example right after an upgrade
 * in another tab, so a button checks with the server before showing the
 * plan gate.
 *
 * @since 1.0.0
 *
 * @param {string} action Action key from `pricing.actions`.
 * @returns {Promise<string|null>} Required plan slug when the plan is known to be too low after the check, else null.
 */
export async function confirmPlan(action) {
    if (requiredPlan(state, action) === null) return null
    await refreshCloudContext(true)
    return requiredPlan(state, action)
}

/**
 * Start connecting the site and send the browser to Statute Cloud.
 *
 * Sends the current screen URL so the server can return there after
 * connecting. The callback itself lands on the current Statute SEO page, or
 * the AI page from other screens such as the post editor, which is also
 * where the user ends up when the server rejects the return URL.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 * @throws {Error} When the server does not return an http(s) authorize URL.
 */
export async function startCloudConnect() {
    const page = new URLSearchParams(window.location.search).get('page') || ''
    const data = await cloudRequest('cloud/connect', {
        method: 'POST',
        body: JSON.stringify({
            return_page: page.indexOf('statute-seo') === 0 ? page : 'statute-seo-ai',
            return_url: window.location.href,
        }),
    })
    if (!data || !httpUrl(data.authorize_url)) {
        throw new Error('missing authorize_url')
    }
    window.location.href = data.authorize_url
}
