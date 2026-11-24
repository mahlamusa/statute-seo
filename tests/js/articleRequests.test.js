/**
 * Tests for the article wizard's requests, JSON answers and section writer.
 *
 * @since 1.0.0
 */
import { describe, expect, it, vi } from 'vitest'
import { parseJsonOutput, readFaqs, readOutline, readResearch, readSeo, readTitles } from '@/js/writing/wizard/articleJson'
import {
    RESEARCH_MAX_CHARS,
    briefInput,
    briefProblem,
    estimateArticle,
    faqRun,
    initialBrief,
    researchRun,
    researchText,
    secondaryKeywords,
    sectionRun,
    seoRun,
    targetWords,
    titlesRun,
} from '@/js/writing/wizard/articleRequests'
import { outlineFrom } from '@/js/writing/wizard/outline'
import { createSectionWriter, sectionHtml } from '@/js/writing/wizard/sectionWriter'

const brief = (changes = {}) => ({ ...initialBrief(), keyword: ' trail shoes ', ...changes })

describe('article JSON answers', () => {
    it('reads JSON with or without a code fence and stray text', () => {
        expect(parseJsonOutput('{"titles":["A"]}')).toEqual({ titles: ['A'] })
        expect(parseJsonOutput('```json\n{"titles":["A"]}\n```')).toEqual({ titles: ['A'] })
        expect(parseJsonOutput('Here you go: {"a":1} Enjoy')).toEqual({ a: 1 })
        expect(() => parseJsonOutput('no json')).toThrow()
        expect(() => parseJsonOutput('[1, 2]')).toThrow()
    })

    it('keeps only well-formed items of each answer', () => {
        expect(readTitles('{"titles":["A"," B ","",3,"C","D","E","F"]}')).toEqual(['A', 'B', 'C', 'D', 'E'])
        expect(readOutline('{"sections":[{"heading":"Fit","subheadings":["Toe",""]},{"heading":""},{"nope":1}]}')).toEqual([{ heading: 'Fit', subheadings: ['Toe'] }])
        expect(readResearch('{"topics":[{"topic":"Grip","sources":[1,"2"]},{"topic":""}],"gaps":["Price"],"questions":["Why?"]}')).toEqual({
            topics: [{ topic: 'Grip', sources: [1] }],
            gaps: ['Price'],
            questions: ['Why?'],
        })
        expect(readSeo('{"title":"T","description":"D","focus_keyword":"k","keywords":["a"],"slug":"t-s"}')).toEqual({
            title: 'T', description: 'D', focusKeyword: 'k', keywords: ['a'], slug: 't-s',
        })
        expect(readSeo('{}')).toEqual({ title: '', description: '', focusKeyword: '', keywords: [], slug: '' })
        expect(readFaqs('{"faqs":[{"question":"Q?","answer":"A."},{"question":"","answer":"x"},{"question":"Q2"}]}')).toEqual([{ question: 'Q?', answer: 'A.' }])
    })
})

