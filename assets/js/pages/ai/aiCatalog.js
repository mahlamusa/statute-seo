/**
 * Statute SEO - What the AI page shows about each Statute Cloud action.
 *
 * Names and one-line descriptions for the action keys Statute Cloud prices in
 * `GET /v1/account` (`pricing.actions`), plus helpers that turn the cloud
 * context into the AI page's cost table and credit meter. Prices always come
 * from the cloud context; nothing here hardcodes a cost.
 *
 * @since 1.0.0
 */
import { __, sprintf } from '@wordpress/i18n'
import { requiredPlan } from '@/js/cloud/cloudContext'

/**
 * Pricing key of the optimize action, priced as base + per check, capped.
 *
 * @since 1.0.0
 *
 * @type {string}
 */
export const OPTIMIZE_ACTION = 'optimize'

/**
 * Pricing key of the keyword volume lookup, priced per 10 keywords.
 *
 * @since 1.0.0
 *
 * @type {string}
 */
export const PER_TEN_KEYWORDS_ACTION = 'dataforseo_keywords'

/**
 * Names and descriptions of the actions Statute Cloud prices.
 *
 * @since 1.0.0
 *
 * @returns {Object<string, {label: string, description: string}>} Keyed by pricing action key.
 */
export function actionCatalog() {
    return {
        [OPTIMIZE_ACTION]: {
            label: __( 'Optimize a post', 'statute-seo' ),
            description: __( 'Fixes the SEO checks a post fails, then lets you review or revert the changes.', 'statute-seo' ),
        },
        generate_meta: {
            label: __( 'Title and description suggestions', 'statute-seo' ),
            description: __( 'Writes SEO title and meta description options for a post.', 'statute-seo' ),
        },
        suggest_keywords: {
            label: __( 'Keyword suggestions', 'statute-seo' ),
            description: __( 'Suggests related keywords and questions for a post.', 'statute-seo' ),
        },
        analyze_readability: {
            label: __( 'Readability analysis', 'statute-seo' ),
            description: __( 'Points out passages that are hard to read and how to fix them.', 'statute-seo' ),
        },
        keyword_research: {
            label: __( 'Keyword research', 'statute-seo' ),
            description: __( 'Finds keyword ideas for a topic.', 'statute-seo' ),
        },
        content_brief: {
            label: __( 'Content brief', 'statute-seo' ),
            description: __( 'Outlines a post for a keyword from the live search results, ready to turn into a draft.', 'statute-seo' ),
        },
        internal_links: {
            label: __( 'Internal link suggestions', 'statute-seo' ),
            description: __( 'Suggests links to your own posts.', 'statute-seo' ),
        },
        audit: {
            label: __( 'AI post audit', 'statute-seo' ),
            description: __( 'Reviews a post with AI and lists what to improve.', 'statute-seo' ),
        },
        authority_enrichment: {
            label: __( 'Authority data', 'statute-seo' ),
            description: __( 'Adds domain authority data to an audit.', 'statute-seo' ),
        },
        cloud_audit: {
            label: __( 'Cloud audit', 'statute-seo' ),
            description: __( 'Audits a page from Statute Cloud with authority data.', 'statute-seo' ),
        },
        faq: {
            label: __( 'FAQ generator', 'statute-seo' ),
            description: __( 'Writes questions and answers from a post, added as a FAQ block with FAQPage schema.', 'statute-seo' ),
        },
        og_image: {
            label: __( 'Social image', 'statute-seo' ),
            description: __( 'Generates the image shown when a post is shared.', 'statute-seo' ),
        },
        image_alt: {
            label: __( 'Image alt text', 'statute-seo' ),
            description: __( 'Writes alt text for an image in the Media Library, per image.', 'statute-seo' ),
        },
        [PER_TEN_KEYWORDS_ACTION]: {
            label: __( 'Keyword volumes', 'statute-seo' ),
            description: __( 'Search volume and difficulty for your keywords.', 'statute-seo' ),
        },
        dataforseo_serp: {
            label: __( 'Search results snapshot', 'statute-seo' ),
            description: __( 'The live search results for a keyword.', 'statute-seo' ),
        },
        dataforseo_backlinks: {
            label: __( 'Backlink data', 'statute-seo' ),
            description: __( 'Backlinks pointing at a page.', 'statute-seo' ),
        },
        dataforseo_keyword_ideas: {
            label: __( 'Keyword ideas', 'statute-seo' ),
            description: __( 'Related keyword ideas with search volumes.', 'statute-seo' ),
        },
    }
}

/**
 * The AI features the plugin itself offers, shown before connecting.
 *
 * Tools added later list themselves through the AI tools registry.
 *
 * @since 1.0.0
 *
 * @returns {Array<{action: string, label: string, description: string}>} Built-in AI features.
 */
export function builtInFeatures() {
    const catalog = actionCatalog()
    return [OPTIMIZE_ACTION, 'generate_meta', 'suggest_keywords', 'analyze_readability']
        .map((action) => ({ action, ...catalog[action] }))
}

/**
 * Readable name for an action key the catalog does not know.
 *
 * @since 1.0.0
 *
 * @param {string} action Pricing action key, for example `bulk_alt_text`.
 * @returns {string} For example "Bulk alt text".
 */
export function humanizeAction(action) {
    const words = String(action).replace(/[_-]+/g, ' ').trim()
    return words ? words.charAt(0).toUpperCase() + words.slice(1) : ''
}

