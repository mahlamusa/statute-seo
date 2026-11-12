/**
 * Tests for the FAQ generator block helpers and AI tools entry.
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { buildFaqBlock, buildFaqHtml, canInsertFaq, cleanPairs, escapeHtml, FAQ_SECTION_CLASS, insertFaq } from '@/js/seo-drawer/faq/faqBlocks'

const createBlock = (name, attributes = {}, innerBlocks = []) => ({ name, attributes, innerBlocks })

/**
 * Stub a classic edit screen for one post.
 *
 * @since 1.0.0
 *
 * @param {number} postId  Post the screen edits.
 * @param {string} content Text of the content textarea.
 * @returns {{ value: string }} The content textarea.
 */
function stubClassicScreen(postId, content = '') {
    const elements = { post_ID: { value: String(postId) }, content: { value: content } }
    vi.stubGlobal('document', {
        body: { classList: { contains: (name) => name === 'post-php' } },
        getElementById: (id) => elements[id] || null,
    })
    return elements.content
}

/**
 * Stub the classic Visual tab editor.
 *
 * @since 1.0.0
 *
 * @param {boolean} hidden Whether the Text tab shows instead.
 * @returns {Object} The editor, with the HTML appended to its body in `appended`.
 */
function stubVisualEditor(hidden) {
    const editor = {
        appended: '',
        isHidden: () => hidden,
        getBody: () => ({ insertAdjacentHTML: (where, html) => { editor.appended += `${where}:${html}` } }),
        undoManager: { transact: vi.fn((callback) => callback()) },
        setDirty: vi.fn(),
        nodeChanged: vi.fn(),
    }
    return editor
}

