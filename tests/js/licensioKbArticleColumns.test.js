/**
 * Tests for the SEO column cells of the Licensio Knowledge Base Articles app.
 *
 * @vitest-environment jsdom
 *
 * @since 1.0.0
 */
import { describe, expect, it, vi } from 'vitest'
import { COLUMN_KEYS, articleColumns, scoreChip } from '@/js/integrations/articleColumns'

/**
 * Build a row with SEO cell data.
 *
 * @param {Object} extensions Column key to cell data.
 * @param {number} [id] Row ID.
 * @returns {Object} The row.
 */
function row(extensions, id = 12) {
    return { id, extensions }
}

/**
 * Build an app context with a refresh spy.
 *
 * @returns {Object} The context.
 */
function context() {
    return { screen: 'articles', refresh: vi.fn(() => Promise.resolve()), clearSelection: vi.fn(), rest: {} }
}

/**
 * Render one column of a row into a fresh container.
 *
 * @param {Object} columns Column handlers.
 * @param {string} key Column key.
 * @param {Object} data The row.
 * @param {Object} ctx The app context.
 * @returns {HTMLElement} The container.
 */
function render(columns, key, data, ctx) {
    const el = document.createElement('div')
    columns[key].render(el, data, ctx)
    return el
}

const SCORED = { score: 72, label: 'Good', tone: 'red', soft: 'blue', can_edit: true, text: '72' }

describe('scoreChip', () => {
    it('matches the Posts list chip markup', () => {
        const chip = scoreChip(12, SCORED, new EventTarget())

        expect(chip.tagName).toBe('BUTTON')
        expect(chip.type).toBe('button')
        expect(chip.className).toBe('statute-seo-score-chip')
        expect(chip.style.background).toBe('blue')
        expect(chip.style.color).toBe('red')
        expect(Array.from(chip.children, (child) => child.className)).toEqual([
            'statute-seo-score-chip__ring',
            'statute-seo-score-chip__num',
            'statute-seo-score-chip__lbl',
        ])
        expect(chip.querySelector('.statute-seo-score-chip__ring svg').querySelectorAll('circle')).toHaveLength(2)
        expect(chip.querySelector('.statute-seo-score-chip__num').textContent).toBe('72')
        expect(chip.querySelector('.statute-seo-score-chip__lbl').textContent).toBe('Good')
        expect(chip.getAttribute('aria-label')).toBe('SEO score 72. Open SEO drawer.')
    })

    it('does not carry the drawer trigger class, so the drawer opens once', () => {
        expect(scoreChip(12, SCORED).classList.contains('statute-seo-trigger')).toBe(false)
    })

    it('opens the drawer for the article on click', () => {
        const target = new EventTarget()
        const seen = []
        target.addEventListener('statute-seo:open', (event) => seen.push(event.detail))

        scoreChip(12, SCORED, target).click()

        expect(seen).toEqual([{ id: 12, type: 'post' }])
    })

    it('is a read-only pill without a trigger when the user may not edit the article', () => {
        const target = new EventTarget()
        const open = vi.fn()
        target.addEventListener('statute-seo:open', open)

        const chip = scoreChip(12, { ...SCORED, can_edit: false }, target)
        chip.click()

        expect(chip.tagName).toBe('SPAN')
        expect(chip.hasAttribute('aria-label')).toBe(false)
        expect(open).not.toHaveBeenCalled()
    })

    it('shows a dash without a score', () => {
        const chip = scoreChip(12, { score: null, label: 'No data', can_edit: true })

        expect(chip.querySelector('.statute-seo-score-chip__num').textContent).toBe('—')
        expect(chip.getAttribute('aria-label')).toBe('Open SEO drawer.')
    })
})

describe('articleColumns', () => {
    it('renders the score chip into the cell', () => {
        const el = render(articleColumns(new EventTarget()), COLUMN_KEYS.score, row({ [COLUMN_KEYS.score]: SCORED }), context())

        expect(el.querySelector('button.statute-seo-score-chip')).not.toBeNull()
    })

    it('renders title, desc and links as text, never as markup', () => {
        const columns = articleColumns(new EventTarget())
        const data = row({
            [COLUMN_KEYS.title]: { text: '<b>Title</b>' },
            [COLUMN_KEYS.desc]: { text: 'A description…' },
            [COLUMN_KEYS.links]: { text: '3 internal, 1 external' },
        })
        const ctx = context()

        const title = render(columns, COLUMN_KEYS.title, data, ctx)
        expect(title.textContent).toBe('<b>Title</b>')
        expect(title.querySelector('b')).toBeNull()
        expect(render(columns, COLUMN_KEYS.desc, data, ctx).textContent).toBe('A description…')
        expect(render(columns, COLUMN_KEYS.links, data, ctx).textContent).toBe('3 internal, 1 external')
    })

    it('renders the details as lines', () => {
        const lines = ['72', 'Keyword: <i>kb</i>', 'Schema: Article']
        const el = render(articleColumns(new EventTarget()), COLUMN_KEYS.details, row({ [COLUMN_KEYS.details]: { lines, text: lines.join(' · ') } }), context())
        const block = el.querySelector('.statute-seo-list-details')

        expect(block.querySelectorAll('br')).toHaveLength(2)
        expect(block.querySelector('i')).toBeNull()
        expect(block.textContent).toBe('72Keyword: <i>kb</i>Schema: Article')
    })

    it('renders empty cells when the row has no SEO data', () => {
        const columns = articleColumns(new EventTarget())
        const ctx = context()

        expect(render(columns, COLUMN_KEYS.title, row(undefined), ctx).textContent).toBe('')
        expect(render(columns, COLUMN_KEYS.details, row({}), ctx).textContent).toBe('')
        expect(render(columns, COLUMN_KEYS.score, row({}), ctx).querySelector('span.statute-seo-score-chip')).not.toBeNull()
    })

    it('refreshes the saved row once after a drawer save, however many cells rendered', () => {
        const target = new EventTarget()
        const columns = articleColumns(target)
        const ctx = context()
        const data = row({ [COLUMN_KEYS.score]: SCORED, [COLUMN_KEYS.title]: { text: 'T' } })

        render(columns, COLUMN_KEYS.score, data, ctx)
        render(columns, COLUMN_KEYS.title, data, ctx)
        render(columns, COLUMN_KEYS.score, row({ [COLUMN_KEYS.score]: SCORED }, 13), ctx)
        target.dispatchEvent(new CustomEvent('statute-seo:saved', { detail: { id: 13, type: 'post' } }))

        expect(ctx.refresh).toHaveBeenCalledTimes(1)
        expect(ctx.refresh).toHaveBeenCalledWith([13])
    })

    it('does not refresh before any cell rendered', () => {
        const target = new EventTarget()
        articleColumns(target)

        expect(() => target.dispatchEvent(new CustomEvent('statute-seo:saved', { detail: { id: 13, type: 'post' } }))).not.toThrow()
    })
})
