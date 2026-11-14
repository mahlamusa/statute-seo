/**
 * Tests for the chat turn input, the failing checks, and the reply targets.
 *
 * @since 1.0.0
 */
import { describe, expect, it, vi } from 'vitest'
import { CHAT_LIMITS, buildChatInput, clip, failingChecks, historyForCloud, jsonBytes, replyAsField, replyTargets } from '@/js/writing/chatContext'

const bytes = jsonBytes

describe('buildChatInput', () => {
    it('sends the post context and leaves out empty fields', () => {
        const input = buildChatInput({
            message: '  Why is my SEO score low?  ',
            title: 'Trail shoes',
            content: 'Body text',
            currentSection: '',
            focusKeyword: 'trail shoes',
            failingChecks: ['Keyword in title'],
            siteName: 'Run Shop',
            siteTagline: '',
            history: [],
        })

        expect(input).toEqual({
            message: 'Why is my SEO score low?',
            title: 'Trail shoes',
            content: 'Body text',
            focus_keyword: 'trail shoes',
            failing_checks: ['Keyword in title'],
            site_name: 'Run Shop',
        })
    })

    it('keeps each field within the Statute Cloud limits', () => {
        const input = buildChatInput({
            message: 'x'.repeat(5000),
            title: 't'.repeat(400),
            focusKeyword: 'k'.repeat(300),
            failingChecks: Array.from({ length: 40 }, (_, i) => `check ${i} ${'c'.repeat(300)}`),
            siteName: 's'.repeat(300),
            siteTagline: 'g'.repeat(400),
        })

        expect(input.message).toHaveLength(CHAT_LIMITS.message)
        expect(input.title).toHaveLength(CHAT_LIMITS.title)
        expect(input.focus_keyword).toHaveLength(CHAT_LIMITS.focusKeyword)
        expect(input.failing_checks).toHaveLength(30)
        expect(input.failing_checks[0]).toHaveLength(CHAT_LIMITS.failingCheck)
        expect(input.site_name).toHaveLength(CHAT_LIMITS.siteName)
        expect(input.site_tagline).toHaveLength(CHAT_LIMITS.siteTagline)
    })

    it('cuts the post first when the turn is larger than the ticket route accepts', () => {
        const history = Array.from({ length: 4 }, (_, i) => ({ role: i % 2 ? 'assistant' : 'user', content: `m${i}` }))
        const input = buildChatInput({ message: 'Hi', content: 'é'.repeat(150000), currentSection: 'section', history }, 100000)

        expect(bytes(input)).toBeLessThanOrEqual(100000)
        expect(input.content.length).toBeGreaterThan(10000)
        expect(input.current_section).toBe('section')
        expect(input.messages).toHaveLength(4)
    })

    it('drops the oldest messages when the post and section are not enough', () => {
        const history = Array.from({ length: 20 }, (_, i) => ({ role: i % 2 ? 'assistant' : 'user', content: `${i} ${'w'.repeat(9000)}` }))
        const input = buildChatInput({ message: 'Hi', content: 'body', currentSection: 'section', history }, 50000)

        expect(bytes(input)).toBeLessThanOrEqual(50000)
        expect(input.content).toBeUndefined()
        expect(input.current_section).toBeUndefined()
        expect(input.messages.length).toBeLessThan(20)
        expect(input.messages[input.messages.length - 1].content.startsWith('19 ')).toBe(true)
    })
})

describe('jsonBytes', () => {
    it('counts like PHP wp_json_encode: non-ASCII as \\u escapes and slashes escaped', () => {
        // strlen( wp_json_encode( array( 'a' => 'жж/😀' ) ) ) is 34 in PHP.
        expect(jsonBytes({ a: 'жж/😀' })).toBe(34)
        expect(jsonBytes({ a: 'abc' })).toBe(11)
    })
})

