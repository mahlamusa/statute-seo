/**
 * Conditional className helper.
 *
 * Filters out falsy values and joins the remaining strings with a space.
 * Ported from the design handoff's `cx()` utility so component class lists
 * stay declarative.
 *
 * @example
 *   cx('btn', primary && 'btn--primary', disabled && 'is-disabled')
 *
 * @param  {...(string|false|null|undefined)} classes
 * @returns {string}
 */
export default function cx(...classes) {
  return classes.filter(Boolean).join(' ')
}
