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
import { __, _n, sprintf } from '@wordpress/i18n'
import { actionCost, freeBonusCredits, requiredPlan } from '@/js/cloud/cloudContext'
import { optimizePriceLabel } from '@/js/pages/dashboard/dashboardAi'

/**
 * Pricing key of the optimize action, priced as base + per check, capped.
 *
 * @since 1.0.0
 *
 * @type {string}
 */
export const OPTIMIZE_ACTION = 'optimize'

/**
 * Pricing key of the daily rank check, priced per batch of tracked keywords.
 *
 * The cloud context carries its price as `pricing.rank_check` (credits per
 * batch of keywords), apart from the flat prices in `pricing.actions`.
 *
 * @since 1.0.0
 *
 * @type {string}
 */
export const RANK_CHECK_ACTION = 'rank_check'

/**
 * Pricing key of the keyword volume lookup, priced per 10 keywords.
 *
 * The cloud context carries its price as `pricing.keyword_volumes` (credits
 * per 10 keywords), apart from the flat prices in `pricing.actions`.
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
        pagespeed_analyze: {
            label: __( 'PageSpeed check', 'statute-seo' ),
            description: __( 'Measures how fast a page loads on mobile and desktop.', 'statute-seo' ),
        },
        [RANK_CHECK_ACTION]: {
            label: __( 'Rank tracking', 'statute-seo' ),
            description: __( 'Checks where your tracked keywords rank on Google, once a day.', 'statute-seo' ),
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
 * Lists every action the cloud context prices: flat prices from
 * `pricing.actions` (an action the catalog does not know gets a name made
 * from its key), the keyword volumes price from `pricing.keyword_volumes`,
 * optimize, the daily rank check and, last, the Content AI writing prices
 * from `pricing.writing` ({@see writingCostRows}).
 *
 * Each row carries the raw numbers; the page formats them. `kind` is
 * `flat` (one price per run), `per_ten` (price per 10 keywords),
 * `optimize` (base + per check fixed, capped at max), `rank_check`
 * (credits per batch of `perKeywords` tracked keywords, every day) or
 * `per_words` (`cost` credits per `perWords` words written).
 *
 * @since 1.0.0
 *
 * @param {Object} context Cloud context.
 * @returns {Array<{action: string, label: string, description: string, kind: string, cost: number|null, base?: number, perMetric?: number, max?: number, perKeywords?: number, perWords?: number}>} Rows; empty when the cloud reports no prices.
 */
export function costRows(context) {
    const pricing = (context && context.pricing) || {}
    const actions = pricing.actions && typeof pricing.actions === 'object' ? pricing.actions : null
    const optimize = pricing.optimize && typeof pricing.optimize === 'object' ? pricing.optimize : null
    const rankCheck = rankCheckPrice(context)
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

    if (rankCheck) {
        rows.push({
            action: RANK_CHECK_ACTION,
            ...catalog[RANK_CHECK_ACTION],
            kind: 'rank_check',
            cost: rankCheck.credits,
            perKeywords: rankCheck.per_keywords,
        })
    }

    if (!actions) return rows.concat(writingCostRows(context))

    const priced = [OPTIMIZE_ACTION, RANK_CHECK_ACTION]
    const prices = { ...actions, [PER_TEN_KEYWORDS_ACTION]: pricing.keyword_volumes }
    const known = Object.keys(catalog).filter((action) => !priced.includes(action) && typeof prices[action] === 'number')
    const extra = Object.keys(actions).filter((action) => !catalog[action] && typeof actions[action] === 'number')

    known.forEach((action) => {
        rows.push({
            action,
            ...catalog[action],
            kind: action === PER_TEN_KEYWORDS_ACTION ? 'per_ten' : 'flat',
            cost: prices[action],
        })
    })
    extra.forEach((action) => {
        rows.push({ action, label: humanizeAction(action), description: '', kind: 'flat', cost: actions[action] })
    })

    return rows.concat(writingCostRows(context))
}

/**
 * Rows of the cost table for Content AI writing, from `pricing.writing`.
 *
 * The same block the editor estimate reads: Standard and Premium are priced
 * per words written (`kind` `per_words`, one credit per `perWords` words),
 * research, images and voice learning at a flat price. The action keys are
 * the ones Statute Cloud gates by plan (`write.premium`, `write.research`),
 * so the plan note shows for them. A tier or price the cloud does not
 * report is left out.
 *
 * @since 1.0.0
 *
 * @param {Object} context Cloud context.
 * @returns {Array<{action: string, label: string, description: string, kind: string, cost: number, perWords?: number}>} Rows; empty when the cloud reports no writing prices.
 */
export function writingCostRows(context) {
    const writing = context && context.pricing && context.pricing.writing
    if (!writing || typeof writing !== 'object') return []

    const tiers = writing.tiers && typeof writing.tiers === 'object' ? writing.tiers : {}
    const tierRows = [
        {
            action: 'write.standard',
            tier: 'standard',
            label: __( 'Content AI writing, Standard', 'statute-seo' ),
            description: __( 'Text the AI writes in Standard quality, billed by the words written plus the words it reads, with a minimum per run.', 'statute-seo' ),
        },
        {
            action: 'write.premium',
            tier: 'premium',
            label: __( 'Content AI writing, Premium', 'statute-seo' ),
            description: __( 'Text the AI writes in Premium quality, billed by the words written plus the words it reads, with a minimum per run.', 'statute-seo' ),
        },
    ]
        .filter((row) => tiers[row.tier] && typeof tiers[row.tier].words_per_credit === 'number' && tiers[row.tier].words_per_credit > 0)
        .map(({ action, label, description, tier }) => ({ action, label, description, kind: 'per_words', cost: 1, perWords: tiers[tier].words_per_credit }))

    const flatRows = [
        {
            action: 'write.research',
            key: 'research_credits',
            label: __( 'Live search research', 'statute-seo' ),
            description: __( 'Researches the pages that rank for your keyword before the article wizard writes, per article.', 'statute-seo' ),
        },
        {
            action: 'write.image',
            key: 'image_credits',
            label: __( 'AI image', 'statute-seo' ),
            description: __( 'Generates an image for a post, per image.', 'statute-seo' ),
        },
        {
            action: 'write.voice_learn',
            key: 'voice_learn_credits',
            label: __( 'Learn a voice from my posts', 'statute-seo' ),
            description: __( 'Drafts a voice profile from posts you pick.', 'statute-seo' ),
        },
    ]
        .filter((row) => typeof writing[row.key] === 'number')
        .map(({ action, label, description, key }) => ({ action, label, description, kind: 'flat', cost: writing[key] }))

    return tierRows.concat(flatRows)
}

