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
 * Ask for a free preview of a post's social image over a background and with a template.
 *
 * Nothing is saved for the post until useOgImage(). Statute Cloud answers
 * with the image when it made the same one before; otherwise the render is
 * queued and fetchOgImageState() tells when the preview is ready.
 *
 * @since 1.0.0
 *
 * @param {number} postId     Post ID.
 * @param {string} background `featured`, `ai` or `plain`.
 * @param {string} template   `gradient`, `minimal` or `overlay`.
 * @returns {Promise<{status: string, url?: string, background?: string, template?: string, job_id?: string}>} `ready` with the preview URL and the design it was drawn with, or `queued`.
 * @throws {Error} The cloud or server error, or an error when neither came back.
 */
export async function previewOgImage(postId, background, template) {
    const result = await cloudRequest('ai/og-image', {
        method: 'POST',
        body: JSON.stringify({ post_id: postId, background, template }),
    })
    if (!result || (result.status !== 'queued' && (typeof result.url !== 'string' || !result.url))) {
        throw new Error(__( 'Statute Cloud did not return an image.', 'statute-seo' ))
    }
    return result
}

/**
 * Use a post's ready preview: save it into the Media Library and set it as the Facebook and Twitter image.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post ID.
 * @returns {Promise<{status: string, attachment_id: number, url: string, applied: string[]}>} The image in the Media Library.
 */
export function useOgImage(postId) {
    return cloudRequest('ai/og-image/use', {
        method: 'POST',
        body: JSON.stringify({ post_id: postId }),
    })
}

/**
 * Drop a post's preview.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post ID.
 * @returns {Promise<{discarded: boolean}>} Confirmation.
 */
export function discardOgImage(postId) {
    return cloudRequest('ai/og-image/discard', {
        method: 'POST',
        body: JSON.stringify({ post_id: postId }),
    })
}

/**
 * The social image state of a post: its preview, the render it uses, its design and its backgrounds.
 *
 * A queued preview or render is checked with Statute Cloud on each call, so
 * polling this brings the image in even when the result webhook cannot reach the site.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post ID.
 * @returns {Promise<{preview: {status: string, message: string, url: string, background: string, template: string}|null, render: {status: string, message: string, attachment_id: number, url: string}|null, background: string, template: string, site_template: string, featured_url: string, ai_background: {attachment_id: number, url: string}|null, fields: Object<string, string>, chosen: string[]}>} State.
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
 * The template a background starts with: overlay over an image, else the site template.
 *
 * @since 1.0.0
 *
 * @param {boolean} hasImage     Whether the background is an image.
 * @param {string}  siteTemplate Site template from the AI page.
 * @returns {string} Template.
 */
export function defaultTemplate(hasImage, siteTemplate) {
    return hasImage ? 'overlay' : siteTemplate
}

/**
 * Networks whose image the user set themselves, so using a social image should be confirmed.
 *
 * Saved images the server reported as set by the owner, plus an image field
 * the user changed in the panel and has not saved yet.
 *
 * @since 1.0.0
 *
 * @param {string[]|undefined}     chosen    Networks the server reported, from fetchOgImageState().
 * @param {Object<string, string>} fields    Panel field values.
 * @param {string[]}               dirtyKeys Keys the user changed in the panel and has not saved.
 * @returns {string[]} `facebook` and or `twitter`.
 */
export function ownImageNetworks(chosen, fields, dirtyKeys) {
    return Object.keys(IMAGE_FIELDS).filter((network) => {
        const key = IMAGE_FIELDS[network].url
        if (dirtyKeys.includes(key)) return Boolean(fields[key])
        return Array.isArray(chosen) && chosen.includes(network)
    })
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
