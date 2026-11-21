/**
 * Statute SEO - The filtered post lists a Dashboard action item links to.
 *
 * An action item counts its matches across every tracked post type. The
 * server builds the list URL for every tracked post type and filter key
 * (`listUrls` in the admin config) and counts the matches by type
 * (`issuesByType` in the content health response), so each type with
 * matches gets a link to its own list. Used by the Dashboard page.
 *
 * @since 1.0.0
 */

/**
 * The fix links of an action item: one per tracked post type with matches.
 *
 * The links follow the tracked type order. Each one carries the type's
 * match count and its singular or plural label, so the number shown next
 * to a link is the length of the list it opens. WordPress gives a post
 * type only a singular and a general plural label, so languages with more
 * than two plural forms get the general plural for every count above one.
 *
 * @since 1.0.0
 *
 * @param {string}                                                 filterKey    Filter key (missing_focus_keyword, etc.).
 * @param {string[]}                                               postTypes    Tracked post types.
 * @param {Object<string, Object<string, string>>}                 listUrls     List URL by post type, then by filter key.
 * @param {Object<string, number>|undefined}                       issuesByType Matches for this filter by post type.
 * @param {Object<string, {singular: string, plural: string}>}     labels       Post type labels by post type.
 * @returns {Array<{type: string, count: number, label: string, url: string}>} The links; empty when no type has matches.
 */
export function fixLinks(filterKey, postTypes, listUrls, issuesByType, labels) {
  const breakdown = issuesByType || {}
  return postTypes
    .filter((type) => (breakdown[type] ?? 0) > 0)
    .map((type) => {
      const count = breakdown[type]
      const names = labels?.[type]
      return {
        type,
        count,
        label: (count === 1 ? names?.singular : names?.plural) || type,
        url: listUrls?.[type]?.[filterKey] || '',
      }
    })
}
