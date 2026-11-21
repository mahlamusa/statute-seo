/**
 * Statute SEO - The Dashboard action items built from the content health counts.
 *
 * Each item counts its matches over every tracked post type and carries its
 * fix links, one per type with matches. The title names the one affected
 * type by its label, or says "items" when several types are affected. Used
 * by the Dashboard page.
 *
 * @since 1.0.0
 */
import { __, _n, sprintf } from '@wordpress/i18n'
import { fixLinks } from './fixLinks'

/**
 * An action item title, worded for the post types it covers.
 *
 * @since 1.0.0
 *
 * @param {Array<{label: string}>}               links   Fix links of the item.
 * @param {number}                               count   Matches over every tracked type.
 * @param {function(number, string): string}     oneType Title when one type has matches, given the count and type label.
 * @param {function(number): string}             mixed   Title when several types have matches, given the count.
 * @returns {string} The title.
 */
function title(links, count, oneType, mixed) {
  return 1 === links.length ? oneType(count, links[0].label) : mixed(count)
}

/**
 * The Dashboard action items with a count above zero, in priority order.
 *
 * @since 1.0.0
 *
 * @param {Object}                                              ch           Content health response (noFocusKeyword, missingMeta, lowScore, total, optimized, issuesByType).
 * @param {string[]}                                            postTypes    Tracked post types.
 * @param {Object<string, Object<string, string>>}              listUrls     List URL by post type, then by filter key.
 * @param {Object<string, {singular: string, plural: string}>}  labels       Post type labels by post type.
 * @returns {Array<{sev: string, icon: string, title: string, desc: string, count: number, pill: string, filter: string, links: Array<Object>}>} The items.
 */
export function actionItems(ch, postTypes, listUrls, labels) {
  const links = (filter) => fixLinks(filter, postTypes, listUrls, ch.issuesByType?.[filter], labels)
  const unoptimised = (ch.total || 0) - (ch.optimized || 0)
  const all = [
    {
      sev: 'critical',
      icon: 'warn',
      count: ch.noFocusKeyword || 0,
      filter: 'missing_focus_keyword',
      pill: 'red',
      desc: __( 'Content without a focus keyword cannot be properly optimised.', 'statute-seo' ),
      oneType: (n, label) => sprintf(
        /* translators: 1: number of items missing a focus keyword, 2: post type label, e.g. "Posts" */
        _n( 'Missing focus keyword on %1$d %2$s', 'Missing focus keyword on %1$d %2$s', n, 'statute-seo' ),
        n,
        label,
      ),
      mixed: (n) => sprintf(
        /* translators: %d: number of items of several post types missing a focus keyword */
        _n( 'Missing focus keyword on %d item', 'Missing focus keyword on %d items', n, 'statute-seo' ),
        n,
      ),
    },
    {
      sev: 'warn',
      icon: 'warn',
      count: ch.missingMeta || 0,
      filter: 'missing_meta',
      pill: 'gold',
      desc: __( 'Meta descriptions improve click-through rate from search results.', 'statute-seo' ),
      oneType: (n, label) => sprintf(
        /* translators: 1: number of items missing a meta description, 2: post type label, e.g. "Posts" */
        _n( 'Missing meta description on %1$d %2$s', 'Missing meta description on %1$d %2$s', n, 'statute-seo' ),
        n,
        label,
      ),
      mixed: (n) => sprintf(
        /* translators: %d: number of items of several post types missing a meta description */
        _n( 'Missing meta description on %d item', 'Missing meta description on %d items', n, 'statute-seo' ),
        n,
      ),
    },
    {
      sev: 'warn',
      icon: 'warn',
      count: ch.lowScore || 0,
      filter: 'low_score',
      pill: 'gold',
      desc: __( 'These need on-page work before they can rank well.', 'statute-seo' ),
      oneType: (n, label) => sprintf(
        /* translators: 1: number of items with a low SEO score, 2: post type label, e.g. "Posts" */
        _n( 'Low SEO score (<40) on %1$d %2$s', 'Low SEO score (<40) on %1$d %2$s', n, 'statute-seo' ),
        n,
        label,
      ),
      mixed: (n) => sprintf(
        /* translators: %d: number of items of several post types with a low SEO score */
        _n( 'Low SEO score (<40) on %d item', 'Low SEO score (<40) on %d items', n, 'statute-seo' ),
        n,
      ),
    },
    {
      sev: 'info',
      icon: 'spark',
      count: unoptimised,
      filter: 'not_optimised',
      pill: 'blue',
      desc: __( 'These have no SEO title set — quickest wins for visibility.', 'statute-seo' ),
      oneType: (n, label) => sprintf(
        /* translators: 1: number of items not yet optimised, 2: post type label, e.g. "Posts" */
        _n( '%1$d %2$s has not been optimised', '%1$d %2$s have not been optimised', n, 'statute-seo' ),
        n,
        label,
      ),
      mixed: (n) => sprintf(
        /* translators: %d: number of items of several post types not yet optimised */
        _n( '%d item has not been optimised', '%d items have not been optimised', n, 'statute-seo' ),
        n,
      ),
    },
  ]

  return all
    .filter((item) => item.count > 0)
    .map(({ oneType, mixed, ...item }) => {
      const itemLinks = links(item.filter)
      return { ...item, title: title(itemLinks, item.count, oneType, mixed), links: itemLinks }
    })
}
