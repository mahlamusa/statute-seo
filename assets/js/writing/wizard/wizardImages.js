/**
 * Statute SEO - Article wizard, Images step helpers.
 *
 * The wizard asks for a featured image and images for the first sections,
 * one option each, with Try again for another option. The picked image goes into the Media
 * Library; the featured one becomes the post's featured image, a section one
 * goes right after its heading.
 *
 * @since 1.0.0
 */
import { __, sprintf } from '@wordpress/i18n'
import { htmlToText } from '../editorAdapter'
import { insertElementorAfterHeading, isElementorEditor } from '../elementor/elementorDocument'

// Options generated for each image at first; every option is charged, so the brief's estimate counts them.
export const IMAGE_OPTIONS = 1

const PROMPT_MAX = 2000

/**
 * The images the brief asks for.
 *
 * @since 1.0.0
 *
 * @param {Object} state Wizard state.
 * @param {number} max   Most section images.
 * @returns {Array<{key: string, heading: string, prompt: string, featured: boolean, status: string, options: Array, attachment: Object|null, message: string}>} Image slots, the featured image first.
 */
export function imageSlots(state, max) {
    const title = state.title.trim()
    const slot = (key, heading, prompt, featured) => ({
        key,
        heading,
        prompt: prompt.slice(0, PROMPT_MAX),
        featured,
        status: 'pending',
        options: [],
        attachment: null,
        message: '',
    })
    const slots = []
    if (state.brief.featuredImage) {
        slots.push(slot('featured', '', title, true))
    }
    const count = Math.min(max, Number(state.brief.imageCount) || 0)
    state.written.slice(0, count).forEach((section) => {
        /* translators: 1: section heading, 2: article title */
        slots.push(slot(`section-${section.index}`, section.heading, sprintf( __( '%1$s, for an article titled %2$s', 'statute-seo' ), section.heading, title ), false))
    })
    return slots
}

/**
 * Whether two headings read the same.
 *
 * @since 1.0.0
 *
 * @param {string} html    Heading HTML.
 * @param {string} heading Heading text.
 * @returns {boolean} True when the texts match, ignoring case and spacing.
 */
function sameHeading(html, heading) {
    const norm = (text) => String(text).replace(/\s+/g, ' ').trim().toLowerCase()
    return norm(htmlToText(html)) === norm(heading)
}

/**
 * Put HTML right after the first level 2 heading with a given text.
 *
 * @since 1.0.0
 *
 * @param {string} content Content HTML.
 * @param {string} heading Heading text.
 * @param {string} html    HTML to add.
 * @returns {string|null} The new content, or null when the heading is not there.
 */
export function insertAfterHeadingHtml(content, heading, html) {
    const pattern = /<h2\b[^>]*>([\s\S]*?)<\/h2>/gi
    let match
    while ((match = pattern.exec(content)) !== null) {
        if (sameHeading(match[1], heading)) {
            const end = match.index + match[0].length
            return content.slice(0, end) + html + content.slice(end)
        }
    }
    return null
}

/**
 * Put HTML right after a section heading in the editor on the screen.
 *
 * The block editor gets the blocks after the heading block; the classic
 * editor gets the HTML after the heading in its content; Elementor gets it
 * after the heading in the Text Editor widget that holds it.
 *
 * @since 1.0.0
 *
 * @param {string} heading Heading text.
 * @param {string} html    HTML the caller already escaped.
 * @param {Object} [env]   `window`, replaceable for tests.
 * @returns {boolean} True when the heading was found and the HTML added.
 */
export function insertAfterHeading(heading, html, env = typeof window === 'undefined' ? {} : window) {
    if (isElementorEditor(env)) return insertElementorAfterHeading(env, heading, html, insertAfterHeadingHtml)
    const wp = env.wp || {}
    let blockEditor = null
    try {
        blockEditor = wp.data && wp.blocks ? wp.data.select('core/block-editor') : null
    } catch (error) {
        // The block editor store is not registered on this screen.
    }
    if (blockEditor) {
        const blocks = blockEditor.getBlocks()
        const index = blocks.findIndex((block) => block.name === 'core/heading'
            && (block.attributes.level || 2) === 2
            && sameHeading(String(block.attributes.content || ''), heading))
        if (index === -1) return false
        wp.data.dispatch('core/block-editor').insertBlocks(wp.blocks.rawHandler({ HTML: html }), index + 1)
        return true
    }

    const editor = env.tinymce && env.tinymce.get ? env.tinymce.get('content') : null
    if (editor && !editor.isHidden()) {
        const next = insertAfterHeadingHtml(editor.getContent(), heading, html)
        if (next === null) return false
        editor.setContent(next)
        editor.undoManager.add()
        editor.setDirty(true)
        editor.save()
        return true
    }

    const textarea = env.document ? env.document.getElementById('content') : null
    if (!textarea) return false
    const next = insertAfterHeadingHtml(textarea.value, heading, html)
    if (next === null) return false
    textarea.value = next
    return true
}
