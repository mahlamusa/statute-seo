/**
 * Statute SEO - Plugin REST client for AI images.
 *
 * The routes exist so editor scripts have a stable contract; until the AI
 * images feature ships they answer 501 `not_implemented`, which these calls
 * reject with (`error.status` 501, `error.payload.code` `not_implemented`).
 * The images feature fills in the request and response shapes.
 *
 * @since 1.0.0
 */
import { cloudRequest } from '@/js/cloud/cloudContext'

/**
 * Generate image options.
 *
 * @since 1.0.0
 *
 * @param {Object} request Prompt, style, aspect ratio and count.
 * @returns {Promise<Object>} Image options, once the feature ships.
 */
export function generateImages(request) {
    return cloudRequest('images/generate', { method: 'POST', body: JSON.stringify(request) })
}

/**
 * Add a generated image to the Media Library.
 *
 * @since 1.0.0
 *
 * @param {Object} request The chosen image and the post it is for.
 * @returns {Promise<Object>} The attachment, once the feature ships.
 */
export function sideloadImage(request) {
    return cloudRequest('images/sideload', { method: 'POST', body: JSON.stringify(request) })
}

export default { generateImages, sideloadImage }
