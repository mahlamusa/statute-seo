/**
 * Statute SEO - Build and insert the FAQ section of the FAQ generator.
 *
 * In the block editor the FAQ is a group block with the `statute-seo-faq`
 * class holding a heading and one core Details block per pair (the summary is
 * the question, the paragraphs inside are the answer). In the classic editor
 * it is the same markup as plain HTML. The PHP FAQ schema reads that class
 * back from the saved post to output FAQPage JSON-LD. The AI text is plain
 * text, so it is HTML-escaped before it goes into the markup.
 *
 * @since 1.0.0
 */
import { isClassicEditScreen } from '../editorReload'

/**
 * Class name that marks a FAQ section; shared with the PHP FAQ schema reader.
 *
 * @since 1.0.0
 *
 * @type {string}
 */
export const FAQ_SECTION_CLASS = 'statute-seo-faq'

/**
 * Escape plain text for a rich-text block attribute.
 *
 * @since 1.0.0
 *
 * @param {string} text Plain text.
 * @returns {string} Text with &, <, >, " and ' escaped.
 */
export function escapeHtml(text) {
    return String(text)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;')
}

/**
 * Pairs worth inserting: trimmed, with both a question and an answer.
 *
 * @since 1.0.0
 *
 * @param {Array<{question: string, answer: string}>} pairs Pairs as edited by the user.
 * @returns {Array<{question: string, answer: string}>} Clean pairs.
 */
export function cleanPairs(pairs) {
    return (Array.isArray(pairs) ? pairs : [])
        .map((pair) => ({
            question: String((pair && pair.question) || '').trim(),
            answer: String((pair && pair.answer) || '').trim(),
        }))
        .filter((pair) => pair.question && pair.answer)
}

/**
 * Paragraphs of an answer: its non-empty lines, trimmed.
 *
 * @since 1.0.0
 *
 * @param {string} answer Answer text.
 * @returns {string[]} Lines of the answer.
 */
function answerLines(answer) {
    return answer
        .split(/\n+/)
        .map((line) => line.trim())
        .filter(Boolean)
}

/**
 * Build the FAQ group block.
 *
 * @since 1.0.0
 *
 * @param {Function} createBlock `wp.blocks.createBlock`.
 * @param {Array<{question: string, answer: string}>} pairs Pairs to insert.
 * @param {string} heading Section heading.
 * @returns {Object|null} The group block, or null when no pair is complete.
 */
export function buildFaqBlock(createBlock, pairs, heading) {
    const clean = cleanPairs(pairs)
    if (!clean.length) return null

    const items = clean.map((pair) => createBlock(
        'core/details',
        { summary: escapeHtml(pair.question) },
        answerLines(pair.answer).map((line) => createBlock('core/paragraph', { content: escapeHtml(line) }))
    ))

    return createBlock('core/group', { className: FAQ_SECTION_CLASS }, [
        createBlock('core/heading', { level: 2, content: escapeHtml(heading) }),
        ...items,
    ])
}

/**
 * Build the FAQ section as HTML for the classic editor.
 *
 * @since 1.0.0
 *
 * @param {Array<{question: string, answer: string}>} pairs Pairs to insert.
 * @param {string} heading Section heading.
 * @returns {string} The section markup, or an empty string when no pair is complete.
 */
export function buildFaqHtml(pairs, heading) {
    const clean = cleanPairs(pairs)
    if (!clean.length) return ''

    const items = clean.map((pair) => [
        `<details><summary>${escapeHtml(pair.question)}</summary>`,
        ...answerLines(pair.answer).map((line) => `<p>${escapeHtml(line)}</p>`),
        '</details>',
    ].join('\n'))

    return [`<div class="${FAQ_SECTION_CLASS}">`, `<h2>${escapeHtml(heading)}</h2>`, ...items, '</div>'].join('\n')
}

/**
 * Whether the block editor on this page shows the post and can take a FAQ block.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post the FAQ is for.
 * @returns {boolean} True when the editor is open on the post and the Details block exists.
 */
function blockEditorShows(postId) {
    const wp = typeof window !== 'undefined' ? window.wp : null
    if (!wp || !wp.data || !wp.blocks || typeof wp.data.select !== 'function') return false
    const editor = wp.data.select('core/editor')
    if (!editor || typeof editor.getCurrentPostId !== 'function' || editor.getCurrentPostId() !== postId) return false
    return Boolean(wp.blocks.getBlockType && wp.blocks.getBlockType('core/details'))
}

/**
 * The content textarea of the classic editor, when the classic edit screen shows the post.
 *
 * The textarea backs both the Visual and the Text tab, and is there even
 * when the visual editor is turned off or not loaded yet.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post the FAQ is for.
 * @returns {HTMLTextAreaElement|null} The textarea, or null without a classic editor on the post.
 */
function classicContent(postId) {
    if (typeof document === 'undefined' || !isClassicEditScreen()) return null
    const id = document.getElementById('post_ID')
    const content = document.getElementById('content')
    return id && content && Number(id.value) === Number(postId) ? content : null
}

/**
 * Whether the block or classic editor on this page shows the post and can take a FAQ.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post the FAQ is for.
 * @returns {boolean} True when an editor on this page can insert the FAQ into the post.
 */
export function canInsertFaq(postId) {
    return blockEditorShows(postId) || Boolean(classicContent(postId))
}

/**
 * Append the FAQ to the post in the editor open on it.
 *
 * The block editor gets a FAQ block; the classic editor gets the FAQ markup
 * in the Visual tab (as one undo step) or in the Text tab, whichever shows.
 * The post is not saved; the author saves it like any other edit.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post the FAQ is for.
 * @param {Array<{question: string, answer: string}>} pairs Pairs to insert.
 * @param {string} heading Section heading.
 * @returns {boolean} True when the FAQ was inserted.
 */
export function insertFaq(postId, pairs, heading) {
    const wp = window.wp
    if (blockEditorShows(postId)) {
        const block = buildFaqBlock(wp.blocks.createBlock, pairs, heading)
        if (!block) return false
        wp.data.dispatch('core/block-editor').insertBlocks(block)
        return true
    }

    const content = classicContent(postId)
    const html = buildFaqHtml(pairs, heading)
    if (!content || !html) return false

    const visual = window.tinymce && typeof window.tinymce.get === 'function' ? window.tinymce.get('content') : null
    if (visual && !visual.isHidden()) {
        visual.undoManager.transact(() => visual.getBody().insertAdjacentHTML('beforeend', html))
        visual.setDirty(true)
        visual.nodeChanged()
    } else {
        const current = content.value.replace(/\s+$/, '')
        content.value = current ? `${current}\n\n${html}` : html
    }
    return true
}
