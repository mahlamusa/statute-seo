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
import { editsPostOrPage, insertElementorFaq, isElementorEditor } from '@/js/writing/elementor/elementorDocument'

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
 * Whether the block or classic editor on this page shows the post and can take a FAQ, or Elementor edits a post or page.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post the FAQ is for.
 * @returns {boolean} True when an editor on this page can insert the FAQ into the post.
 */
export function canInsertFaq(postId) {
    if (isElementorEditor(window)) return editsPostOrPage(window)
    return blockEditorShows(postId) || Boolean(classicContent(postId))
}

/**
 * Whether a block is a FAQ section.
 *
 * @since 1.0.0
 *
 * @param {Object} block Block from the block editor store.
 * @returns {boolean} True for a group block carrying the FAQ section class.
 */
function isFaqBlock(block) {
    const className = block && block.attributes && block.attributes.className
    return block.name === 'core/group' && typeof className === 'string' && className.split(/\s+/).includes(FAQ_SECTION_CLASS)
}

/**
 * Find the first FAQ section among blocks and their inner blocks.
 *
 * @since 1.0.0
 *
 * @param {Object[]} blocks Blocks from the block editor store.
 * @returns {Object|null} The FAQ section block, or null when the post has none.
 */
function findFaqBlock(blocks) {
    for (const block of Array.isArray(blocks) ? blocks : []) {
        if (isFaqBlock(block)) return block
        const inner = findFaqBlock(block.innerBlocks)
        if (inner) return inner
    }
    return null
}

/**
 * Pattern of the FAQ section in the classic Text tab: the marked div up to its
 * closing tag. The section holds no nested div.
 *
 * @since 1.0.0
 *
 * @type {RegExp}
 */
const FAQ_HTML_PATTERN = new RegExp(`<div class="${FAQ_SECTION_CLASS}">[\\s\\S]*?</div>`)

/**
 * Add the FAQ to the post in the editor open on it, or replace the one it has.
 *
 * A post keeps one FAQ section: when it already has one (inserted before),
 * the new FAQ takes its place; otherwise the FAQ is appended at the end. The
 * block editor gets a FAQ block; the classic editor gets the FAQ markup in
 * the Visual tab (as one undo step) or in the Text tab, whichever shows;
 * Elementor gets it in a Text Editor widget. The
 * post is not saved; the author saves it like any other edit.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post the FAQ is for.
 * @param {Array<{question: string, answer: string}>} pairs Pairs to insert.
 * @param {string} heading Section heading.
 * @returns {string} `replaced` when an existing FAQ section was replaced, `inserted` when the FAQ was appended, or an empty string when nothing was inserted.
 */
export function insertFaq(postId, pairs, heading) {
    if (isElementorEditor(window)) {
        // A header or footer edited in place is not where the post's FAQ goes.
        if (!editsPostOrPage(window)) return ''
        const html = buildFaqHtml(pairs, heading)
        return html ? insertElementorFaq(window, html, FAQ_HTML_PATTERN) : ''
    }
    const wp = window.wp
    if (blockEditorShows(postId)) {
        const block = buildFaqBlock(wp.blocks.createBlock, pairs, heading)
        if (!block) return ''
        const editor = wp.data.dispatch('core/block-editor')
        const existing = findFaqBlock(wp.data.select('core/block-editor').getBlocks())
        if (existing) {
            editor.replaceBlocks(existing.clientId, block)
            return 'replaced'
        }
        editor.insertBlocks(block)
        return 'inserted'
    }

    const content = classicContent(postId)
    const html = buildFaqHtml(pairs, heading)
    if (!content || !html) return ''

    const visual = window.tinymce && typeof window.tinymce.get === 'function' ? window.tinymce.get('content') : null
    if (visual && !visual.isHidden()) {
        let result = 'inserted'
        visual.undoManager.transact(() => {
            const existing = visual.getBody().querySelector(`div.${FAQ_SECTION_CLASS}`)
            if (existing) {
                existing.outerHTML = html
                result = 'replaced'
            } else {
                visual.getBody().insertAdjacentHTML('beforeend', html)
            }
        })
        visual.setDirty(true)
        visual.nodeChanged()
        return result
    }

    if (FAQ_HTML_PATTERN.test(content.value)) {
        content.value = content.value.replace(FAQ_HTML_PATTERN, () => html)
        return 'replaced'
    }
    const current = content.value.replace(/\s+$/, '')
    content.value = current ? `${current}\n\n${html}` : html
    return 'inserted'
}
