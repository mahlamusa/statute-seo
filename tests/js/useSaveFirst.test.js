/**
 * Tests for holding an action back until the post editor's edits are saved.
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { useSaveFirst } from '@/js/seo-drawer/useSaveFirst'

/**
 * Stub the admin page globals.
 *
 * @param {Object}       page                Page shape.
 * @param {string[]}     page.bodyClasses    Classes on the body element.
 * @param {Object|null}  page.editor         Block editor post ID and dirty flag, or null without a block editor.
 * @param {boolean|null} page.classicChanged Whether the classic editor reports unsaved edits, or null without the autosave script.
 * @param {Function}     page.savePost       Block editor savePost action.
 * @returns {void}
 */
function stubPage({ bodyClasses = [], editor = null, classicChanged = null, savePost = vi.fn() }) {
    const coreEditor = editor
        ? { getCurrentPostId: () => editor.postId, isEditedPostDirty: () => editor.dirty }
        : undefined
    vi.stubGlobal('window', {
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

describe('useSaveFirst', () => {
    afterEach(() => {
        vi.unstubAllGlobals()
    })

    it('lets the action run at once when the block editor has nothing unsaved', () => {
        stubPage({ bodyClasses: ['post-php'], editor: { postId: 42, dirty: false } })
        const saveFirst = useSaveFirst()

        expect(saveFirst.guard(42, vi.fn())).toBe(true)
        expect(saveFirst.state.action).toBe('')
    })

    it('lets the action run at once on a page without a post editor', () => {
        stubPage({ bodyClasses: ['toplevel_page_statute-seo'] })
        const saveFirst = useSaveFirst()

        expect(saveFirst.guard(42, vi.fn())).toBe(true)
    })

    it('holds the action behind the save prompt when the block editor holds unsaved edits', () => {
        stubPage({ bodyClasses: ['post-php'], editor: { postId: 42, dirty: true } })
        const saveFirst = useSaveFirst()
        const proceed = vi.fn()

        expect(saveFirst.guard(42, proceed)).toBe(false)
        expect(saveFirst.state.action).toBe('save')
        expect(proceed).not.toHaveBeenCalled()
    })

    it('asks the user to click Update when the classic editor holds unsaved edits', () => {
        stubPage({ bodyClasses: ['post-php'], classicChanged: true })
        const saveFirst = useSaveFirst()

        expect(saveFirst.guard(42, vi.fn())).toBe(false)
        expect(saveFirst.state.action).toBe('manual')
    })

    it('saves the block editor post, then runs the held action', async () => {
        const editor = { postId: 42, dirty: true }
        const savePost = vi.fn(async () => {
            editor.dirty = false
        })
        stubPage({ bodyClasses: ['post-php'], editor, savePost })
        const saveFirst = useSaveFirst()
        const proceed = vi.fn()
        saveFirst.guard(42, proceed)

        await saveFirst.saveAndContinue()

        expect(savePost).toHaveBeenCalledTimes(1)
        expect(proceed).toHaveBeenCalledTimes(1)
        expect(saveFirst.state.action).toBe('')
        expect(saveFirst.state.saving).toBe(false)
    })

    it('keeps the prompt and shows an error when the save leaves edits unsaved', async () => {
        const savePost = vi.fn(async () => {
            throw new Error('refused')
        })
        stubPage({ bodyClasses: ['post-php'], editor: { postId: 42, dirty: true }, savePost })
        const saveFirst = useSaveFirst()
        const proceed = vi.fn()
        saveFirst.guard(42, proceed)

        await saveFirst.saveAndContinue()

        expect(proceed).not.toHaveBeenCalled()
        expect(saveFirst.state.action).toBe('save')
        expect(saveFirst.state.error).not.toBe('')
    })

    it('drops the held action when reset, for example after another post opens', async () => {
        let finishSave
        const editor = { postId: 42, dirty: true }
        const savePost = vi.fn(() => new Promise((resolve) => {
            finishSave = () => {
                editor.dirty = false
                resolve()
            }
        }))
        stubPage({ bodyClasses: ['post-php'], editor, savePost })
        const saveFirst = useSaveFirst()
        const proceed = vi.fn()
        saveFirst.guard(42, proceed)

        const saving = saveFirst.saveAndContinue()
        saveFirst.reset()
        finishSave()
        await saving

        expect(proceed).not.toHaveBeenCalled()
        expect(saveFirst.state.action).toBe('')
    })
})
