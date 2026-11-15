/**
 * Statute SEO - Plugin REST client for AI images.
 *
 * The one client every image feature uses: the media modal Generate with AI
 * tab, the drawer Write tab Image tool and the article wizard's Images step.
 * Errors reject like `cloudRequest()`: `error.status`, and the body as
 * `error.payload` (`code`, `message`). Image codes: `image_refused` (change
 * the prompt; no credits were charged), `image_failed` (try again),
 * `provider_unavailable`, `rate_limited`, `images_unavailable` (Statute Cloud
 * does not offer images yet), `image_expired` and `image_not_found` (generate
 * again), `image_host_rejected`, `image_too_large` and `image_type_rejected`.
 * Credits, plan and connection errors carry the `cta` the cloud dialogs read.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'
import { cloudRequest } from '@/js/cloud/cloudContext'

/**
 * Generate image options.
 *
 * Synchronous: resolves once Statute Cloud has made the images, usually 40
 * to 55 seconds and at most about 95. The URLs are signed previews valid for
 * 15 minutes; nothing is in the Media Library yet. When the site stopped the
 * request (for example at its PHP time limit) the error says so in plain words.
 *
 * @since 1.0.0
 *
 * @param {Object} request
 * @param {string} request.prompt       What to show, 3 to 2000 characters.
 * @param {string} request.style        `photo`, `illustration`, `flat`, `3d` or `watercolour`.
 * @param {string} request.aspect_ratio `16:9`, `4:3`, `1:1` or `9:16`.
 * @param {number} request.count        Options, 1 to 4.
 * @param {number} [request.post_id]    Post the images are for, saved with the history entry.
 * @returns {Promise<{run_id: string, images: Array<{id: string, url: string, mime: string, width: number, height: number, alt: string}>, expires_at: string, requested: number, generated: number, refused: number, failed: number, credits_charged: number|null, credit_balance: number|null, history_id: number}>} The options.
 */
export function generateImages(request) {
    return cloudRequest('images/generate', { method: 'POST', body: JSON.stringify(request) }).catch((error) => {
        if (error && error.siteStopped) error.message = __( 'The site stopped the request before the image was ready. Try again.', 'statute-seo' )
        throw error
    })
}

/**
 * Add the one chosen image to the Media Library.
 *
 * @since 1.0.0
 *
 * @param {Object} request
 * @param {string} request.url       Signed URL of the chosen option.
 * @param {string} request.alt       Alt text, at most 125 characters.
 * @param {string} [request.title]   Title; made from the prompt when empty.
 * @param {string} request.prompt    Prompt the image was made from.
 * @param {number} [request.post_id] Post to attach the image to.
 * @returns {Promise<{id: number, url: string, alt: string, title: string}>} The attachment.
 */
export function sideloadImage(request) {
    return cloudRequest('images/sideload', { method: 'POST', body: JSON.stringify(request) })
}

export default { generateImages, sideloadImage }
