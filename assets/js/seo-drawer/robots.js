/**
 * Statute SEO - Map the drawer robots checkboxes to and from the robots directives list.
 *
 * The `_statute_seo_robots` meta is a list such as ['noindex', 'nofollow'].
 * Each checkbox adds or removes its own directive and keeps the others, so
 * directives the drawer does not show (an imported noarchive, say) survive.
 *
 * @since 1.0.0
 */

/**
 * Whether the directives list contains a directive.
 *
 * @since 1.0.0
 *
 * @param {Array<string>|*} list      Directives list from the drawer fields.
 * @param {string}          directive Directive such as 'noindex'.
 *
 * @returns {boolean} True when the directive is set.
 */
export function hasDirective(list, directive) {
    return Array.isArray(list) && list.includes(directive)
}

/**
 * Return a copy of the list with a directive added or removed.
 *
 * @since 1.0.0
 *
 * @param {Array<string>|*} list      Directives list from the drawer fields.
 * @param {string}          directive Directive such as 'noindex'.
 * @param {boolean}         on        True to add the directive, false to remove it.
 *
 * @returns {Array<string>} The new list.
 */
export function withDirective(list, directive, on) {
    const rest = Array.isArray(list) ? list.filter((item) => item !== directive) : []
    return on ? [ ...rest, directive ] : rest
}