/**
 * Rows of the cost table, in catalog order then any new actions.
 *
 * Each row carries the raw numbers; the page formats them. `kind` is
 * `flat` (one price per run), `per_ten` (price per 10 keywords) or
 * `optimize` (base + per check fixed, capped at max).
 *
 * @since 1.0.0
 *
 * @param {Object} context Cloud context.
 * @returns {Array<{action: string, label: string, description: string, kind: string, cost: number|null, base?: number, perMetric?: number, max?: number}>} Rows; empty when the cloud reports no prices.
 */
export function costRows(context) {
    const pricing = (context && context.pricing) || {}
    const actions = pricing.actions && typeof pricing.actions === 'object' ? pricing.actions : null
    const optimize = pricing.optimize && typeof pricing.optimize === 'object' ? pricing.optimize : null
    const catalog = actionCatalog()
    const rows = []

    if (optimize && typeof optimize.base === 'number' && typeof optimize.per_metric === 'number' && typeof optimize.max === 'number') {
        rows.push({
            action: OPTIMIZE_ACTION,
            ...catalog[OPTIMIZE_ACTION],
            kind: 'optimize',
            cost: null,
            base: optimize.base,
            perMetric: optimize.per_metric,
            max: optimize.max,
        })
    }

    if (!actions) return rows

    const known = Object.keys(catalog).filter((action) => action !== OPTIMIZE_ACTION && typeof actions[action] === 'number')
    const extra = Object.keys(actions).filter((action) => !catalog[action] && typeof actions[action] === 'number')

    known.forEach((action) => {
        rows.push({
            action,
            ...catalog[action],
            kind: action === PER_TEN_KEYWORDS_ACTION ? 'per_ten' : 'flat',
            cost: actions[action],
        })
    })
    extra.forEach((action) => {
        rows.push({ action, label: humanizeAction(action), description: '', kind: 'flat', cost: actions[action] })
    })

    return rows
}

/**
 * The credit meter: balance, monthly allowance, share left, top-up credits and renewal date.
 *
 * When the cloud splits the balance and the plan has a monthly allowance,
 * the balance and share count only what is left of the allowance and the
 * top-up credits, which stay after the renewal, are reported apart.
 * Otherwise the balance is the total and `topUp` is null. The renewal date
 * is null without a monthly allowance or once it has passed, as the cloud
 * can still report the old date of a subscription that ended.
 *
 * @since 1.0.0
 *
 * @param {Object} context Cloud context.
 * @returns {{balance: number|null, allowance: number|null, percent: number|null, topUp: number|null, renewsAt: Date|null}} Unknown parts are null.
 */
export function creditMeter(context) {
    const total = context && typeof context.credit_balance === 'number' ? context.credit_balance : null
    const allowance = context && typeof context.credits_per_period === 'number' && context.credits_per_period > 0 ? context.credits_per_period : null
    const split = allowance !== null && typeof context.allowance_balance === 'number' && typeof context.top_up_balance === 'number'
    const balance = split ? context.allowance_balance : total
    const renews = context && typeof context.period_renews_at === 'string' ? new Date(context.period_renews_at) : null

    return {
        balance,
        allowance,
        percent: balance !== null && allowance !== null ? Math.max(0, Math.min(100, Math.round((balance / allowance) * 100))) : null,
        topUp: split ? context.top_up_balance : null,
        renewsAt: allowance !== null && renews && renews.getTime() > Date.now() ? renews : null,
    }
}

/**
 * Whether the account pays for a plan, so the page offers Upgrade instead of Subscribe.
 *
 * Pay as you go buys credits without a subscription, so it is offered
 * Subscribe like the free plan. Used by the AI page credit meter and the
 * credits dialog.
 *
 * @since 1.0.0
 *
 * @param {Object} context Cloud context.
 * @returns {boolean} True for any plan other than free and pay as you go.
 */
export function isSubscribed(context) {
    return Boolean(context && context.plan) && context.plan !== 'free' && context.plan !== 'payg'
}

/**
 * Human label for a Statute Cloud plan slug (free, starter, business, agency).
 *
 * @since 1.0.0
 *
 * @param {string} plan Plan slug from the cloud account.
 * @returns {string} Translated plan label.
 */
export function planLabel(plan) {
    if (plan === 'starter')  return __( 'Solo', 'statute-seo' )
    if (plan === 'business') return __( 'Business', 'statute-seo' )
    if (plan === 'agency')   return __( 'Agency', 'statute-seo' )
    return __( 'Free', 'statute-seo' )
}

/**
 * Note naming the plan an action needs when the current plan ranks below it.
 *
 * Shown next to a cost so a user on a lower plan learns about the gate
 * before buying credits for it. Used by the AI tools grid, the cost table
 * and the keyword research live data option.
 *
 * @since 1.0.0
 *
 * @param {Object} context Cloud context.
 * @param {string} action  Action key from `pricing.actions`.
 * @returns {string} For example "Needs the Solo plan", or empty when the plan allows the action or the cloud does not report plans.
 */
export function planNote(context, action) {
    const plan = requiredPlan(context, action)
    /* translators: %s: plan name, for example Solo */
    return plan === null ? '' : sprintf( __( 'Needs the %s plan', 'statute-seo' ), planLabel(plan) )
}
