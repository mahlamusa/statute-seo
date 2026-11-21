/**
 * Statute SEO - SEO column cells of the Licensio Knowledge Base Articles app.
 *
 * Renders the SEO Score, SEO Title, SEO Desc, SEO Details and Links cells
 * from the data PHP puts in each row's `extensions`. The score chip has the
 * markup of the Posts list chip (ScoreChipRenderer), so the chip styles the
 * drawer bundle prints apply. A chip the user may use opens the SEO drawer
 * for its article; the first cell rendered starts refreshing the saved row
 * after each drawer save. Row data is user content, so every value goes in
 * as text, never as markup.
 *
 * @since 1.0.0
 */
import { __, sprintf } from '@wordpress/i18n'
import { openSeoDrawer, refreshOnSave } from './drawerBridge'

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
 * A clickable button when the user may edit the article, otherwise a
 * read-only pill, as on the Posts list. The button does not carry the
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
 * Create the column handlers of the Articles app.
 *
 * The first render wires the drawer save refresh once, with the context
 * the app passes, and it stays wired for the page: it is not a cell
 * cleanup, so an unmounting cell never stops it.
 *
 * @since 1.0.0
 *
 * @param {Window} [target] Event target the drawer listens and dispatches on.
 * @returns {Object<string, {render: function}>} Handlers keyed by column key.
 */
export function articleColumns(target = window) {
    let wired = false

    /**
     * Wire the drawer save refresh the first time a cell renders.
     *
     * @param {Object} ctx The app context.
     * @returns {void}
     */
    const wire = (ctx) => {
        if (wired || !ctx || 'function' !== typeof ctx.refresh) return
        wired = true
        refreshOnSave(ctx, target)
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

    return {
        [COLUMN_KEYS.score]: {
            render(el, row, ctx) {
                wire(ctx)
                el.appendChild(scoreChip(row.id, cell(row, COLUMN_KEYS.score), target))
            },
        },
        [COLUMN_KEYS.title]: textColumn(COLUMN_KEYS.title),
        [COLUMN_KEYS.desc]: textColumn(COLUMN_KEYS.desc),
        [COLUMN_KEYS.details]: {
            render(el, row, ctx) {
                wire(ctx)
                const data = cell(row, COLUMN_KEYS.details)
                if (Array.isArray(data.lines)) {
                    el.appendChild(detailsBlock(data.lines))
                } else {
                    el.textContent = String(data.text ?? '')
                }
            },
        },
        [COLUMN_KEYS.links]: textColumn(COLUMN_KEYS.links),
    }
}
