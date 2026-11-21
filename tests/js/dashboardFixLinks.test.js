/**
 * Tests for the Dashboard action item fix links.
 *
 * An action item counts its matches over every tracked post type. When one
 * type has matches, the item keeps its single Fix button; when several do,
 * it shows one Fix link per type with that type's count and label, so each
 * number equals the list its link opens.
 *
 * @since 1.0.0
 */
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { describe, expect, it } from 'vitest'
import { fixLinks } from '@/js/pages/dashboard/fixLinks'
import ActionItem from '@/js/pages/dashboard/ActionItem.vue'

const types = ['post', 'page', 'licensio_article']

const listUrls = {
  post: { missing_meta: '/wp-admin/edit.php?post_type=post&post_status=publish&seo_filter=missing_meta' },
  page: { missing_meta: '/wp-admin/edit.php?post_type=page&post_status=publish&seo_filter=missing_meta' },
  licensio_article: { missing_meta: '/wp-admin/edit.php?post_type=licensio_article&post_status=publish&seo_filter=missing_meta' },
}

const labels = {
  post: { singular: 'Post', plural: 'Posts' },
  page: { singular: 'Page', plural: 'Pages' },
  licensio_article: { singular: 'Article', plural: 'Articles' },
}

const item = { sev: 'warn', icon: 'warn', title: 'Missing meta description on 8 items', desc: 'Desc', count: 8, pill: 'gold' }

/**
 * Render an action item to an HTML string.
 *
 * @since 1.0.0
 *
 * @param {Array<Object>} links Fix links of the item.
 * @returns {Promise<string>} Rendered markup.
 */
function render(links) {
  return renderToString(createSSRApp(ActionItem, { item: { ...item, links } }))
}

/**
 * The href of every link in rendered markup, in order.
 *
 * @since 1.0.0
 *
 * @param {string} html Rendered markup.
 * @returns {string[]} The hrefs, with HTML entities decoded.
 */
function hrefs(html) {
  return [...html.matchAll(/href="([^"]*)"/g)].map(([, href]) => href.replaceAll('&amp;', '&'))
}

describe('fixLinks', () => {
  it('gives each type with matches its own list, count and plural label, in tracked order', () => {
    expect(fixLinks('missing_meta', types, listUrls, { post: 3, page: 0, licensio_article: 5 }, labels)).toEqual([
      { type: 'post', count: 3, label: 'Posts', url: listUrls.post.missing_meta },
      { type: 'licensio_article', count: 5, label: 'Articles', url: listUrls.licensio_article.missing_meta },
    ])
  })

  it('uses the singular label for one match', () => {
    expect(fixLinks('missing_meta', types, listUrls, { page: 1 }, labels)).toEqual([
      { type: 'page', count: 1, label: 'Page', url: listUrls.page.missing_meta },
    ])
  })

  it('is empty before the breakdown loads', () => {
    expect(fixLinks('missing_meta', types, listUrls, undefined, labels)).toEqual([])
  })

  it('falls back to the type slug without a label and to an empty URL without one', () => {
    expect(fixLinks('low_score', ['post'], listUrls, { post: 2 }, {})).toEqual([
      { type: 'post', count: 2, label: 'post', url: '' },
    ])
  })
})

describe('ActionItem', () => {
  it('keeps one Fix button on the single affected type list', async () => {
    const links = fixLinks('missing_meta', types, listUrls, { post: 8 }, labels)
    const html = await render(links)

    expect(html).not.toContain('issue__split')
    expect(html).toContain('>8<')
    expect(hrefs(html)).toEqual([listUrls.post.missing_meta])
    expect(html).toMatch(/>\s*Fix\s*<svg/)
    expect(html).toContain('aria-label="Fix 8 Posts"')
  })

  it('shows one Fix link per affected type, each with its count and label, summing to the total', async () => {
    const breakdown = { post: 3, page: 0, licensio_article: 5 }
    const links = fixLinks('missing_meta', types, listUrls, breakdown, labels)
    const html = await render(links)

    expect(html).toContain('<ul class="issue__split" aria-label="Fix by post type">')
    expect(html).toContain('>8<')
    expect(hrefs(html)).toEqual([listUrls.post.missing_meta, listUrls.licensio_article.missing_meta])
    expect(html).toContain('Fix 3 Posts')
    expect(html).toContain('Fix 5 Articles')
    expect(html).not.toContain('Pages')
    expect(html).not.toMatch(/<a[^>]*aria-label/)
    expect(links.reduce((sum, link) => sum + link.count, 0)).toBe(item.count)
    links.forEach((link) => expect(link.count).toBe(breakdown[link.type]))
  })
})
