/**
 * Tests for the SEO column cells of the Licensio Knowledge Base Articles app.
 *
 * @vitest-environment jsdom
 *
 * @since 1.0.0
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { COLUMN_KEYS, HYDRATE_BATCH, articleColumns, missingValue, scoreChip } from '@/js/integrations/articleColumns'
import { EDIT_ACTION_KEY, articleRowActions } from '@/js/integrations/articleRowAction'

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
        const el = render(articleColumns(new EventTarget()), COLUMN_KEYS.details, row({ [COLUMN_KEYS.details]: { lines, score: 72, text: lines.join(' · ') } }), context())
        const block = el.querySelector('.statute-seo-list-details')

        expect(block.querySelectorAll('br')).toHaveLength(2)
        expect(block.querySelector('i')).toBeNull()
        expect(block.textContent).toBe('72Keyword: <i>kb</i>Schema: Article')
    })

    it('shows Missing above the fallback for an article with no meta description, as the Posts list does', () => {
        const el = render(articleColumns(new EventTarget()), COLUMN_KEYS.desc, row({
            [COLUMN_KEYS.desc]: { text: 'Missing · Fallback: <b>Coming soon.</b>', missing: true, lines: ['Missing', 'Fallback: <b>Coming soon.</b>'] },
        }), context())

        expect(el.querySelector('.statute-seo-list-missing').textContent).toBe('Missing')
        expect(el.querySelector('.statute-seo-list-fallback').textContent).toBe('Fallback: <b>Coming soon.</b>')
        expect(el.querySelector('b')).toBeNull()
    })

    it('shows Missing above the fallback for an article with no SEO title, as the Posts list does', () => {
        const el = render(articleColumns(new EventTarget()), COLUMN_KEYS.title, row({
            [COLUMN_KEYS.title]: { text: 'Missing · Fallback: <b>Guide</b> - Site', missing: true, lines: ['Missing', 'Fallback: <b>Guide</b> - Site'] },
        }), context())

        expect(el.querySelector('.statute-seo-list-missing').textContent).toBe('Missing')
        expect(el.querySelector('.statute-seo-list-fallback').textContent).toBe('Fallback: <b>Guide</b> - Site')
        expect(el.querySelector('b')).toBeNull()
    })

    it('shows only Missing when the page prints no fallback', () => {
        const fragment = missingValue(['Missing'])

        expect(fragment.childNodes).toHaveLength(1)
        expect(fragment.textContent).toBe('Missing')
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

    it('shares one save listener with the Edit SEO row action', () => {
        const target = new EventTarget()
        const ctx = context()

        render(articleColumns(target), COLUMN_KEYS.title, row({ [COLUMN_KEYS.title]: { text: 'T' } }), ctx)
        articleRowActions(target)[EDIT_ACTION_KEY].run({ id: 12, edit_url: 'https://example.test/edit' }, ctx)
        target.dispatchEvent(new CustomEvent('statute-seo:saved', { detail: { id: 12, type: 'post' } }))

        expect(ctx.refresh).toHaveBeenCalledTimes(1)
        expect(ctx.refresh).toHaveBeenCalledWith([12])
    })

    it('does not refresh before any cell rendered', () => {
        const target = new EventTarget()
        articleColumns(target)

        expect(() => target.dispatchEvent(new CustomEvent('statute-seo:saved', { detail: { id: 13, type: 'post' } }))).not.toThrow()
    })
})

describe('articleColumns score hydration', () => {
    const UNSCORED = { score: null, label: 'No data', tone: 'grey', soft: 'white', can_edit: true, text: '—' }
    let fetchMock

    /**
     * Answer every lazy checks request with a summary per asked ID.
     *
     * @param {function(number): Object} summary Summary of an ID.
     * @returns {void}
     */
    function answer(summary) {
        fetchMock.mockImplementation(async (url, init) => ({
            ok: true,
            json: async () => Object.fromEntries(JSON.parse(init.body).post_ids.map((id) => [id, summary(id)])),
        }))
    }

    /**
     * Let queued microtasks and the mocked request settle.
     *
     * @returns {Promise<void>}
     */
    const settle = () => new Promise((resolve) => setTimeout(resolve, 0))

    /**
     * Render an unscored score cell.
     *
     * @param {Object} columns Column handlers.
     * @param {number} id Row ID.
     * @param {Object} [data] Score cell data.
     * @returns {{el: HTMLElement, cleanup: function|undefined}} The cell and its cleanup.
     */
    function scoreCell(columns, id, data = UNSCORED) {
        const el = document.createElement('div')
        const cleanup = columns[COLUMN_KEYS.score].render(el, row({ [COLUMN_KEYS.score]: data }, id), context())
        return { el, cleanup }
    }

    beforeEach(() => {
        window.statuteSeoDrawer = { restUrl: 'https://example.test/wp-json/statute-seo/v1/', nonce: 'n0nce' }
        fetchMock = vi.fn()
        vi.stubGlobal('fetch', fetchMock)
        vi.spyOn(console, 'warn').mockImplementation(() => {})
    })

    afterEach(() => {
        delete window.statuteSeoDrawer
        vi.unstubAllGlobals()
        vi.restoreAllMocks()
    })

    it('asks for every unscored cell of a render cycle in one request and fills the chips', async () => {
        answer((id) => ({ score: id, label: 'Critical', can_edit: true }))
        const columns = articleColumns(new EventTarget())

        const first = scoreCell(columns, 21)
        const second = scoreCell(columns, 22)
        scoreCell(columns, 23, SCORED)
        await settle()

        expect(fetchMock).toHaveBeenCalledTimes(1)
        const [url, init] = fetchMock.mock.calls[0]
        expect(url).toBe('https://example.test/wp-json/statute-seo/v1/checks/page')
        expect(init.method).toBe('POST')
        expect(init.headers['X-WP-Nonce']).toBe('n0nce')
        expect(JSON.parse(init.body)).toEqual({ post_ids: [21, 22] })
        expect(first.el.querySelector('.statute-seo-score-chip__num').textContent).toBe('21')
        expect(first.el.querySelector('.statute-seo-score-chip__lbl').textContent).toBe('Critical')
        expect(first.el.querySelectorAll('.statute-seo-score-chip')).toHaveLength(1)
        expect(second.el.querySelector('button.statute-seo-score-chip').getAttribute('aria-label')).toBe('SEO score 22. Open SEO drawer.')
    })

    it('fills a read-only chip when the summary says the user may not open the drawer', async () => {
        answer(() => ({ score: 64, label: 'Needs work', can_edit: false }))
        const columns = articleColumns(new EventTarget())

        const cell = scoreCell(columns, 21)
        await settle()

        expect(cell.el.querySelector('button')).toBeNull()
        expect(cell.el.querySelector('span.statute-seo-score-chip .statute-seo-score-chip__num').textContent).toBe('64')
    })

    it('colours the filled chip by its score band', async () => {
        answer(() => ({ score: 95, label: 'Excellent', can_edit: true }))
        const columns = articleColumns(new EventTarget())

        const cell = scoreCell(columns, 21)
        await settle()

        expect(cell.el.querySelector('.statute-seo-score-chip').style.color).toBe('var(--green, #1f8a5b)')
    })

    it('does not ask again when the row renders again, and reuses the answer', async () => {
        answer(() => ({ score: 64, label: 'Needs work', can_edit: true }))
        const columns = articleColumns(new EventTarget())

        scoreCell(columns, 21)
        await settle()
        const again = scoreCell(columns, 21)
        await settle()

        expect(fetchMock).toHaveBeenCalledTimes(1)
        expect(again.cleanup).toBeUndefined()
        expect(again.el.querySelector('.statute-seo-score-chip__num').textContent).toBe('64')
    })

    it('keeps a read-only chip read-only', async () => {
        answer(() => ({ score: 64, label: 'Needs work', can_edit: false }))
        const columns = articleColumns(new EventTarget())

        const cell = scoreCell(columns, 21, { ...UNSCORED, can_edit: false })
        await settle()

        expect(cell.el.querySelector('button')).toBeNull()
        expect(cell.el.querySelector('span.statute-seo-score-chip .statute-seo-score-chip__num').textContent).toBe('64')
    })

    it('asks for a fresh answer when the row refreshes after a drawer save', async () => {
        answer(() => ({ score: 40, label: 'Needs work', can_edit: true }))
        const target = new EventTarget()
        const columns = articleColumns(target)
        const ctx = context()
        const render = () => {
            const el = document.createElement('div')
            columns[COLUMN_KEYS.score].render(el, row({ [COLUMN_KEYS.score]: UNSCORED }, 21), ctx)
            return el
        }
        ctx.refresh = vi.fn(() => {
            render()
            return Promise.resolve()
        })

        render()
        await settle()
        answer(() => ({ score: 88, label: 'Good', can_edit: true }))
        target.dispatchEvent(new CustomEvent('statute-seo:saved', { detail: { id: 21, type: 'post' } }))
        await settle()
        const again = render()

        expect(ctx.refresh).toHaveBeenCalledWith([21])
        expect(fetchMock).toHaveBeenCalledTimes(2)
        expect(again.querySelector('.statute-seo-score-chip__num').textContent).toBe('88')
    })

    it('keeps the answer after a save of a term with the same ID', async () => {
        answer(() => ({ score: 40, label: 'Needs work', can_edit: true }))
        const target = new EventTarget()
        const columns = articleColumns(target)

        scoreCell(columns, 21)
        await settle()
        target.dispatchEvent(new CustomEvent('statute-seo:saved', { detail: { id: 21, type: 'term' } }))
        scoreCell(columns, 21)
        await settle()

        expect(fetchMock).toHaveBeenCalledTimes(1)
    })

    it('leaves the chip as it was when the request fails, and does not retry', async () => {
        fetchMock.mockResolvedValue({ ok: false, status: 403, json: async () => ({}) })
        const columns = articleColumns(new EventTarget())

        const cell = scoreCell(columns, 21)
        await settle()
        scoreCell(columns, 21)
        await settle()

        expect(fetchMock).toHaveBeenCalledTimes(1)
        expect(cell.el.querySelector('.statute-seo-score-chip__num').textContent).toBe('—')
        expect(console.warn).toHaveBeenCalled()
    })

    it('fills the articles in the answer and leaves out the ones the user may not edit', async () => {
        fetchMock.mockResolvedValue({ ok: true, json: async () => ({ 21: { score: 64, label: 'Needs work', can_edit: true } }) })
        const columns = articleColumns(new EventTarget())

        const allowed = scoreCell(columns, 21)
        const forbidden = scoreCell(columns, 22)
        await settle()
        scoreCell(columns, 22)
        await settle()

        expect(fetchMock).toHaveBeenCalledTimes(1)
        expect(allowed.el.querySelector('.statute-seo-score-chip__num').textContent).toBe('64')
        expect(forbidden.el.querySelector('.statute-seo-score-chip__num').textContent).toBe('—')
    })

    it('keeps every chip as it was when no article in the request is editable', async () => {
        fetchMock.mockResolvedValue({ ok: true, json: async () => [] })
        const columns = articleColumns(new EventTarget())

        const cell = scoreCell(columns, 21)
        await settle()

        expect(cell.el.querySelector('.statute-seo-score-chip__num').textContent).toBe('—')
        expect(console.warn).not.toHaveBeenCalled()
    })

    it('does not fill a cell torn down before the answer', async () => {
        answer(() => ({ score: 64, label: 'Needs work', can_edit: true }))
        const columns = articleColumns(new EventTarget())

        const cell = scoreCell(columns, 21)
        cell.cleanup()
        await settle()

        expect(cell.el.querySelector('.statute-seo-score-chip__num').textContent).toBe('—')
    })

    it('splits more articles than one request scores into several requests', async () => {
        answer((id) => ({ score: 50, label: 'Needs work', can_edit: true, id }))
        const columns = articleColumns(new EventTarget())

        for (let id = 1; id <= HYDRATE_BATCH + 5; id++) scoreCell(columns, id)
        await settle()
        await settle()

        expect(fetchMock).toHaveBeenCalledTimes(2)
        expect(JSON.parse(fetchMock.mock.calls[0][1].body).post_ids).toHaveLength(HYDRATE_BATCH)
        expect(JSON.parse(fetchMock.mock.calls[1][1].body).post_ids).toHaveLength(5)
    })

    /**
     * Render an SEO Details cell without a score.
     *
     * @param {Object} columns Column handlers.
     * @param {number} id Row ID.
     * @returns {{el: HTMLElement, cleanup: function|undefined}} The cell and its cleanup.
     */
    function detailsCell(columns, id) {
        const el = document.createElement('div')
        const lines = ['N/A', 'Keyword: Not Set', 'Schema: TechArticle']
        const cleanup = columns[COLUMN_KEYS.details].render(el, row({ [COLUMN_KEYS.details]: { lines, score: null, text: lines.join(' · ') } }, id), context())
        return { el, cleanup }
    }

    it('fills the SEO Details score line from the same answer as the chip, in the same request', async () => {
        answer(() => ({ score: 56, label: 'Needs work', can_edit: true }))
        const columns = articleColumns(new EventTarget())

        const chip = scoreCell(columns, 21)
        const details = detailsCell(columns, 21)
        await settle()

        expect(fetchMock).toHaveBeenCalledTimes(1)
        expect(JSON.parse(fetchMock.mock.calls[0][1].body)).toEqual({ post_ids: [21] })
        expect(chip.el.querySelector('.statute-seo-score-chip__num').textContent).toBe('56')
        expect(details.el.querySelector('.statute-seo-list-details').textContent).toBe('56Keyword: Not SetSchema: TechArticle')
    })

    it('fills the SEO Details score line when the score column is hidden, and reuses the answer', async () => {
        answer(() => ({ score: 56, label: 'Needs work', can_edit: true }))
        const columns = articleColumns(new EventTarget())

        const details = detailsCell(columns, 21)
        await settle()
        const again = detailsCell(columns, 21)

        expect(fetchMock).toHaveBeenCalledTimes(1)
        expect(details.el.textContent).toBe('56Keyword: Not SetSchema: TechArticle')
        expect(again.cleanup).toBeUndefined()
        expect(again.el.textContent).toBe('56Keyword: Not SetSchema: TechArticle')
    })

    it('keeps N/A in the SEO Details when the answer has no score', async () => {
        answer(() => ({ score: null, label: 'No data', can_edit: true }))
        const columns = articleColumns(new EventTarget())

        const details = detailsCell(columns, 21)
        await settle()

        expect(details.el.textContent).toBe('N/AKeyword: Not SetSchema: TechArticle')
    })

    it('does nothing without the drawer REST settings', async () => {
        delete window.statuteSeoDrawer
        const columns = articleColumns(new EventTarget())

        scoreCell(columns, 21)
        await settle()

        expect(fetchMock).not.toHaveBeenCalled()
    })
})
