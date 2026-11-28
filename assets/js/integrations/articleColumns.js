/**
 * Statute SEO - SEO column cells of the Licensio Knowledge Base Articles app.
 *
 * Renders the SEO Score, SEO Title, SEO Desc, SEO Details and Links cells
 * from the data PHP puts in each row's `extensions`. The score chip has the
 * markup of the Posts list chip (ScoreChipRenderer), so the chip styles the
 * drawer bundle prints apply. A chip the user may use opens the SEO drawer
 * for its article; the first cell rendered starts refreshing the saved row
 * after each drawer save. Articles without a stored score get it from the
 * lazy checks endpoint the Posts list uses, in one request per render
 * cycle, and the SEO Details score line gets the same answer as the chip.
 * An article with no meta description of its own shows Missing above the
 * fallback its page prints, as on the Posts list. Row data is user content,
 * so every value goes in as text, never as markup.
 *
 * @since 1.0.0
 */
import { __, sprintf } from '@wordpress/i18n'
import { scoreBand } from '../lib/scoreBands'
import { SCREEN_TYPES, openSeoDrawer, refreshOnSave } from './drawerBridge'
import { rememberContext } from './articleBulkBanner'

/**
 * Column keys, as PHP declares them.
 *
 * @since 1.0.0
 */
export const COLUMN_KEYS = Object.freeze({
    score: 'statute-seo/score',
    title: 'statute-seo/title',
    desc: 'statute-seo/desc',
    details: 'statute-seo/details',
    links: 'statute-seo/links',
})

const SVG_NS = 'http://www.w3.org/2000/svg'

/**
 * Most articles one lazy checks request scores; the endpoint drops the rest.
 *
 * @since 1.0.0
 */
export const HYDRATE_BATCH = 40

/**
 * Build an element with a class and optional text.
 *
 * @since 1.0.0
 *
 * @param {string} tag Tag name.
 * @param {string} className Class name.
 * @param {string} [text] Text content.
 * @returns {HTMLElement} The element.
 */
function element(tag, className, text) {
    const node = document.createElement(tag)
    node.className = className
    if (undefined !== text) node.textContent = text
    return node
}

/**
 * Build an SVG circle of the score ring.
 *
 * @since 1.0.0
 *
 * @param {Object<string, string|number>} attrs Attributes.
 * @returns {SVGCircleElement} The circle.
 */
function circle(attrs) {
    const node = document.createElementNS(SVG_NS, 'circle')
    for (const [name, value] of Object.entries(attrs)) node.setAttribute(name, String(value))
    return node
}

/**
 * Build the mini progress ring of the chip, as ScoreChipRenderer draws it.
 *
 * @since 1.0.0
 *
 * @param {number|null} score 0-100 score, or null for no data.
 * @returns {SVGSVGElement} The ring.
 */
export function scoreRing(score) {
    const dim = 16
    const stroke = 2.5
    const radius = (dim - stroke) / 2
    const circ = 2 * Math.PI * radius
    const value = null === score || undefined === score ? 0 : Math.max(0, Math.min(100, Number(score)))
    const center = dim / 2
    const svg = document.createElementNS(SVG_NS, 'svg')
    svg.setAttribute('width', String(dim))
    svg.setAttribute('height', String(dim))
    svg.setAttribute('aria-hidden', 'true')
    const shared = { cx: center, cy: center, r: radius, stroke: 'currentColor', 'stroke-width': stroke, fill: 'none' }
    svg.appendChild(circle({ ...shared, 'stroke-opacity': '0.18' }))
    svg.appendChild(circle({
        ...shared,
        'stroke-linecap': 'round',
        'stroke-dasharray': circ,
        'stroke-dashoffset': circ * (1 - value / 100),
        transform: `rotate(-90 ${center} ${center})`,
    }))
    return svg
}

/**
 * Build the score chip of an article.
 *
 * A clickable button when the user may open the SEO drawer for the
 * article (the cell's `can_edit`), otherwise a read-only pill, as on the Posts list. The button does not carry the
 * drawer's `.statute-seo-trigger` class, whose own click listener would
 * open the drawer a second time.
 *
 * @since 1.0.0
 *
 * @param {number} id Article ID.
 * @param {Object} data The score cell data: `score`, `label`, `tone`, `soft`, `can_edit`.
 * @param {Window} [target] Event target the drawer listens on.
 * @returns {HTMLElement} The chip.
 */