describe('FAQ blocks', () => {
    afterEach(() => vi.unstubAllGlobals())

    it('escapes HTML in plain text', () => {
        expect(escapeHtml('<script>"a" & \'b\'</script>')).toBe('&lt;script&gt;&quot;a&quot; &amp; &#039;b&#039;&lt;/script&gt;')
    })

    it('keeps only complete, trimmed pairs', () => {
        expect(cleanPairs([
            { question: ' Q1 ', answer: ' A1 ' },
            { question: 'Q2', answer: '  ' },
            { question: '', answer: 'A3' },
            null,
        ])).toEqual([{ question: 'Q1', answer: 'A1' }])
        expect(cleanPairs(undefined)).toEqual([])
    })

    it('builds a marked group of details blocks with escaped text', () => {
        const block = buildFaqBlock(createBlock, [
            { question: 'Is <b> safe?', answer: 'Yes.\n\nReally & truly.' },
            { question: 'Dropped', answer: '' },
        ], 'FAQ')

        expect(block.name).toBe('core/group')
        expect(block.attributes.className).toBe(FAQ_SECTION_CLASS)
        expect(block.innerBlocks).toHaveLength(2)
        expect(block.innerBlocks[0]).toEqual(createBlock('core/heading', { level: 2, content: 'FAQ' }))

        const details = block.innerBlocks[1]
        expect(details.name).toBe('core/details')
        expect(details.attributes.summary).toBe('Is &lt;b&gt; safe?')
        expect(details.innerBlocks.map((p) => p.attributes.content)).toEqual(['Yes.', 'Really &amp; truly.'])
    })

    it('builds nothing without a complete pair', () => {
        expect(buildFaqBlock(createBlock, [{ question: 'Q', answer: '' }], 'FAQ')).toBeNull()
    })

    it('allows inserting only in the block editor open on the post', () => {
        vi.stubGlobal('window', {
            wp: {
                data: { select: () => ({ getCurrentPostId: () => 7 }) },
                blocks: { getBlockType: (name) => (name === 'core/details' ? {} : undefined) },
            },
        })
        expect(canInsertFaq(7)).toBe(true)
        expect(canInsertFaq(8)).toBe(false)

        vi.stubGlobal('window', {})
        expect(canInsertFaq(7)).toBe(false)
    })

    it('builds the classic editor markup with escaped text', () => {
        expect(buildFaqHtml([
            { question: 'Is <b> safe?', answer: 'Yes.\n\nReally & truly.' },
            { question: 'Dropped', answer: '' },
        ], 'FAQ')).toBe([
            `<div class="${FAQ_SECTION_CLASS}">`,
            '<h2>FAQ</h2>',
            '<details><summary>Is &lt;b&gt; safe?</summary>',
            '<p>Yes.</p>',
            '<p>Really &amp; truly.</p>',
            '</details>',
            '</div>',
        ].join('\n'))
        expect(buildFaqHtml([{ question: 'Q', answer: '' }], 'FAQ')).toBe('')
    })

    it('allows inserting in the classic editor open on the post, with or without the visual editor', () => {
        vi.stubGlobal('window', {})
        stubClassicScreen(7)
        expect(canInsertFaq(7)).toBe(true)
        expect(canInsertFaq(8)).toBe(false)

        vi.stubGlobal('document', {
            body: { classList: { contains: () => false } },
            getElementById: () => ({ value: '7' }),
        })
        expect(canInsertFaq(7)).toBe(false)
    })

    it('appends the FAQ in the classic Visual tab as one undo step', () => {
        const editor = stubVisualEditor(false)
        vi.stubGlobal('window', { tinymce: { get: (id) => (id === 'content' ? editor : null) } })
        const textarea = stubClassicScreen(7, '<p>Body</p>')

        expect(insertFaq(7, [{ question: 'Q', answer: 'A' }], 'FAQ')).toBe(true)
        expect(editor.appended).toBe(`beforeend:${buildFaqHtml([{ question: 'Q', answer: 'A' }], 'FAQ')}`)
        expect(editor.undoManager.transact).toHaveBeenCalledOnce()
        expect(editor.setDirty).toHaveBeenCalledWith(true)
        expect(textarea.value).toBe('<p>Body</p>')
    })

    it('appends the FAQ in the classic Text tab or without the visual editor', () => {
        const html = buildFaqHtml([{ question: 'Q', answer: 'A' }], 'FAQ')
        const editor = stubVisualEditor(true)
        vi.stubGlobal('window', { tinymce: { get: () => editor } })
        let textarea = stubClassicScreen(7, 'Body text\n\n')

        expect(insertFaq(7, [{ question: 'Q', answer: 'A' }], 'FAQ')).toBe(true)
        expect(textarea.value).toBe(`Body text\n\n${html}`)
        expect(editor.appended).toBe('')

        vi.stubGlobal('window', {})
        textarea = stubClassicScreen(7)
        expect(insertFaq(7, [{ question: 'Q', answer: 'A' }], 'FAQ')).toBe(true)
        expect(textarea.value).toBe(html)
    })

    it('inserts nothing without a complete pair or an editor on the post', () => {
        vi.stubGlobal('window', {})
        const textarea = stubClassicScreen(7, 'Body')

        expect(insertFaq(7, [{ question: 'Q', answer: '' }], 'FAQ')).toBe(false)
        expect(insertFaq(8, [{ question: 'Q', answer: 'A' }], 'FAQ')).toBe(false)
        expect(textarea.value).toBe('Body')
    })

    it('inserts a FAQ block in the block editor open on the post', () => {
        const insertBlocks = vi.fn()
        vi.stubGlobal('window', {
            wp: {
                data: { select: () => ({ getCurrentPostId: () => 7 }), dispatch: () => ({ insertBlocks }) },
                blocks: { getBlockType: () => ({}), createBlock },
            },
        })

        expect(insertFaq(7, [{ question: 'Q', answer: 'A' }], 'FAQ')).toBe(true)
        expect(insertBlocks).toHaveBeenCalledWith(buildFaqBlock(createBlock, [{ question: 'Q', answer: 'A' }], 'FAQ'))
    })
})

describe('FAQ tool registration', () => {
    afterEach(() => vi.unstubAllGlobals())

    it('registers the faq tool linking to the Posts list', async () => {
        vi.resetModules()
        vi.stubGlobal('window', { statuteSeoConfig: { adminUrl: 'https://example.test/wp-admin/', cloud: { context: {}, tools: [] } } })
        await import('@/js/cloud/tools/faq')
        const { getAiTools } = await import('@/js/cloud/aiTools')

        expect(getAiTools()).toHaveLength(1)
        expect(getAiTools()[0]).toMatchObject({ id: 'faq', action: 'faq', url: 'https://example.test/wp-admin/edit.php' })
    })
})
