/**
 * Statute SEO - Plugin REST client for voice profiles.
 *
 * Calls `statute-seo/v1/voices`. A user who only writes gets `id`, `name` and
 * `is_default`; a user who manages AI templates gets every field.
 *
 * @since 1.0.0
 */
import { cloudRequest } from '@/js/cloud/cloudContext'

/**
 * List the voice profiles.
 *
 * @since 1.0.0
 *
 * @returns {Promise<{voices: Object[], max: number}>} Profiles and the most a site can have.
 */
export function listVoices() {
    return cloudRequest('voices')
}

/**
 * Create a profile.
 *
 * @since 1.0.0
 *
 * @param {Object} voice Fields: name, tone, audience, style_notes, words_use, words_avoid, reading_level, sample, is_default.
 * @returns {Promise<Object>} The saved profile.
 */
export function createVoice(voice) {
    return cloudRequest('voices', { method: 'POST', body: JSON.stringify(voice) })
}

/**
 * Update a profile.
 *
 * @since 1.0.0
 *
 * @param {string} id    Profile ID.
 * @param {Object} voice Fields, as for {@see createVoice}.
 * @returns {Promise<Object>} The saved profile.
 */
export function updateVoice(id, voice) {
    return cloudRequest(`voices/${encodeURIComponent(id)}`, { method: 'PUT', body: JSON.stringify(voice) })
}

/**
 * Delete a profile.
 *
 * @since 1.0.0
 *
 * @param {string} id Profile ID.
 * @returns {Promise<{deleted: boolean}>} Result.
 */
export function deleteVoice(id) {
    return cloudRequest(`voices/${encodeURIComponent(id)}`, { method: 'DELETE' })
}

export default { listVoices, createVoice, updateVoice, deleteVoice }
