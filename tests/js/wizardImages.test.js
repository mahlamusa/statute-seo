/**
 * Tests for the article wizard image slots and placing a section image after its heading.
 *
 * @since 1.0.0
 */
import { describe, expect, it, vi } from 'vitest'
import { initialWizardState } from '@/js/writing/wizard/articleWizard'
import { imageSlots, insertAfterHeading, insertAfterHeadingHtml } from '@/js/writing/wizard/wizardImages'

describe('image slots', () => {
    it('asks for the featured image first, then the first sections', () => {
        const state = initialWizardState()
        state.title = ' Trail shoes '
        state.brief.featuredImage = true
        state.brief.imageCount = 2
        state.brief.keyword = ' trail running shoes '
        state.written = [{ index: 0, heading: 'Fit', html: '<p>A snug   <strong>heel</strong>.</p>' }, { index: 1, heading: 'Grip' }, { index: 2, heading: 'Price' }]

        const slots = imageSlots(state, 6)
        expect(slots.map((slot) => slot.key)).toEqual(['featured', 'section-0', 'section-1'])
        expect(slots[0]).toMatchObject({
            title: 'Trail shoes',
            context: { title: 'Trail shoes', focus_keyword: 'trail running shoes', excerpt: 'A snug heel.' },
            mode: 'scene',
            featured: true,
            status: 'pending',
            promptUsed: '',
        })
        expect(slots[1]).toMatchObject({
            heading: 'Fit',
            title: 'Fit',
            context: { title: 'Trail shoes', section_heading: 'Fit', section_text: 'A snug heel.' },
            mode: 'scene',
            featured: false,
        })
        expect(slots[2].context.section_text).toBe('')

        state.brief.featuredImage = false
        expect(imageSlots(state, 1).map((slot) => slot.key)).toEqual(['section-0'])
    })

    it('makes the featured image a title poster when the brief asks, and section images always scenes', () => {
        const state = initialWizardState()
        state.title = 'Trail shoes'
        state.brief.imageMode = 'poster'
        state.brief.imageCount = 1
        state.written = [{ index: 0, heading: 'Fit', html: '' }]

        expect(imageSlots(state, 6).map((slot) => slot.mode)).toEqual(['poster', 'scene'])
    })
})

describe('insert after heading', () => {
    const img = '<figure class="wp-block-image"><img src="https://e.test/a.jpg" alt="" class="wp-image-3"/></figure>'

    it('adds the HTML after the matching level 2 heading only', () => {
        const content = '<h3>Fit</h3><h2 class="x">Fit &amp; <em>feel</em></h2><p>Snug</p><h2>Grip</h2>'
        expect(insertAfterHeadingHtml(content, 'fit & feel', img)).toBe(`<h3>Fit</h3><h2 class="x">Fit &amp; <em>feel</em></h2>${img}<p>Snug</p><h2>Grip</h2>`)
        expect(insertAfterHeadingHtml(content, 'Price', img)).toBeNull()
    })

    it('inserts blocks after the heading block in the block editor', () => {
        const insertBlocks = vi.fn()
        const env = {
            wp: {
                data: {
                    select: () => ({ getBlocks: () => [{ name: 'core/paragraph', attributes: {} }, { name: 'core/heading', attributes: { level: 2, content: 'Grip' } }] }),
                    dispatch: () => ({ insertBlocks }),
                },
                blocks: { rawHandler: () => ['image-block'] },
            },
        }
        expect(insertAfterHeading('Grip', img, env)).toBe(true)
        expect(insertBlocks).toHaveBeenCalledWith(['image-block'], 2)
        expect(insertAfterHeading('Price', img, env)).toBe(false)
    })

    it('rewrites the classic editor content, visual or text', () => {
        let content = '<h2>Grip</h2><p>x</p>'
        const editor = {
            isHidden: () => false,
            getContent: () => content,
            setContent: (next) => { content = next },
            undoManager: { add: vi.fn() },
            setDirty: vi.fn(),
            save: vi.fn(),
        }
        expect(insertAfterHeading('Grip', img, { tinymce: { get: () => editor } })).toBe(true)
        expect(content).toBe(`<h2>Grip</h2>${img}<p>x</p>`)

        const textarea = { value: '<h2>Grip</h2>' }
        expect(insertAfterHeading('Grip', img, { document: { getElementById: () => textarea } })).toBe(true)
        expect(textarea.value).toBe(`<h2>Grip</h2>${img}`)
    })
})
