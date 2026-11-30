/**
 * Statute SEO - AI Agent Access module card helpers.
 *
 * Reads and saves the Max credits per agent call setting
 * (`abilities.max_credits_per_call`) through the settings REST route.
 *
 * @since 1.0.0
 */
import api from '@/js/api'

/**
 * Settings group of the setting.
 *
 * @since 1.0.0
 *
 * @type {string}
 */
export const GROUP = 'abilities'

/**
 * Field of the setting.
 *
 * @since 1.0.0
 *
 * @type {string}
 */
export const FIELD = 'max_credits_per_call'

/**
 * Value when nothing is stored.
 *
 * @since 1.0.0
 *
 * @type {number}
 */
export const DEFAULT_CEILING = 50

/**
 * Highest value the site may set.
 *
 * @since 1.0.0
 *
 * @type {number}
 */
export const MAX_CEILING = 100000

/**
 * A typed value as a whole number from 0 to {@see MAX_CEILING}.
 *
 * @since 1.0.0
 *
 * @param {*} value Typed value.
 * @returns {number|null} The ceiling, or null when the value is not a number.
 */
export function parseCeiling(value) {
    if (value === '' || value === null || value === undefined) return null
    const number = Number(value)
    if (!Number.isFinite(number)) return null
    return Math.min(MAX_CEILING, Math.max(0, Math.floor(number)))
}

/**
 * The stored ceiling.
 *
 * @since 1.0.0
 *
 * @returns {Promise<number>} Ceiling, or the default when none is stored.
 */
export async function loadCeiling() {
    const { data } = await api.get('/settings')
    const stored = parseCeiling(data?.values?.[GROUP]?.[FIELD])
    return stored === null ? DEFAULT_CEILING : stored
}

/**
 * Save the ceiling.
 *
 * @since 1.0.0
 *
 * @param {number} ceiling Ceiling from {@see parseCeiling}.
 * @returns {Promise<number>} The ceiling as stored.
 */
export async function saveCeiling(ceiling) {
    const { data } = await api.post('/settings', { settings: { [GROUP]: { [FIELD]: ceiling } } })
    const stored = parseCeiling(data?.settings?.values?.[GROUP]?.[FIELD])
    return stored === null ? ceiling : stored
}
