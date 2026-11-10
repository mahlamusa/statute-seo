/**
 * Statute SEO - Build and insert the FAQ block of the FAQ generator.
 *
 * The FAQ is a group block with the `statute-seo-faq` class holding a heading
 * and one core Details block per pair (the summary is the question, the
 * paragraphs inside are the answer). The PHP FAQ schema reads that class back
 * from the saved post to output FAQPage JSON-LD. The AI text is plain text,
 * so it is HTML-escaped before it goes into the rich-text attributes.
 *
 * @since 1.0.0
 */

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
        pair.answer
            .split(/\n+/)
            .map((line) => line.trim())
            .filter(Boolean)
            .map((line) => createBlock('core/paragraph', { content: escapeHtml(line) }))
    ))

    return createBlock('core/group', { className: FAQ_SECTION_CLASS }, [
        createBlock('core/heading', { level: 2, content: escapeHtml(heading) }),
        ...items,
    ])
}

/**
 * Whether the block editor on this page shows the post and can take a FAQ block.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post the FAQ is for.
 * @returns {boolean} True when the editor is open on the post and the Details block exists.
 */
export function canInsertFaq(postId) {
    const wp = typeof window !== 'undefined' ? window.wp : null
    if (!wp || !wp.data || !wp.blocks || typeof wp.data.select !== 'function') return false
    const editor = wp.data.select('core/editor')
    if (!editor || typeof editor.getCurrentPostId !== 'function' || editor.getCurrentPostId() !== postId) return false
    return Boolean(wp.blocks.getBlockType && wp.blocks.getBlockType('core/details'))
}

/**
 * Append the FAQ block to the post in the block editor.
 *
 * The post is not saved; the author saves it like any other edit.
 *
 * @since 1.0.0
 *
 * @param {Array<{question: string, answer: string}>} pairs Pairs to insert.
 * @param {string} heading Section heading.
 * @returns {boolean} True when a block was inserted.
 */
export function insertFaq(pairs, heading) {
    const wp = window.wp
    const block = buildFaqBlock(wp.blocks.createBlock, pairs, heading)
    if (!block) return false
    wp.data.dispatch('core/block-editor').insertBlocks(block)
    return true
}
