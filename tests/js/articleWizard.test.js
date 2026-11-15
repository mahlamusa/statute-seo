/**
 * Tests for the article wizard's state machine.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import {
    addUsage,
    addWrittenSection,
    appendToPost,
    applyBrief,
    articleHtml,
    canContinueWriting,
    canGoBack,
    chosenExtras,
    continueAt,
    extrasToRun,
    finishLinks,
    goBack,
    goNext,
    hasProgress,
    imagesWaitForLinks,
    initialWizardState,
    keptSources,
    linksOpen,
    nextStep,
    researchQuestions,
    setExtra,
    setResearch,
    skipResearch,
    stepProblem,
    toggleSource,
} from '@/js/writing/wizard/articleWizard'
import { outlineFrom } from '@/js/writing/wizard/outline'

const RESEARCH = {
    sources: [
        { id: 1, url: 'https://a.test', title: 'A' },
        { id: 2, url: 'https://b.test', title: 'B' },
    ],
    questions: ['Do I need them?'],
    typicalWords: 1500,
    summary: { topics: [], gaps: [], questions: ['Do I need them?', 'How long do they last?'] },
}

describe('article wizard state machine', () => {
    it('starts at the brief for an empty draft, and asks where to write otherwise', () => {
        expect(initialWizardState().step).toBe('brief')
        expect(initialWizardState({ hasContent: true }).step).toBe('place')
        const published = initialWizardState({ isDraft: false })
        expect(published.step).toBe('place')
        expect(published.canAppend).toBe(false)
        expect(appendToPost(published)).toBe(false)

        const withContent = initialWizardState({ hasContent: true })
        expect(goNext(withContent)).toBe(false)
        expect(appendToPost(withContent)).toBe(true)
        expect(withContent.step).toBe('brief')
    })

    it('needs a focus keyword and a valid custom length before research', () => {
        const state = initialWizardState()
        expect(stepProblem(state)).toBe('keyword')
        expect(nextStep(state)).toBe('brief')

        state.brief.keyword = 'trail shoes'
        state.brief.length = 'custom'
        state.brief.customWords = 5000
        expect(stepProblem(state)).toBe('custom_words')
        state.brief.customWords = 2000
        expect(goNext(state)).toBe(true)
        expect(state.step).toBe('research')
    })

    it('moves on from research with results or with a skip notice', () => {
        const state = initialWizardState()
        state.step = 'research'
        expect(stepProblem(state)).toBe('research')

        skipResearch(state, 'Not available')
        expect(state.researchSkipped).toBe('Not available')
        expect(nextStep(state)).toBe('title')

        setResearch(state, RESEARCH)
        expect(state.researchSkipped).toBe('')
        expect(goNext(state)).toBe(true)
        expect(state.step).toBe('title')
    })

    it('keeps only the ticked sources and merges the questions', () => {
        const state = initialWizardState()
        setResearch(state, RESEARCH)
        toggleSource(state, 2)
        expect(keptSources(state).map((source) => source.id)).toEqual([1])
        toggleSource(state, 2)
        expect(keptSources(state)).toHaveLength(2)
        expect(researchQuestions(state)).toEqual(['Do I need them?', 'How long do they last?'])
        expect(keptSources(initialWizardState())).toEqual([])
    })

    it('needs a title and a complete outline', () => {
        const state = initialWizardState()
        state.step = 'title'
        expect(stepProblem(state)).toBe('title')
        state.title = 'x'.repeat(301)
        expect(stepProblem(state)).toBe('title_length')
        state.title = 'Best trail shoes'
        goNext(state)
        expect(state.step).toBe('outline')
        expect(stepProblem(state)).toBe('empty')
        state.outline = outlineFrom([{ heading: 'Fit' }, { heading: 'Grip' }])
        expect(goNext(state)).toBe(true)
        expect(state.step).toBe('write')
    })

    it('goes back until writing starts, never to the place choice', () => {
        const state = initialWizardState({ hasContent: true })
        appendToPost(state)
        expect(canGoBack(state)).toBe(false)
        state.step = 'research'
        expect(goBack(state)).toBe(true)
        expect(state.step).toBe('brief')
        state.step = 'outline'
        state.writeStatus = 'writing'
        expect(goBack(state)).toBe(false)
        state.step = 'write'
        expect(canGoBack(state)).toBe(false)
    })

    it('moves on from writing once a section is written and the run ended', () => {
        const state = initialWizardState()
        state.step = 'write'
        state.outline = outlineFrom([{ heading: 'Fit' }, { heading: 'Grip' }, { heading: 'Price' }])
        state.writeStatus = 'writing'
        addWrittenSection(state, { index: 0, heading: 'Fit', html: '<h2>Fit</h2>\n<p>a</p>' })
        expect(stepProblem(state)).toBe('write')

        state.writeStatus = 'stopped'
        expect(stepProblem(state)).toBe('')
        expect(continueAt(state)).toBe(1)
        expect(canContinueWriting(state)).toBe(true)

        addWrittenSection(state, { index: 2, heading: 'Price', html: '<h2>Price</h2>\n<p>c</p>' })
        addWrittenSection(state, { index: 1, heading: 'Grip', html: '<h2>Grip</h2>\n<p>b</p>' })
        expect(articleHtml(state)).toBe('<h2>Fit</h2>\n<p>a</p>\n<h2>Grip</h2>\n<p>b</p>\n<h2>Price</h2>\n<p>c</p>')
        expect(continueAt(state)).toBe(3)
        expect(canContinueWriting(state)).toBe(false)

        state.writeStatus = 'done'
        expect(goNext(state)).toBe(true)
        expect(state.step).toBe('extras')
    })

    it('runs the chosen extras in order, links before images, and waits for a running extra', () => {
        const state = initialWizardState()
        state.brief.extras = { seo: true, faq: false, links: true, images: true }
        expect(chosenExtras(state)).toEqual(['seo', 'links', 'images'])

        state.step = 'extras'
        setExtra(state, 'seo', 'running')
        expect(goNext(state)).toBe(false)
        setExtra(state, 'seo', 'done')
        expect(goNext(state)).toBe(true)
        expect(state.step).toBe('summary')
        expect(goNext(state)).toBe(false)
    })

    it('runs the extras before the links review that have not run yet', () => {
        const state = initialWizardState()
        state.brief.extras = { seo: true, faq: true, links: true, images: true }
        expect(extrasToRun(state)).toEqual(['seo', 'faq'])
        setExtra(state, 'seo', 'done')
        expect(extrasToRun(state)).toEqual(['faq'])
        state.brief.extras.links = false
        expect(extrasToRun(state)).toEqual(['faq', 'images'])
    })

    it('opens the links review after the extras before it, and starts the images when it ends', () => {
        const state = initialWizardState()
        state.brief.extras = { seo: true, faq: true, links: true, images: true }
        expect(linksOpen(state)).toBe(false)
        setExtra(state, 'seo', 'done')
        setExtra(state, 'faq', 'running')
        expect(linksOpen(state)).toBe(false)
        setExtra(state, 'faq', 'failed')
        expect(linksOpen(state)).toBe(true)
        expect(imagesWaitForLinks(state)).toBe(true)

        finishLinks(state)
        expect(state.extras.links).toBe('skipped')
        expect(linksOpen(state)).toBe(false)
        setExtra(state, 'images', 'running')
        expect(linksOpen(state)).toBe(false)
        expect(imagesWaitForLinks(state)).toBe(false)

        const linked = initialWizardState()
        linked.brief.extras = { seo: false, faq: false, links: true, images: false }
        setExtra(linked, 'links', 'done')
        expect(linksOpen(linked)).toBe(true)
        expect(imagesWaitForLinks(linked)).toBe(false)
        finishLinks(linked)
        expect(linked.extras.links).toBe('done')
    })

    it('adds every run’s credits and only the article’s words', () => {
        const state = initialWizardState()
        addUsage(state, { words: 120, credits: 1 })
        addUsage(state, { words: 1500, credits: 6 }, true)
        expect(state.credits).toBe(7)
        expect(state.words).toBe(1500)
    })

    it('forgets research, titles and outline made for an earlier brief', () => {
        const state = initialWizardState()
        expect(applyBrief(state, 'a')).toBe(false)
        setResearch(state, RESEARCH)
        state.titles = ['T']
        state.title = 'T'
        state.outline = outlineFrom([{ heading: 'Fit' }])
        expect(applyBrief(state, 'a')).toBe(false)
        expect(state.research).not.toBeNull()
        expect(applyBrief(state, 'b')).toBe(true)
        expect(state).toMatchObject({ research: null, titles: [], title: '', outline: [] })
    })

    it('goes from writing straight to the summary when no extras were chosen', () => {
        const state = initialWizardState()
        Object.assign(state, { step: 'write', written: [{ index: 0, heading: 'A', html: '<h2>A</h2>' }], writeStatus: 'done' })
        state.brief.extras = { seo: false, faq: false, links: false, images: false }
        expect(nextStep(state)).toBe('summary')

        state.brief.extras.faq = true
        expect(nextStep(state)).toBe('extras')
    })

    it('knows when closing would lose work the wizard made', () => {
        const state = initialWizardState()
        expect(hasProgress(state)).toBe(false)
        expect(hasProgress({ ...state, titles: ['A title'] })).toBe(true)
        expect(hasProgress({ ...state, research: RESEARCH })).toBe(true)
        expect(hasProgress({ ...state, credits: 1 })).toBe(true)
    })

    it('keeps the post title when appending to a post with content', () => {
        expect(initialWizardState({ hasContent: true }).keepsTitle).toBe(true)
        expect(initialWizardState().keepsTitle).toBe(false)
    })
})
