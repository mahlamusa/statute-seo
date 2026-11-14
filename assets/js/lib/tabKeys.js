/**
 * Statute SEO - Arrow key navigation for a tab bar.
 *
 * The WAI-ARIA tabs pattern: Left and Right arrows move to the previous and
 * next tab, wrapping at the ends, and Home and End move to the first and last
 * tab. Used by the AI page tab bar.
 *
 * @since 1.0.0
 */

/**
 * The tab a key moves to.
 *
 * @since 1.0.0
 *
 * @param {string[]} keys    Tab keys, in order.
 * @param {string}   current Key of the selected tab.
 * @param {string}   key     KeyboardEvent key.
 * @returns {string|null} Key of the tab to select, or null when the key does not move.
 */
export function nextTabKey(keys, current, key) {
    if (!keys.length) return null
    const index = Math.max(0, keys.indexOf(current))
    switch (key) {
        case 'ArrowRight':
            return keys[(index + 1) % keys.length]
        case 'ArrowLeft':
            return keys[(index - 1 + keys.length) % keys.length]
        case 'Home':
            return keys[0]
        case 'End':
            return keys[keys.length - 1]
        default:
            return null
    }
}