export function scoreChip(id, data, target = window) {
    const score = Number.isInteger(data.score) ? data.score : null
    const chip = element(data.can_edit ? 'button' : 'span', 'statute-seo-score-chip')
    chip.style.background = data.soft || ''
    chip.style.color = data.tone || ''
    chip.style.borderColor = data.tone ? `color-mix(in oklab, ${data.tone} 28%, transparent)` : ''

    const ring = element('span', 'statute-seo-score-chip__ring')
    ring.appendChild(scoreRing(score))
    chip.appendChild(ring)
    chip.appendChild(element('span', 'statute-seo-score-chip__num', null === score ? '—' : String(score)))
    chip.appendChild(element('span', 'statute-seo-score-chip__lbl', data.label || ''))

    if (data.can_edit) {
        chip.type = 'button'
        chip.setAttribute('aria-label', null === score
            ? __('Open SEO drawer.', 'statute-seo')
            /* translators: %d: SEO score 0-100. */
            : sprintf(__('SEO score %d. Open SEO drawer.', 'statute-seo'), score))
        chip.addEventListener('click', (event) => {
            event.preventDefault()
            event.stopPropagation()
            openSeoDrawer(id, 'post', target)
        })
    }

    return chip
}

/**
 * Build the SEO Details lines: score, focus keyword and schema type.
 *
 * @since 1.0.0
 *
 * @param {string[]} lines The lines.
 * @returns {HTMLElement} The details block.
 */
export function detailsBlock(lines) {
    const block = element('div', 'statute-seo-list-details')
    lines.forEach((line, index) => {
        if (index > 0) block.appendChild(document.createElement('br'))
        block.appendChild(document.createTextNode(String(line)))
    })
    return block
}

/**
 * Build the SEO Title or SEO Desc of an article with no value of its own.
 *
 * The Missing line, then the fallback line when the page prints one, styled
 * as the Posts list styles them.
 *
 * @since 1.0.0
 *
 * @param {string[]} lines The Missing line and the optional fallback line.
 * @returns {DocumentFragment} The cell content.
 */
export function missingValue(lines) {
    const fragment = document.createDocumentFragment()
    fragment.appendChild(element('span', 'statute-seo-list-missing', String(lines[0] ?? '')))
    if (undefined !== lines[1]) {
        fragment.appendChild(document.createElement('br'))
        fragment.appendChild(element('span', 'statute-seo-list-fallback', String(lines[1])))
    }
    return fragment
}

/**
 * The SEO Details lines with a score in the first line.
 *
 * @since 1.0.0
 *
 * @param {string[]} lines The lines PHP sent.
 * @param {number|null|undefined} score A hydrated score, or none.
 * @returns {string[]} The lines, with the score in front when there is one.
 */
function detailsWithScore(lines, score) {
    return Number.isInteger(score) ? [String(score), ...lines.slice(1)] : lines
}

/**
 * The score cell data of a lazy checks summary.
 *
 * @since 1.0.0
 *
 * @param {Object} summary The summary: `score`, `label`, `can_edit`.
 * @returns {Object} The score cell data, with the band colours.
 */
function summaryCell(summary) {
    const band = scoreBand(summary.score)

    return { ...band, score: summary.score, label: summary.label || band.label, can_edit: Boolean(summary.can_edit) }
}

/**
 * Ask the lazy checks endpoint for the score summaries of some articles.
 *
 * Uses the REST URL and nonce the SEO drawer, which loads with the
 * Articles app, is given.
 *
 * @since 1.0.0
 *
 * @param {number[]} ids Article IDs.
 * @returns {Promise<Object<string, Object>>} Article ID to summary.
 */
async function fetchSummaries(ids) {
    const config = window.statuteSeoDrawer || {}
    if (!config.restUrl) throw new Error('Missing statuteSeoDrawer.restUrl')

    const response = await fetch(`${config.restUrl}checks/page`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': config.nonce || '' },
        body: JSON.stringify({ post_ids: ids }),
    })
    if (!response.ok) throw new Error(`Lazy check request failed with HTTP ${response.status}`)

    return response.json()
}

/**
 * Create the column handlers of the Articles app.
 *
 * Each render wires the drawer save refresh with the context the app
 * passes; refreshOnSave keeps one listener per screen, so a save refreshes
 * the row once. The context also goes to the bulk progress banner, which
 * refreshes the rows a bulk run changed. It stays wired for the page: it is not a cell cleanup, so
 * an unmounting cell never stops it.
 *
 * A score cell without a score is filled in from the lazy checks endpoint,
 * as on the Posts list, and so is the score line of an SEO Details cell
 * without a score, whether or not the score column is shown: the cells
 * rendered in one cycle go in one request (chunked at HYDRATE_BATCH). Each article is asked for once per page, and
 * the answer is reused when its row renders again, so a score that stays
 * empty or a refused request never asks again. A drawer save drops the
 * saved article's answer before its row refreshes, so the refreshed row
 * asks for a fresh score. A cell torn down before the answer comes is left
 * alone.
 *
 * @since 1.0.0
 *
 * @param {Window} [target] Event target the drawer listens and dispatches on.
 * @returns {Object<string, {render: function}>} Handlers keyed by column key.
 */
