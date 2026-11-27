/**
 * Tests for the lazy score hydration of the core Posts list.
 *
 * @vitest-environment jsdom
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it, vi } from 'vitest'

/**
 * A Posts list row of an unscored post, with its score chip placeholder and SEO Details cell.
 *
 * @param {number} id Post ID.
 * @returns {string} The row markup.
 */
function row(id) {
    return `<tr id="post-${id}">`
        + `<td><span class="statute-seo-page-score" data-id="${id}" data-type="post" data-needs-hydration="1"><span class="statute-seo-score-chip">—</span></span></td>`
        + `<td><div class="statute-seo-list-details"><span class="statute-seo-list-details__score" data-id="${id}">N/A</span><br>Keyword: Not Set<br>Schema: Article</div></td>`
        + '</tr>'
}

/**
 * Load the list table entry on a Posts list page whose lazy checks answer the summaries.
 *
 * @param {Object} summaries Post ID to summary.
 * @returns {Promise<void>}
 */
async function load(summaries) {
    document.body.innerHTML = `<table class="wp-list-table"><tbody>${row(5)}${row(6)}</tbody></table>`
    window.statuteSeoLazyChecks = { restUrl: '/wp-json/statute-seo/v1/', nonce: 'n' }
    window.fetch = vi.fn(() => Promise.resolve({ ok: true, json: () => Promise.resolve(summaries) }))
    vi.resetModules()
    await import('@/js/entries/list-table-scores')
    for (let i = 0; i < 10; i++) await Promise.resolve()
}

afterEach(() => {
    delete window.statuteSeoLazyChecks
    vi.restoreAllMocks()
})

describe('Posts list lazy score hydration', () => {
    it('writes the hydrated score into the SEO Details line, as the chip shows it', async () => {
        await load({
            5: { score: 56, label: 'Needs work', can_edit: true },
            6: { score: null, label: 'No data', can_edit: true },
        })

        expect(document.querySelector('[data-id="5"] .statute-seo-score-chip__num').textContent).toBe('56')
        expect(document.querySelector('.statute-seo-list-details__score[data-id="5"]').textContent).toBe('56')
        expect(document.querySelector('.statute-seo-list-details__score[data-id="6"]').textContent).toBe('N/A')
    })
})
