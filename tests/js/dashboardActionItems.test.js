/**
 * Tests for the Dashboard action items: which items show, their titles and their fix links.
 *
 * A title names the one affected post type by its label, and says "items"
 * when several types are affected, so it never calls articles or pages posts.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { actionItems } from '@/js/pages/dashboard/actionItems'

const types = ['post', 'page', 'licensio_article']

const listUrls = Object.fromEntries(types.map((type) => [type, {
  missing_focus_keyword: `/list/${type}/missing_focus_keyword`,
  missing_meta: `/list/${type}/missing_meta`,
  low_score: `/list/${type}/low_score`,
  not_optimised: `/list/${type}/not_optimised`,
}]))

const labels = {
  post: { singular: 'Post', plural: 'Posts' },
  page: { singular: 'Page', plural: 'Pages' },
  licensio_article: { singular: 'Article', plural: 'Articles' },
}

/**
 * The action items for a content health response.
 *
 * @since 1.0.0
 *
 * @param {Object} ch Content health response.
 * @returns {Array<Object>} The items.
 */
const build = (ch) => actionItems(ch, types, listUrls, labels)

describe('actionItems', () => {
  it('says items, not posts, when several post types are affected', () => {
    const items = build({
      total: 20,
      optimized: 10,
      noFocusKeyword: 10,
      missingMeta: 8,
      lowScore: 2,
      issuesByType: {
        missing_focus_keyword: { post: 3, page: 0, licensio_article: 7 },
        missing_meta: { post: 3, licensio_article: 5 },
        low_score: { post: 1, page: 1 },
        not_optimised: { post: 3, licensio_article: 7 },
      },
    })

    expect(items.map((item) => item.title)).toEqual([
      'Missing focus keyword on 10 items',
      'Missing meta description on 8 items',
      'Low SEO score (<40) on 2 items',
      '10 items have not been optimised',
    ])
    expect(items[1].links.map((link) => [link.count, link.label, link.url])).toEqual([
      [3, 'Posts', '/list/post/missing_meta'],
      [5, 'Articles', '/list/licensio_article/missing_meta'],
    ])
    items.forEach((item) => expect(item.links.reduce((sum, link) => sum + link.count, 0)).toBe(item.count))
  })

  it('names the one affected post type, singular for one match and plural otherwise', () => {
    const items = build({
      total: 6,
      optimized: 5,
      noFocusKeyword: 4,
      missingMeta: 1,
      lowScore: 0,
      issuesByType: {
        missing_focus_keyword: { post: 0, licensio_article: 4 },
        missing_meta: { page: 1 },
        low_score: {},
        not_optimised: { post: 1 },
      },
    })

    expect(items.map((item) => [item.filter, item.title])).toEqual([
      ['missing_focus_keyword', 'Missing focus keyword on 4 Articles'],
      ['missing_meta', 'Missing meta description on 1 Page'],
      ['not_optimised', '1 Post has not been optimised'],
    ])
    expect(items.map((item) => item.links.length)).toEqual([1, 1, 1])
  })

  it('leaves out items without matches and says items before the breakdown loads', () => {
    const items = build({ total: 3, optimized: 3, noFocusKeyword: 0, missingMeta: 2, lowScore: 0 })

    expect(items).toHaveLength(1)
    expect(items[0].title).toBe('Missing meta description on 2 items')
    expect(items[0].links).toEqual([])
  })
})