export function articleColumns(target = window) {
    const waiting = new Map()
    const answers = new Map()
    let queued = []

    // Listens before any render wires the row refresh, so it runs first.
    target.addEventListener('statute-seo:saved', (event) => {
        const detail = event.detail || {}
        if (SCREEN_TYPES.articles === detail.type) answers.delete(parseInt(detail.id, 10))
    })

    /**
     * Wire the drawer save refresh, every render sharing one listener, and the bulk banner's row refresh.
     *
     * @param {Object} ctx The app context.
     * @returns {void}
     */
    const wire = (ctx) => {
        if (!ctx || 'function' !== typeof ctx.refresh) return
        refreshOnSave(ctx, target)
        rememberContext(ctx)
    }

    /**
     * The cell data of a column for a row.
     *
     * @param {Object} row The row.
     * @param {string} key The column key.
     * @returns {Object} The data, empty when missing.
     */
    const cell = (row, key) => (row && row.extensions && row.extensions[key]) || {}

    /**
     * Ask for the queued articles' summaries and fill their waiting cells.
     *
     * @returns {Promise<void>}
     */
    const hydrate = async () => {
        const ids = queued
        queued = []

        for (let i = 0; i < ids.length; i += HYDRATE_BATCH) {
            const batch = ids.slice(i, i + HYDRATE_BATCH)
            let summaries = {}
            try {
                summaries = (await fetchSummaries(batch)) || {}
            } catch (error) {
                console.warn('[statute-seo] lazy score hydration failed', error)
            }

            batch.forEach((id) => {
                const summary = summaries[id] || null
                answers.set(id, summary)
                const fills = waiting.get(id) || new Set()
                waiting.delete(id)
                if (summary) fills.forEach((fill) => fill(summary))
            })
        }
    }

    /**
     * Wait for an article's score, asking for it in this cycle's request.
     *
     * @param {number} id Article ID.
     * @param {function(Object): void} fill Fills the cell from the summary.
     * @returns {function} Stops waiting.
     */
    const awaitScore = (id, fill) => {
        if (!waiting.has(id)) {
            waiting.set(id, new Set())
            queued.push(id)
            if (1 === queued.length) Promise.resolve().then(hydrate)
        }
        waiting.get(id).add(fill)

        return () => waiting.get(id)?.delete(fill)
    }

    /**
     * A handler that shows the cell's text.
     *
     * @param {string} key The column key.
     * @returns {{render: function}} The handler.
     */
    const textColumn = (key) => ({
        render(el, row, ctx) {
            wire(ctx)
            el.textContent = String(cell(row, key).text ?? '')
        },
    })

    /**
     * A handler that shows the cell's text, or Missing above the fallback when the article has no value of its own.
     *
     * @param {string} key The column key.
     * @returns {{render: function}} The handler.
     */
    const missingAwareColumn = (key) => ({
        render(el, row, ctx) {
            wire(ctx)
            const data = cell(row, key)
            if (data.missing && Array.isArray(data.lines)) {
                el.appendChild(missingValue(data.lines))
            } else {
                el.textContent = String(data.text ?? '')
            }
        },
    })

    return {
        [COLUMN_KEYS.score]: {
            render(el, row, ctx) {
                wire(ctx)
                const data = cell(row, COLUMN_KEYS.score)
                if (Number.isInteger(data.score)) {
                    el.appendChild(scoreChip(row.id, data, target))
                    return undefined
                }

                const answer = answers.get(row.id)
                el.appendChild(scoreChip(row.id, answer ? summaryCell(answer) : data, target))

                return answers.has(row.id)
                    ? undefined
                    : awaitScore(row.id, (summary) => el.replaceChildren(scoreChip(row.id, summaryCell(summary), target)))
            },
        },
        [COLUMN_KEYS.title]: missingAwareColumn(COLUMN_KEYS.title),
        [COLUMN_KEYS.desc]: missingAwareColumn(COLUMN_KEYS.desc),
        [COLUMN_KEYS.details]: {
            render(el, row, ctx) {
                wire(ctx)
                const data = cell(row, COLUMN_KEYS.details)
                if (!Array.isArray(data.lines)) {
                    el.textContent = String(data.text ?? '')
                    return undefined
                }
                if (Number.isInteger(data.score)) {
                    el.appendChild(detailsBlock(data.lines))
                    return undefined
                }

                const answer = answers.get(row.id)
                el.appendChild(detailsBlock(detailsWithScore(data.lines, answer && answer.score)))

                return answers.has(row.id)
                    ? undefined
                    : awaitScore(row.id, (summary) => el.replaceChildren(detailsBlock(detailsWithScore(data.lines, summary.score))))
            },
        },
        [COLUMN_KEYS.links]: textColumn(COLUMN_KEYS.links),
    }
}
