/**
 * Statute SEO - Choices, cost and editor helpers of the AI image tools.
 *
 * Shared by the image generator component in the media modal, the drawer
 * Write tab and the article wizard: the styles, shapes and modes, the house
 * style the tools start from, Try again with an edited prompt used, and the
 * poster text warning.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'
import { elementorTitle, isElementorEditor, setElementorFeaturedImage } from '../elementor/elementorDocument'

export const MAX_IMAGES = 4

/**
 * The image styles Statute Cloud offers.
 *
 * @since 1.0.0
 *
 * @returns {Array<{value: string, label: string}>} Styles.
 */
export function imageStyles() {
    return [
        { value: 'photo', label: __( 'Photo', 'statute-seo' ) },
        { value: 'illustration', label: __( 'Illustration', 'statute-seo' ) },
        { value: 'flat', label: __( 'Flat', 'statute-seo' ) },
        { value: '3d', label: __( '3D', 'statute-seo' ) },
        { value: 'watercolour', label: __( 'Watercolour', 'statute-seo' ) },
    ]
}

/**
 * The image shapes Statute Cloud offers.
 *
 * @since 1.0.0
 *
 * @returns {Array<{value: string, label: string}>} Aspect ratios.
 */
export function imageAspectRatios() {
    return [
        { value: '16:9', label: __( 'Wide (16:9)', 'statute-seo' ) },
        { value: '4:3', label: __( 'Standard (4:3)', 'statute-seo' ) },
        { value: '1:1', label: __( 'Square (1:1)', 'statute-seo' ) },
        { value: '9:16', label: __( 'Tall (9:16)', 'statute-seo' ) },
    ]
}

/**
 * The image modes Statute Cloud offers: a scene with no text, or a designed title poster.
 *
 * @since 1.0.0
 *
 * @returns {Array<{value: string, label: string}>} Modes.
 */
export function imageModes() {
    return [
        { value: 'scene', label: __( 'Scene', 'statute-seo' ) },
        { value: 'poster', label: __( 'Title poster', 'statute-seo' ) },
    ]
}

/**
 * The style the image tools start from: the house style set on the AI page.
 *
 * @since 1.0.0
 *
 * @param {Object} [env] `window`, replaceable for tests.
 * @returns {string} One of the image styles; `photo` when the house style is not known.
 */
export function houseStyle(env = typeof window === 'undefined' ? {} : window) {
    const style = (env.statuteSeoDrawer || {}).imageStyle
    return imageStyles().some((option) => option.value === style) ? style : 'photo'
}

/**
 * The request for Try again.
 *
 * Unchanged, Try again asks for new options from the same description and
 * context, so Statute Cloud writes a new brief. When the user edited the
 * prompt used, the edited text is drawn exactly as written; an edit shorter
 * than 3 characters is ignored.
 *
 * @since 1.0.0
 *
 * @param {Object} request    The request the options were made from.
 * @param {string} promptUsed The prompt Statute Cloud used.
 * @param {string} edited     The prompt used as the user left it.
 * @returns {Object} The request to send.
 */
export function retryRequest(request, promptUsed, edited) {
    const text = String(edited || '').trim()
    // Statute Cloud needs at least 3 characters to draw exactly.
    if (text.length < 3 || text === String(promptUsed || '').trim()) return request
    return { ...request, prompt: text, exact: true }
}

/**
 * Whether the text of a poster option may be misspelt.
 *
 * @since 1.0.0
 *
 * @param {Object} option Image option.
 * @returns {boolean} True when Statute Cloud read back different text.
 */
export function mayBeMisspelt(option) {
    return Boolean(option) && option.text_check === 'mismatch'
}

/**
 * Whether the post being edited is a WooCommerce product.
 *
 * @since 1.0.0
 *
 * @param {Object} [env] `window`, replaceable for tests.
 * @returns {boolean} True on the product screen.
 */
export function isProductScreen(env = typeof window === 'undefined' ? {} : window) {
    return env.typenow === 'product'
}

/**
 * Credits one generated image costs.
 *
 * @since 1.0.0
 *
 * @param {Object} context Cloud context.
 * @returns {number|null} Credits, or null when Statute Cloud does not report the price.
 */
export function imageCredits(context) {
    const writing = context && context.pricing && context.pricing.writing
    return writing && typeof writing.image_credits === 'number' ? writing.image_credits : null
}

/**
 * Most credits a request may cost: every option is charged once it is generated.
 *
 * @since 1.0.0
 *
 * @param {Object} context Cloud context.
 * @param {number} count   Options asked for.
 * @returns {number|null} Credits, or null when the price is unknown.
 */
export function imageCost(context, count) {
    const each = imageCredits(context)
    return each === null ? null : each * count
}

/**
 * Escape text for an HTML attribute.
 *
 * @since 1.0.0
 *
 * @param {string} value Text.
 * @returns {string} Escaped text.
 */
function attr(value) {
    return String(value).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
}

/**
 * The HTML of an image block for an attachment.
 *
 * The `wp-image-<id>` class makes the block editor's paste handling create an
 * image block linked to the attachment. Built from the attachment the
 * plugin returned, with every value escaped.
 *
 * @since 1.0.0
 *
 * @param {{id: number, url: string, alt: string}} attachment Attachment.
 * @returns {string} HTML, or an empty string when the attachment has no http(s) URL.
 */
export function imageFigureHtml(attachment) {
    const id = Number(attachment && attachment.id) || 0
    const url = attachment && typeof attachment.url === 'string' ? attachment.url : ''
    if (!id || !/^https?:\/\//i.test(url)) return ''
    return `<figure class="wp-block-image"><img src="${attr(url)}" alt="${attr(attachment.alt || '')}" class="wp-image-${id}"/></figure>`
}

/**
 * The title of the post being edited, to start the prompt from.
 *
 * @since 1.0.0
 *
 * @param {Object} [env] `window`, replaceable for tests.
 * @returns {string} Title, or an empty string.
 */
export function currentPostTitle(env = typeof window === 'undefined' ? {} : window) {
    if (isElementorEditor(env)) return elementorTitle(env)
    try {
        const editor = env.wp && env.wp.data && env.wp.data.select('core/editor')
        if (editor && typeof editor.getEditedPostAttribute === 'function') {
            return String(editor.getEditedPostAttribute('title') || '').trim()
        }
    } catch (error) {
        // The block editor store is not registered on this screen.
    }
    const field = env.document ? env.document.getElementById('title') : null
    return field ? String(field.value || '').trim() : ''
}

/**
 * Make an attachment the featured image of the post being edited.
 *
 * @since 1.0.0
 *
 * @param {number} id    Attachment ID.
 * @param {Object} [env] `window`, replaceable for tests.
 * @returns {boolean} True when an editor took it.
 */
export function setFeaturedImage(id, env = typeof window === 'undefined' ? {} : window) {
    if (isElementorEditor(env)) return setElementorFeaturedImage(env, id)
    const wp = env.wp || {}
    try {
        const dispatch = wp.data && wp.data.dispatch('core/editor')
        if (dispatch && typeof dispatch.editPost === 'function') {
            dispatch.editPost({ featured_media: id })
            return true
        }
    } catch (error) {
        // The block editor store is not registered on this screen.
    }
    if (wp.media && wp.media.featuredImage && typeof wp.media.featuredImage.set === 'function') {
        wp.media.featuredImage.set(id)
        return true
    }
    return false
}
