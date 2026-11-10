/**
 * Tests for the FAQ generator block helpers and AI tools entry.
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { buildFaqBlock, canInsertFaq, cleanPairs, escapeHtml, FAQ_SECTION_CLASS } from '@/js/seo-drawer/faq/faqBlocks'

const createBlock = (name, attributes = {}, innerBlocks = []) => ({ name, attributes, innerBlocks })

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
