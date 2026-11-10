/**
 * Tests for the block and classic editor draft sent with Content AI requests.
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { contentAiOverrides, getEditorDraft } from '@/js/seo-drawer/useTemplateResolver'

/**
 * Stub a block editor store holding a post.
 *
 * @param {number} postId Current post ID, 0 when no post is open.
 * @returns {void}
 */
function stubEditor(postId) {
    const edited = { title: 'Draft title', content: '<p>Draft body.</p>', slug: 'draft-slug' }
    const editor = {
        getCurrentPostId: () => postId,
        getEditedPostAttribute: (key) => edited[key],
        getCurrentPostAttribute: () => 'saved',
    }
    vi.stubGlobal('window', { wp: { data: { select: (store) => (store === 'core/editor' ? editor : undefined) } } })
}

/**
 * Stub a classic edit screen: the title, content and slug fields, plus
 * TinyMCE when the visual editor is loaded.
 *
 * The textarea holds different text from TinyMCE so a test can tell which
 * source the draft came from.
 *
 * @param {Object}       options             Screen setup.
 * @param {boolean|null} options.visual      True for the Visual tab, false for the Text tab, null without TinyMCE.
 * @param {boolean}      options.withContent False for a post type without the content editor.
 * @returns {void}
 */
function stubClassic({ visual = null, withContent = true } = {}) {
    const fields = {
        title: { value: 'Classic title' },
        post_name: { value: 'classic-slug' },
    }
    if (withContent) {
        fields.content = { value: 'Text tab body.' }
    }
    const win = { document: { getElementById: (id) => fields[id] || null } }
    if (visual !== null) {
        const tinyEditor = { isHidden: () => !visual, getContent: () => '<p>Visual body.</p>' }
        win.tinymce = { get: (id) => (id === 'content' ? tinyEditor : null) }
    }
    vi.stubGlobal('window', win)
}

describe('getEditorDraft', () => {
    afterEach(() => {
        vi.unstubAllGlobals()
    })

    it('is null without wp.data', () => {
        vi.stubGlobal('window', {})

        expect(getEditorDraft()).toBeNull()
    })

    it('is null without an editor store', () => {
        vi.stubGlobal('window', { wp: { data: { select: () => undefined } } })

        expect(getEditorDraft()).toBeNull()
    })

    it('is null when the editor has no post open', () => {
        stubEditor(0)

        expect(getEditorDraft()).toBeNull()
    })

    it('reads the unsaved draft from the block editor', () => {
        stubEditor(7)

        expect(getEditorDraft()).toEqual({
            post_title: 'Draft title',
            post_content: '<p>Draft body.</p>',
            post_slug: 'draft-slug',
        })
    })

    it('is null on a screen without the classic title field', () => {
        vi.stubGlobal('window', { document: { getElementById: () => null } })

        expect(getEditorDraft()).toBeNull()
    })

    it('reads TinyMCE content in the classic Visual tab', () => {
        stubClassic({ visual: true })

        expect(getEditorDraft()).toEqual({
            post_title: 'Classic title',
            post_content: '<p>Visual body.</p>',
            post_slug: 'classic-slug',
        })
    })

    it('reads the textarea in the classic Text tab', () => {
        stubClassic({ visual: false })

        expect(getEditorDraft()).toEqual({
            post_title: 'Classic title',
            post_content: 'Text tab body.',
            post_slug: 'classic-slug',
        })
    })

    it('reads the textarea when TinyMCE is not loaded', () => {
        stubClassic()

        expect(getEditorDraft().post_content).toBe('Text tab body.')
    })

    it('sends empty content for a classic post type without the content editor', () => {
        stubClassic({ withContent: false })

        expect(getEditorDraft().post_content).toBe('')
    })
})

describe('contentAiOverrides', () => {
    afterEach(() => {
        vi.unstubAllGlobals()
    })

    it('sends only the focus keywords without an editor', () => {
        vi.stubGlobal('window', {})

        expect(contentAiOverrides(['seo'], false)).toEqual({ focus_keywords: ['seo'] })
    })

    it('sends the draft, the focus keywords and force in the block editor', () => {
        stubEditor(7)

        expect(contentAiOverrides(['seo', 'wordpress'], true)).toEqual({
            post_title: 'Draft title',
            post_content: '<p>Draft body.</p>',
            post_slug: 'draft-slug',
            focus_keywords: ['seo', 'wordpress'],
            force: true,
        })
    })

    it('sends the on-screen draft in the classic editor', () => {
        stubClassic({ visual: true })

        expect(contentAiOverrides(['seo'], false)).toEqual({
            post_title: 'Classic title',
            post_content: '<p>Visual body.</p>',
            post_slug: 'classic-slug',
            focus_keywords: ['seo'],
        })
    })
})
