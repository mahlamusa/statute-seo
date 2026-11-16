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
import { htmlToText } from '../editorAdapter'
import { insertElementorAfterHeading, isElementorEditor } from '../elementor/elementorDocument'

// Options generated for each image at first; every option is charged, so the brief's estimate counts them.
export const IMAGE_OPTIONS = 1

// Most characters of article text sent for one image; Statute Cloud keeps 120 words of the introduction and 150 of a section.
const TEXT_MAX = 3000

/**
 * The images the brief asks for.
 *
 * Each image is made from what the article is about, not from a typed
 * description: the featured image from the title, the focus keyword and the
 * introduction (in the look the brief chose, a scene or a title poster), a
 * section image, always a scene, from its heading, its text and the title.
 *
 * @since 1.0.0
 *
 * @param {Object} state Wizard state.
 * @param {number} max   Most section images.
 * @returns {Array<{key: string, heading: string, title: string, context: Object, mode: string, featured: boolean, status: string, options: Array, promptUsed: string, editedPrompt: string, attachment: Object|null, message: string}>} Image slots, the featured image first.
 */
export function imageSlots(state, max) {
    const title = state.title.trim()
    const text = (html) => htmlToText(html || '').replace(/\s+/g, ' ').trim().slice(0, TEXT_MAX)
    const slot = (key, heading, context, mode, featured) => ({
        key,
        heading,
        // Title of the attachment the picked option becomes.
        title: featured ? title : heading,
        context,
        mode,
        featured,
        status: 'pending',
        options: [],
        // The prompt the last options were made from, and as the user edited it for Try again.
        promptUsed: '',
        editedPrompt: '',
        attachment: null,
        message: '',
    })
    const slots = []
    if (state.brief.featuredImage) {
        const intro = state.written.length > 0 ? text(state.written[0].html) : ''
        const context = { title, focus_keyword: String(state.brief.keyword || '').trim(), excerpt: intro }
        slots.push(slot('featured', '', context, state.brief.imageMode === 'poster' ? 'poster' : 'scene', true))
    }
    const count = Math.min(max, Number(state.brief.imageCount) || 0)
    state.written.slice(0, count).forEach((section) => {
        const context = { title, section_heading: section.heading, section_text: text(section.html) }
        slots.push(slot(`section-${section.index}`, section.heading, context, 'scene', false))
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
