/**
 * Tests for the block editor draft sent with Content AI requests.
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { contentAiOverrides, getGutenbergDraft } from '@/js/seo-drawer/useTemplateResolver'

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

describe('getGutenbergDraft', () => {
    afterEach(() => {
        vi.unstubAllGlobals()
    })

    it('is null without wp.data', () => {
        vi.stubGlobal('window', {})

        expect(getGutenbergDraft()).toBeNull()
    })

    it('is null without an editor store', () => {
        vi.stubGlobal('window', { wp: { data: { select: () => undefined } } })

        expect(getGutenbergDraft()).toBeNull()
    })

    it('is null when the editor has no post open', () => {
        stubEditor(0)

        expect(getGutenbergDraft()).toBeNull()
    })

    it('reads the unsaved draft from the block editor', () => {
        stubEditor(7)

        expect(getGutenbergDraft()).toEqual({
            post_title: 'Draft title',
            post_content: '<p>Draft body.</p>',
            post_slug: 'draft-slug',
        })
    })
})

describe('contentAiOverrides', () => {
    afterEach(() => {
        vi.unstubAllGlobals()
    })

    it('sends only the focus keywords without a block editor', () => {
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
})
