/**
 * Redirect header code helper for the Redirections screen.
 *
 * @since 1.0.0
 */

/**
 * Whether a header code redirects somewhere and so needs a target URL.
 *
 * Accepts the code as a number or a numeric string, since rows read from the
 * database may carry it as a string. 410 and 451 need no target.
 *
 * @since 1.0.0
 *
 * @param {number|string} code Redirect header code.
 * @returns {boolean} True for 301, 302 and 307.
 */
export function codeNeedsTarget(code) {
    return [301, 302, 307].includes(Number(code))
}
