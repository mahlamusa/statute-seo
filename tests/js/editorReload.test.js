/**
 * Tests for the drawer editor reload decision.
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { editorReloadAction, saveBlockEditorPost, saveFirstAction } from '@/js/seo-drawer/editorReload'

/**
 * Stub the admin page globals.
 *
 * @param {Object}        page             Page shape.
 * @param {string}        page.pagenow     Value of window.pagenow.
 * @param {string[]}      page.bodyClasses Classes on the body element.
 * @param {Object|null}   page.editor      Block editor post ID and dirty flag, or null without a block editor.
 * @param {boolean|null}  page.classicChanged Whether the classic editor reports unsaved edits, or null without the autosave script.
 * @param {Function}      page.savePost    Block editor savePost action.
 * @returns {void}
 */
function stubPage({ pagenow = '', bodyClasses = [], editor = null, classicChanged = null, savePost = vi.fn() }) {
    const coreEditor = editor
        ? { getCurrentPostId: () => editor.postId, isEditedPostDirty: () => editor.dirty }
        : undefined
    vi.stubGlobal('window', {
        pagenow,
        wp: {
            data: {
                select: (name) => (name === 'core/editor' ? coreEditor : undefined),
                dispatch: (name) => (name === 'core/editor' ? { savePost } : undefined),
            },
            autosave: classicChanged === null ? undefined : { server: { postChanged: () => classicChanged } },
        },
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

describe('saveFirstAction', () => {
    afterEach(() => {
        vi.unstubAllGlobals()
    })

    it('asks to save when the block editor holds unsaved edits of the post', () => {
        stubPage({ bodyClasses: ['post-php'], editor: { postId: 42, dirty: true } })

        expect(saveFirstAction('42', false)).toBe('save')
    })

    it('lets the optimize go ahead when the block editor and drawer are saved', () => {
        stubPage({ bodyClasses: ['post-php'], editor: { postId: 42, dirty: false } })

        expect(saveFirstAction(42, false)).toBe('')
    })

    it('asks to save when only the drawer holds unsaved edits', () => {
        stubPage({ bodyClasses: ['post-php'], editor: { postId: 42, dirty: false } })

        expect(saveFirstAction(42, true)).toBe('save')
    })

    it('ignores unsaved edits of another post in the block editor', () => {
        stubPage({ bodyClasses: ['post-php'], editor: { postId: 7, dirty: true } })

        expect(saveFirstAction(42, false)).toBe('')
    })

    it('asks the user to save the classic editor by hand', () => {
        stubPage({ bodyClasses: ['post-php'], classicChanged: true })

        expect(saveFirstAction(42, true)).toBe('manual')
    })

    it('lets the optimize go ahead from a saved classic editor', () => {
        stubPage({ bodyClasses: ['post-php'], classicChanged: false })

        expect(saveFirstAction(42, false)).toBe('')
    })

    it('lets the optimize go ahead on a classic screen without the autosave script', () => {
        stubPage({ bodyClasses: ['post-php'] })

        expect(saveFirstAction(42, false)).toBe('')
    })
})

describe('saveBlockEditorPost', () => {
    afterEach(() => {
        vi.unstubAllGlobals()
    })

    it('saves the block editor post and waits for the save', async () => {
        let finish
        const savePost = vi.fn(() => new Promise((resolve) => { finish = resolve }))
        stubPage({ bodyClasses: ['post-php'], editor: { postId: 42, dirty: true }, savePost })

        let done = false
        const saving = saveBlockEditorPost(42).then(() => { done = true })
        await Promise.resolve()
        expect(savePost).toHaveBeenCalledOnce()
        expect(done).toBe(false)

        finish()
        await saving
        expect(done).toBe(true)
    })

    it('does not save a block editor without unsaved edits', async () => {
        const savePost = vi.fn()
        stubPage({ bodyClasses: ['post-php'], editor: { postId: 42, dirty: false }, savePost })

        await saveBlockEditorPost(42)

        expect(savePost).not.toHaveBeenCalled()
    })

    it('does not save a block editor open on another post', async () => {
        const savePost = vi.fn()
        stubPage({ bodyClasses: ['post-php'], editor: { postId: 7, dirty: true }, savePost })

        await saveBlockEditorPost(42)

        expect(savePost).not.toHaveBeenCalled()
    })
})
