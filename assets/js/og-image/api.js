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
 * Save the background chosen for a post and ask for its free social image.
 *
 * Statute Cloud answers with the image when it made the same one before;
 * otherwise the render is queued and fetchOgImageState() tells when it is done.
 *
 * @since 1.0.0
 *
 * @param {number} postId     Post ID.
 * @param {string} background `featured`, `ai` or `plain`.
 * @returns {Promise<{status: string, attachment_id?: number, url?: string, applied?: string[], job_id?: string}>} `ready` with the image in the Media Library (and the networks whose image it replaced), or `queued`.
 * @throws {Error} The cloud or server error, or an error when neither came back.
 */
export async function generateOgImage(postId, background) {
    const result = await cloudRequest('ai/og-image', {
        method: 'POST',
        body: JSON.stringify({ post_id: postId, background }),
    })
    if (!result || (result.status !== 'queued' && (typeof result.url !== 'string' || !result.url))) {
        throw new Error(__( 'Statute Cloud did not return an image.', 'statute-seo' ))
    }
    return result
}

/**
 * The social image state of a post: its latest render and its backgrounds.
 *
 * A queued render is checked with Statute Cloud on each call, so polling
 * this brings the image in even when the result webhook cannot reach the site.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post ID.
 * @returns {Promise<{render: {status: string, message: string, attachment_id: number, url: string}|null, background: string, featured_url: string, ai_background: {attachment_id: number, url: string}|null}>} State.
 */
export function fetchOgImageState(postId) {
    return cloudRequest('ai/og-image', { query: { post_id: postId } })
}

/**
 * Make an AI background image for a post and choose it; charged at the AI image price.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post ID.
 * @returns {Promise<{attachment_id: number, url: string}>} The background in the Media Library.
 */
export function makeOgBackground(postId) {
    return cloudRequest('ai/og-image/background', {
        method: 'POST',
        body: JSON.stringify({ post_id: postId }),
    })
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

/**
 * URL and attachment ID field of each network's image, as the SEO panel stores them.
 *
 * @since 1.0.0
 *
 * @type {Object<string, {url: string, id: string}>}
 */
export const IMAGE_FIELDS = {
    facebook: { url: '_statute_seo_facebook_image', id: '_statute_seo_facebook_image_id' },
    twitter: { url: '_statute_seo_twitter_image', id: '_statute_seo_twitter_image_id' },
}

/**
 * The saved image fields the panel should take over: a render may have replaced them on the server.
 *
 * A field the user is editing in the panel keeps its unsaved value.
 *
 * @since 1.0.0
 *
 * @param {Object<string, string>|undefined} fields    Saved values by field key, from fetchOgImageState().
 * @param {string[]}                         dirtyKeys Keys the user changed in the panel and has not saved.
 * @returns {Object<string, string>} Values to put in the panel fields.
 */
export function savedFieldUpdates(fields, dirtyKeys) {
    const updates = {}
    Object.values(IMAGE_FIELDS).forEach(({ url, id }) => {
        [url, id].forEach((key) => {
            if (fields && typeof fields[key] === 'string' && !dirtyKeys.includes(key)) updates[key] = fields[key]
        })
    })
    return updates
}