/**
 * The daily rank check price from `pricing.rank_check`.
 *
 * @since 1.0.0
 *
 * @param {Object} context Cloud context.
 * @returns {{credits: number, per_keywords: number}|null} Price, or null when unknown, malformed or free.
 */
function rankCheckPrice(context) {
    const price = context && context.pricing && context.pricing.rank_check
    if (!price || typeof price.credits !== 'number' || typeof price.per_keywords !== 'number' || price.per_keywords < 1 || price.credits < 1) {
        return null
    }
    return price
}

/**
 * Short price of an AI tool or feature, for its card.
 *
 * Flat actions read `pricing.actions`; optimize shows its per-post range
 * and rank tracking its daily price per batch of keywords. Used by the AI
 * tools grid and the AI page Connect view.
 *
 * @since 1.0.0
 *
 * @param {Object} context Cloud context.
 * @param {string} action  Pricing action key of the tool.
 * @returns {string} For example "2 credits", "Free", "1 to 6 credits a post" or "1 credit per 10 keywords a day"; empty when unknown.
 */
export function toolPriceLabel(context, action) {
    if (action === OPTIMIZE_ACTION) {
        return optimizePriceLabel((context && context.pricing && context.pricing.optimize) || null)
    }
    if (action === RANK_CHECK_ACTION) {
        const price = rankCheckPrice(context)
        /* translators: 1: credits per batch of keywords, 2: keywords in a batch */
        return price ? sprintf( _n( '%1$d credit per %2$d keywords a day', '%1$d credits per %2$d keywords a day', price.credits, 'statute-seo' ), price.credits, price.per_keywords ) : ''
    }
    const cost = actionCost(context, action)
    if (cost === 0) return __( 'Free', 'statute-seo' )
    /* translators: %d: credits one run costs */
    return cost === null ? '' : sprintf( _n( '%d credit', '%d credits', cost, 'statute-seo' ), cost )
}

/**
 * Short offer of the free credits a new Statute Cloud account gets.
 *
 * Statute Cloud gives the free credits once, to a new account, so the
 * offer never promises them to every site that connects. Used by the AI
 * page Connect view and the Dashboard AI card.
 *
 * @since 1.0.0
 *
 * @param {Object} context Cloud context.
 * @returns {string} For example "100 free credits for new accounts", or empty when the number is unknown.
 */
export function newAccountCreditsLabel(context) {
    const credits = freeBonusCredits(context)
    /* translators: %d: free credits a new Statute Cloud account gets */
    return credits === null ? '' : sprintf( _n( '%d free credit for new accounts', '%d free credits for new accounts', credits, 'statute-seo' ), credits )
}

/**
 * The credit meter: balance, monthly allowance, share left, top-up credits and renewal date.
 *
 * When the cloud splits the balance and the plan has a monthly allowance,
 * the balance and share count only what is left of the allowance and the
 * top-up credits, which stay after the renewal, are reported apart.
 * Otherwise the balance is the total and `topUp` is null. The renewal date
 * is null without a monthly allowance or once it has passed, as the cloud
 * can still report the old date of a subscription that ended. The end date
 * is set while a cancelled subscription runs out its paid period, and null
 * once it has passed.
 *
 * @since 1.0.0
 *
 * @param {Object} context Cloud context.
 * @returns {{balance: number|null, allowance: number|null, percent: number|null, topUp: number|null, renewsAt: Date|null, endsAt: Date|null}} Unknown parts are null.
 */
export function creditMeter(context) {
    const total = context && typeof context.credit_balance === 'number' ? context.credit_balance : null
    const allowance = context && typeof context.credits_per_period === 'number' && context.credits_per_period > 0 ? context.credits_per_period : null
    const split = allowance !== null && typeof context.allowance_balance === 'number' && typeof context.top_up_balance === 'number'
    const balance = split ? context.allowance_balance : total
    const renews = futureDate(context && context.period_renews_at)

    return {
        balance,
        allowance,
        percent: balance !== null && allowance !== null ? Math.max(0, Math.min(100, Math.round((balance / allowance) * 100))) : null,
        topUp: split ? context.top_up_balance : null,
        renewsAt: allowance !== null ? renews : null,
        endsAt: futureDate(context && context.period_ends_at),
    }
}

/**
 * A date from the cloud context, when it is valid and still ahead.
 *
 * @since 1.0.0
 *
 * @param {*} value ISO 8601 date string.
 * @returns {Date|null} The date, or null when missing, invalid or past.
 */
function futureDate(value) {
    const date = typeof value === 'string' ? new Date(value) : null
    return date && date.getTime() > Date.now() ? date : null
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
 * Human label for a Statute Cloud plan slug (free, payg, starter, business, agency).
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
    if (plan === 'payg')     return __( 'Pay as you go', 'statute-seo' )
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