describe('article requests', () => {
    it('checks the brief', () => {
        expect(briefProblem(brief({ keyword: ' ' }))).toBe('keyword')
        expect(briefProblem(brief({ keyword: 'x'.repeat(201) }))).toBe('keyword_length')
        expect(briefProblem(brief({ audience: 'x'.repeat(501) }))).toBe('audience_length')
        expect(briefProblem(brief({ length: 'custom', customWords: 200 }))).toBe('custom_words')
        expect(briefProblem(brief())).toBe('')
    })

    it('turns the brief into the fields every action takes', () => {
        expect(secondaryKeywords('a, b,, c ,d,e,f,g,h,i,j,k')).toHaveLength(10)
        expect(briefInput(brief({ secondaryKeywords: 'grip, fit' }))).toEqual({ keyword: 'trail shoes', secondary_keywords: ['grip', 'fit'] })
        expect(briefInput(brief({ audience: ' Runners ', pointOfView: 'second_person' }))).toEqual({
            keyword: 'trail shoes', secondary_keywords: [], audience: 'Runners', point_of_view: 'second_person',
        })
        expect(targetWords(brief({ length: 'long' }))).toBe(2500)
        expect(targetWords(brief({ length: 'custom', customWords: 9000 }))).toBe(4000)
    })

    it('builds each step’s run with the brief, kind and post', () => {
        const research = researchRun(brief({ tier: 'premium', voiceId: 'v1' }), 7)
        expect(research).toMatchObject({ action: 'article.research', kind: 'article', tool: 'article-research', tier: 'standard', post_id: 7, voice_id: 'v1', max_words: 700 })
        expect(research.input).toEqual({ keyword: 'trail shoes', secondary_keywords: [] })

        expect(titlesRun(brief(), 7, '').input).not.toHaveProperty('research')
        expect(titlesRun(brief(), 7, 'notes').input.research).toBe('notes')

        const seo = seoRun(brief(), 7, 'Title', '<h2>Fit</h2><p>Snug &amp; light</p>')
        expect(seo.input).toMatchObject({ title: 'Title', content: 'Fit\nSnug & light' })

        const faq = faqRun(brief(), 7, 'Title', '<p>x</p>', Array.from({ length: 12 }, (item, i) => `Q${i}?`))
        expect(faq.input.questions).toHaveLength(10)
        expect(faq.input.count).toBe(5)
    })

    it('writes the whole article in one run, and continues with what was written', () => {
        const outline = outlineFrom([{ heading: 'Fit' }, { heading: 'Grip' }, { heading: 'Price' }, { heading: 'End' }])
        const first = sectionRun(brief(), 7, 'Title', outline, 'notes')
        expect(first).toMatchObject({ action: 'article.section', tool: 'article-section', max_words: 1500 })
        expect(first.input).toMatchObject({ title: 'Title', start_at: 0, research: 'notes' })
        expect(first.input.outline[0]).toEqual({ heading: 'Fit', subheadings: [], brief: false })
        expect(first.input).not.toHaveProperty('written')

        const resumed = sectionRun(brief(), 7, 'Title', outline, '', 2, '<h2>Fit</h2>')
        expect(resumed.max_words).toBe(750)
        expect(resumed.input).toMatchObject({ start_at: 2, written: '<h2>Fit</h2>' })
        expect(resumed.input).not.toHaveProperty('research')
    })

    it('sends only the ticked sources and the topics they cover', () => {
        const research = {
            sources: [
                { id: 1, url: 'https://a.test', title: 'A', description: 'About A' },
                { id: 2, url: 'https://b.test', title: 'B', description: '' },
            ],
            questions: ['Q1?'],
            summary: { topics: [{ topic: 'Only B', sources: [2] }, { topic: 'Both', sources: [1, 2] }], gaps: ['Gap'], questions: ['Q1?', 'Q2?'] },
        }
        const text = researchText(research, [2])
        expect(text).toContain('[1] A: About A')
        expect(text).not.toContain('Only B')
        expect(text).toContain('- Both [1]')
        expect(text).toContain('- Gap')
        expect(text.match(/Q1\?/g)).toHaveLength(1)
        expect(researchText(null)).toBe('')

        const long = { ...research, summary: { ...research.summary, gaps: Array.from({ length: 2000 }, () => 'x'.repeat(30)) } }
        expect(researchText(long).length).toBe(RESEARCH_MAX_CHARS)
    })

    it('leaves source addresses out of the research text', () => {
        const research = {
            sources: [{ id: 1, url: 'https://www.google.com/url?q=https://a.test&gsessionid=abc', title: 'A', description: 'About A' }],
            questions: [],
            summary: { topics: [], gaps: [], questions: [] },
        }
        const text = researchText(research)
        expect(text).toContain('[1] A: About A')
        expect(text).not.toContain('http')
        expect(text).not.toContain('gsessionid')
    })

    it('estimates the whole article from the writing prices', () => {
        const writing = {
            tiers: {
                standard: { words_per_credit: 1000, input_words_per_credit: 20000, minimum_credits: 1 },
                premium: { words_per_credit: 250, input_words_per_credit: 8000, minimum_credits: 1 },
            },
            research_credits: 3,
            image_credits: 2,
        }
        // Titles, outline, article, SEO and FAQ at their minimum, plus research.
        expect(estimateArticle(writing, brief(), true)).toEqual({ min: 8, max: 9 })
        const premium = estimateArticle(writing, brief({ tier: 'premium', extras: { seo: true, faq: true, links: true, images: true }, imageCount: 3, featuredImage: true }), true)
        // Four images (three sections and the featured one), one option each, at 2 credits per option.
        expect(premium).toEqual({ min: 16, max: 23 })
        expect(estimateArticle(null, brief(), true)).toBeNull()
        expect(estimateArticle({ ...writing, research_credits: null }, brief(), true)).toBeNull()
        expect(estimateArticle({ ...writing, research_credits: null }, brief(), false)).toEqual({ min: 5, max: 6 })
    })
})

describe('section writer', () => {
    it('hands each section to the editor when the next one starts, and the last at the end', () => {
        const insert = vi.fn()
        const writer = createSectionWriter({ insert })

        writer.observe({ type: 'section', index: 0, title: 'Fit & feel' }, '')
        expect(writer.current('<p>Snug')).toEqual({ index: 0, heading: 'Fit & feel', body: '<p>Snug' })
        writer.observe({ type: 'delta', text: 'x' }, '<p>Snug</p>')
        writer.observe({ type: 'section', index: 1, title: 'Grip' }, '<p>Snug</p>')
        expect(insert).toHaveBeenCalledWith({ index: 0, heading: 'Fit & feel', html: '<h2>Fit &amp; feel</h2>\n<p>Snug</p>' })

        writer.finish('<p>Snug</p><p>Stops')
        expect(insert).toHaveBeenLastCalledWith({ index: 1, heading: 'Grip', html: sectionHtml('Grip', '<p>Stops') })
        expect(writer.current('')).toBeNull()

        writer.finish('<p>Snug</p><p>Stops')
        expect(insert).toHaveBeenCalledTimes(2)
    })

    it('leaves a section with no text for a continued run', () => {
        const insert = vi.fn()
        const writer = createSectionWriter({ insert })
        writer.observe({ type: 'section', index: 3, title: 'End' }, '<p>a</p>')
        writer.finish('<p>a</p>  ')
        expect(insert).not.toHaveBeenCalled()
    })
})
