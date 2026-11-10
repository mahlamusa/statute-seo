/**
 * Tests for the drawer editor reload decision.
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { editorReloadAction } from '@/js/seo-drawer/editorReload'

/**
 * Stub the admin page globals.
 *
 * @param {Object}        page             Page shape.
 * @param {string}        page.pagenow     Value of window.pagenow.
 * @param {string[]}      page.bodyClasses Classes on the body element.
 * @param {Object|null}   page.editor      Block editor post ID and dirty flag, or null without a block editor.
 * @returns {void}
 */
function stubPage({ pagenow = '', bodyClasses = [], editor = null }) {
    const coreEditor = editor
        ? { getCurrentPostId: () => editor.postId, isEditedPostDirty: () => editor.dirty }
        : undefined
    vi.stubGlobal('window', {
        pagenow,
        wp: { data: { select: (name) => (name === 'core/editor' ? coreEditor : undefined) } },
    })
    vi.stubGlobal('document', { body: { classList: { contains: (name) => bodyClasses.includes(name) } } })
}

describe('editorReloadAction', () => {
    afterEach(() => {
        vi.unstubAllGlobals()
    })

    it('counts a new custom post type post in the block editor as an editor', () => {
        stubPage({ pagenow: 'product', bodyClasses: ['post-new-php'], editor: { postId: 42, dirty: false } })

        expect(editorReloadAction(42, false)).toBe('reload')
    })

    it('asks to reload when the block editor holds unsaved edits', () => {
        stubPage({ pagenow: 'post', bodyClasses: ['post-php'], editor: { postId: 42, dirty: true } })

        expect(editorReloadAction(42, false)).toBe('hint')
    })

    it('matches the post ID whether it arrives as a number or a string', () => {
        stubPage({ pagenow: 'page', bodyClasses: ['post-php'], editor: { postId: 42, dirty: false } })

        expect(editorReloadAction('42', false)).toBe('reload')
    })

    it('asks to reload when the drawer holds unsaved edits, so the reload does not throw them away', () => {
        stubPage({ pagenow: 'post', bodyClasses: ['post-php'], editor: { postId: 42, dirty: false } })

        expect(editorReloadAction(42, true)).toBe('hint')
    })

    it('ignores a block editor open on another post', () => {
        stubPage({ pagenow: 'post', bodyClasses: ['post-php'], editor: { postId: 7, dirty: false } })

        expect(editorReloadAction(42, false)).toBe('')
    })

    it('asks to reload on the classic new post screen', () => {
        stubPage({ pagenow: 'product', bodyClasses: ['post-new-php'] })

        expect(editorReloadAction(42, false)).toBe('hint')
    })

    it('asks to reload on the classic edit screen', () => {
        stubPage({ pagenow: 'post', bodyClasses: ['post-php'] })

        expect(editorReloadAction(42, false)).toBe('hint')
    })

    it('does nothing on a screen without an editor', () => {
        stubPage({ pagenow: 'edit-post', bodyClasses: ['edit-php'] })

        expect(editorReloadAction(42, false)).toBe('')
    })
})
