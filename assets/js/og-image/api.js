/**
 * Statute SEO - REST helpers of the social image generator.
 *
 * Used by the generator in the Social tab of the SEO panel and by the
 * site-wide defaults on the AI page. Errors are thrown as `cloudRequest()`
 * throws them, so `handleCloudError()` opens the Connect, credits or upgrade
 * dialog for a cloud error.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'
import { cloudRequest } from '@/js/cloud/cloudContext'

/**
 * How many times to ask while Statute Cloud is still rendering.
 *
 * @since 1.0.0
 *
 * @type {number}
 */
export const MAX_ATTEMPTS = 6

/**
 * Wait a number of milliseconds.
 *
 * @since 1.0.0
 *
 * @param {number} ms Milliseconds.
 * @returns {Promise<void>}
 */
function sleep(ms) {
    return new Promise((resolve) => setTimeout(resolve, ms))
}

/**
 * Generate the social image of a post and save it into the Media Library.
 *
 * When Statute Cloud answers that the render is still running, waits the
 * time it asks for and sends the same request again, up to MAX_ATTEMPTS.
 *
 * @since 1.0.0
 *
 * @param {number}   postId Post ID.
 * @param {Function} wait   Waits the given milliseconds; replaceable in tests.
 * @returns {Promise<{attachment_id: number, url: string, width: number, height: number}>} The image in the Media Library.
 * @throws {Error} The cloud or server error, or a "still rendering" error after the last attempt.
 */
export async function generateOgImage(postId, wait = sleep) {
    for (let attempt = 1; attempt <= MAX_ATTEMPTS; attempt++) {
        const result = await cloudRequest('ai/og-image', {
            method: 'POST',
            body: JSON.stringify({ post_id: postId }),
        })
        if (!result || result.status !== 'rendering') {
            if (!result || typeof result.url !== 'string' || !result.url) {
                throw new Error(__( 'Statute Cloud did not return an image.', 'statute-seo' ))
            }
            return result
        }
        if (attempt < MAX_ATTEMPTS) {
            await wait(Math.max(1, Number(result.retry_after) || 10) * 1000)
        }
    }
    throw new Error(__( 'The image is still being generated. Try again in a minute.', 'statute-seo' ))
}

/**
 * The site-wide template, colours and logo.
 *
 * @since 1.0.0
 *
 * @returns {Promise<{template: string, primary_color: string, secondary_color: string, logo_source: string, logo_url: string, can_edit: boolean, templates: string[]}>} Defaults.
 */
export function fetchOgImageDefaults() {
    return cloudRequest('ai/og-image/defaults')
}

/**
 * Save the site-wide template, colours and logo.
 *
 * @since 1.0.0
 *
 * @param {{template: string, primary_color: string, secondary_color: string, logo_source: string, logo_url: string}} values New defaults.
 * @returns {Promise<Object>} The saved defaults, as fetchOgImageDefaults() returns them.
 */
export function saveOgImageDefaults(values) {
    return cloudRequest('ai/og-image/defaults', {
        method: 'POST',
        body: JSON.stringify({
            template: values.template,
            primary_color: values.primary_color,
            secondary_color: values.secondary_color,
            logo_source: values.logo_source,
            logo_url: values.logo_url,
        }),
    })
}

/**
 * Whether setting a generated image would replace a different image the user chose.
 *
 * @since 1.0.0
 *
 * @param {string} currentUrl Image URL the field holds now.
 * @param {string} newUrl     Generated image URL.
 * @returns {boolean} True when the user should confirm the replacement.
 */
export function replacesChosenImage(currentUrl, newUrl) {
    return typeof currentUrl === 'string' && currentUrl !== '' && currentUrl !== newUrl
}
