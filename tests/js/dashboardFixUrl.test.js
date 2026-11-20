/**
 * Tests for the Dashboard Fix button target.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { fixUrl } from '@/js/pages/dashboard/fixUrl'

const listUrls = {
  post: { missing_meta: '/wp-admin/edit.php?post_type=post&seo_filter=missing_meta' },
  licensio_article: { missing_meta: '/wp-admin/edit.php?post_type=licensio_article&action=statute_seo_filter&filter_action=1&seo_filter=missing_meta' },
}

describe('fixUrl', () => {
  it('uses the server URL of the type with the most matches', () => {
    expect(fixUrl('missing_meta', ['post', 'licensio_article'], listUrls, { post: 2, licensio_article: 5 }))
      .toBe(listUrls.licensio_article.missing_meta)
  })

  it('falls back to the first tracked type before the breakdown loads', () => {
    expect(fixUrl('missing_meta', ['post', 'licensio_article'], listUrls, undefined))
      .toBe(listUrls.post.missing_meta)
  })

  it('keeps the first tracked type on a tie', () => {
    expect(fixUrl('missing_meta', ['licensio_article', 'post'], listUrls, { post: 3, licensio_article: 3 }))
      .toBe(listUrls.licensio_article.missing_meta)
  })

  it('returns an empty string when the server sent no URL', () => {
    expect(fixUrl('low_score', ['post'], listUrls, {})).toBe('')
  })
})