describe('historyForCloud', () => {
    it('keeps the last 20 messages with only role and content', () => {
        const messages = Array.from({ length: 25 }, (_, i) => ({ id: i, role: i % 2 ? 'assistant' : 'user', content: `m${i}`, run_id: 3 }))
        messages.push({ role: 'system', content: 'no' }, { role: 'user', content: '   ' })

        const history = historyForCloud(messages)

        expect(history).toHaveLength(20)
        expect(history[0]).toEqual({ role: 'assistant', content: 'm5' })
        expect(history[19]).toEqual({ role: 'user', content: 'm24' })
    })

    it('cuts long messages', () => {
        expect(historyForCloud([{ role: 'user', content: 'a'.repeat(12000) }])[0].content).toHaveLength(CHAT_LIMITS.messageContent)
    })
})

describe('failingChecks', () => {
    it('lists the labels of checks that fail or warn, once each', () => {
        const items = [
            { status: 'fail', label: 'Keyword in title' },
            { status: 'warning', label: 'Content length' },
            { status: 'info', label: 'Note' },
            { status: 'fail', label: 'Keyword in title' },
            { status: 'warning', message: 'Only a message' },
        ]

        expect(failingChecks(items)).toEqual(['Keyword in title', 'Content length', 'Only a message'])
        expect(failingChecks(null)).toEqual([])
    })
})

describe('replyTargets', () => {
    const fits = { characters: 50, fitsSeoTitle: true, fitsMetaDescription: true }

    it('offers a field only when the reply fits it and the user asked for it', () => {
        expect(replyTargets(fits, 'Write an SEO title for this post')).toEqual({ seoTitle: true, metaDescription: false })
        expect(replyTargets(fits, 'Give me a meta description')).toEqual({ seoTitle: false, metaDescription: true })
        expect(replyTargets(fits, 'Suggest headings I am missing')).toEqual({ seoTitle: false, metaDescription: false })
        expect(replyTargets({ ...fits, fitsSeoTitle: false }, 'A better title?')).toEqual({ seoTitle: false, metaDescription: false })
        expect(replyTargets(null, 'A title and a description')).toEqual({ seoTitle: false, metaDescription: false })
    })
})

describe('replyAsField and clip', () => {
    it('makes a one line value without wrapping quotes or tags', () => {
        expect(replyAsField('<p>"Trail Shoes:\n A Guide"</p>')).toBe('Trail Shoes: A Guide')
    })

    it('cuts on whole characters', () => {
        expect(clip('😀😀😀', 2)).toBe('😀😀')
        expect(clip(undefined, 2)).toBe('')
    })
})

describe('replyHtml', () => {
    it('passes an HTML reply through the sanitizer as HTML', async () => {
        const { replyHtml } = await import('@/js/writing/chatContext')
        const sanitize = vi.fn((html) => `[clean]${html}`)
        const html = replyHtml('<p>Use <strong>XML sitemaps</strong>.</p>', sanitize)
        expect(sanitize).toHaveBeenCalledWith('<p>Use <strong>XML sitemaps</strong>.</p>')
        expect(html).toBe('[clean]<p>Use <strong>XML sitemaps</strong>.</p>')
    })

    it('turns plain text and list markers into paragraphs and lists before sanitizing', async () => {
        const { replyHtml } = await import('@/js/writing/chatContext')
        const sanitize = vi.fn((html) => html)
        const html = replyHtml('First paragraph.\n\n- one\n- two', sanitize)
        expect(html).toContain('<p>First paragraph.</p>')
        expect(html).toMatch(/<ul>[\s\S]*<li>one<\/li>/)
        expect(sanitize).toHaveBeenCalledTimes(1)
    })

    it('returns nothing for an empty reply', async () => {
        const { replyHtml } = await import('@/js/writing/chatContext')
        const sanitize = vi.fn()
        expect(replyHtml('   ', sanitize)).toBe('')
        expect(sanitize).not.toHaveBeenCalled()
    })
})
