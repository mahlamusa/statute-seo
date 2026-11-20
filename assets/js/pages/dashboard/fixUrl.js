/**
 * Statute SEO - Pick the filtered post list a Dashboard Fix button opens.
 *
 * The server builds the list URL for every tracked post type and filter key
 * (`listUrls` in the admin config), because the target differs per type:
 * Licensio Knowledge Base articles may need the classic list. Used by the
 * Dashboard page.
 *
 * @since 1.0.0
 */

/**
 * The filtered list URL for an action item filter key.
 *
 * Picks the tracked post type that holds the most matches for this filter
 * so the owner lands on a list that shows the affected items. The first
 * tracked type wins a tie, and when the breakdown has not loaded yet.
 *
 * @since 1.0.0
 *
 * @param {string}                                 filterKey    Filter key (missing_focus_keyword, etc.).
 * @param {string[]}                               postTypes    Tracked post types.
 * @param {Object<string, Object<string, string>>} listUrls     List URL by post type, then by filter key.
 * @param {Object<string, number>}                 issuesByType Matches for this filter by post type.
 * @returns {string} The list URL, or an empty string when the server sent none.
 */
export function fixUrl(filterKey, postTypes, listUrls, issuesByType) {
  const breakdown = issuesByType || {}
  let target = postTypes[0]
  let max = -1
  for (const type of postTypes) {
    const count = breakdown[type] ?? 0
    if (count > max) {
      max = count
      target = type
    }
  }
  return listUrls?.[target]?.[filterKey] || ''
}
