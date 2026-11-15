/**
 * Tests for the article wizard's draft, launcher and Posts list button.
 *
 * @since 1.0.0
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { editedPost, newDraftUrl, reloadContent, saveDraft, setPostSlug, setPostTitle, takeWizardFlag } from '@/js/writing/wizard/articleDraft'
import { installAddNewWithAi } from '@/js/writing/wizard/addNewWithAi'
import { openWizardWhenRequested } from '@/js/writing/wizard/wizardLauncher'

/**
 * A fake form field.
 *
 * @param {string} value Value.
 * @returns {Object} Element.
 */
function fieldOf(value) {
    return { value, events: [], dispatchEvent(event) { this.events.push(event.type) }, classList: { add: vi.fn() } }
}

/**
 * A block editor page.
 *
 * @param {Object} post `status` and `content`.
 * @returns {Object} `window` stand-in with the dispatch spies.
 */
function blockEnv({ status = 'auto-draft', content = '', failed = false } = {}) {
    const editorDispatch = { editPost: vi.fn(), savePost: vi.fn(async () => {}), resetEditorBlocks: vi.fn() }
    const select = {
        getCurrentPostId: () => 12,
        getCurrentPostType: () => 'page',
        getEditedPostAttribute: (key) => (key === 'status' ? status : ''),
        getEditedPostContent: () => content,
        didPostSaveRequestFail: () => failed,
    }
    return {
        editorDispatch,
        wp: {
            data: { select: (store) => (store === 'core/editor' ? select : null), dispatch: () => editorDispatch },
            blocks: { parse: vi.fn((html) => [{ html }]) },
        },
        location: { href: 'https://site.test/wp-admin/post.php?post=12&action=edit' },
    }
}

/**
 * A classic editor page.
 *
 * @param {Object} fields Field values by element ID.
 * @param {Object|null} visual TinyMCE editor of the Visual tab, or null.
 * @returns {Object} `window` stand-in with the elements.
 */
function classicEnv(fields, visual = null) {
    const elements = Object.fromEntries(Object.entries(fields).map(([id, value]) => [id, fieldOf(value)]))
    return {
        elements,
        tinymce: visual ? { get: () => visual } : undefined,
        document: { getElementById: (id) => elements[id] || null },
        Event: class { constructor(type) { this.type = type } },
        location: { href: 'https://site.test/wp-admin/post.php?post=5&action=edit' },
    }
}

let calls

beforeEach(() => {
    calls = []
    globalThis.window = { statuteSeoDrawer: { restUrl: 'https://site.test/wp-json/statute-seo/v1/', nonce: 'n' } }
    globalThis.fetch = vi.fn(async (url, init = {}) => {
        calls.push({ url, init })
        return { ok: true, status: 200, json: async () => ({ id: 5, content: '<p>Linked</p>', status: 'draft' }) }
    })
})

afterEach(() => {
    delete globalThis.window
    delete globalThis.fetch
})

describe('article draft', () => {
    it('reads the post of the block editor', () => {
        expect(editedPost(blockEnv({ content: '<!-- wp:paragraph --><p>x</p>' }))).toEqual({ editor: 'block', postId: 12, postType: 'page', isDraft: true, hasContent: true, canLink: true })
        expect(editedPost(blockEnv({ status: 'publish' })).isDraft).toBe(false)
    })

    it('reads the post of the classic editor, and nothing without an editor', () => {
        const env = classicEnv({ post_ID: '5', post_type: 'post', original_post_status: 'draft', content: '' }, { isHidden: () => false, getContent: () => '<p>Hi</p>' })
        expect(editedPost(env)).toEqual({ editor: 'classic', postId: 5, postType: 'post', isDraft: true, hasContent: true, canLink: true })
        expect(editedPost(classicEnv({}))).toBeNull()
    })

    it('sets the title and slug in either editor', () => {
        const block = blockEnv()
        setPostTitle('T', block)
        setPostSlug('t-s', block)
        expect(block.editorDispatch.editPost.mock.calls).toEqual([[{ title: 'T' }], [{ slug: 't-s' }]])

        const classic = classicEnv({ post_ID: '5', title: '', post_name: '', 'title-prompt-text': '' })
        setPostTitle('T', classic)
        setPostSlug('t-s', classic)
        expect(classic.elements.title.value).toBe('T')
        expect(classic.elements.title.events).toEqual(['input', 'change'])
        expect(classic.elements['title-prompt-text'].classList.add).toHaveBeenCalledWith('screen-reader-text')
        expect(classic.elements.post_name.value).toBe('t-s')
    })

    it('saves a block editor draft through the editor, and refuses a published post', async () => {
        const env = blockEnv()
        await saveDraft({ postId: 12 }, env)
        expect(env.editorDispatch.savePost).toHaveBeenCalledOnce()

        await expect(saveDraft({ postId: 12 }, blockEnv({ status: 'publish' }))).rejects.toMatchObject({ payload: { code: 'not_a_draft' } })
        await expect(saveDraft({ postId: 12 }, blockEnv({ failed: true }))).rejects.toThrow()
    })

    it('saves a classic draft through the draft route', async () => {
        const visual = { isHidden: () => false, getContent: () => '<h2>Fit</h2>', setDirty: vi.fn() }
        const env = classicEnv({ post_ID: '5', title: 'T' }, visual)

        await saveDraft({ postId: 5, slug: 't-s' }, env)

        expect(calls[0].url).toBe('https://site.test/wp-json/statute-seo/v1/write/article/draft/5')
        expect(JSON.parse(calls[0].init.body)).toEqual({ title: 'T', content: '<h2>Fit</h2>', slug: 't-s' })
        expect(visual.setDirty).toHaveBeenCalledWith(false)
    })

    it('tells autosave the classic post is saved, so leaving the page does not warn', async () => {
        const visual = { isHidden: () => false, getContent: () => '<h2>Fit</h2>', setDirty: vi.fn() }
        const env = classicEnv({ post_ID: '5', title: 'T' }, visual)
        const trigger = vi.fn()
        env.jQuery = vi.fn(() => ({ trigger }))
        env.wpCookies = { set: vi.fn() }

        await saveDraft({ postId: 5 }, env)

        expect(env.wpCookies.set).toHaveBeenCalledWith('wp-saving-post', '5-saved', 86400)

        expect(env.jQuery).toHaveBeenCalledWith(env.document)
        expect(trigger).toHaveBeenCalledWith('tinymce-editor-init.autosave', [visual])
    })

    it('tells autosave the classic post is saved from the Text tab, without copying the hidden Visual tab', async () => {
        const hidden = { isHidden: () => true, setDirty: vi.fn(), save: vi.fn() }
        const env = classicEnv({ post_ID: '5', title: 'T', content: '<h2>Fit</h2>' }, hidden)
        const trigger = vi.fn()
        env.jQuery = vi.fn(() => ({ trigger }))
        env.wpCookies = { set: vi.fn() }

        await saveDraft({ postId: 5 }, env)

        expect(JSON.parse(calls[0].init.body)).toEqual({ title: 'T', content: '<h2>Fit</h2>' })
        expect(hidden.setDirty).toHaveBeenCalledWith(false)
        expect(env.wpCookies.set).toHaveBeenCalledWith('wp-saving-post', '5-saved', 86400)
        const [event, [editor]] = trigger.mock.calls[0]
        expect(event).toBe('tinymce-editor-init.autosave')
        expect(editor).not.toBe(hidden)
        expect(editor.id).toBe('content')
        editor.save()
        expect(hidden.save).not.toHaveBeenCalled()
        expect(env.elements.content.value).toBe('<h2>Fit</h2>')
    })

    it('takes the saved content back into either editor', async () => {
        const block = blockEnv()
        await reloadContent(12, block)
        expect(block.wp.blocks.parse).toHaveBeenCalledWith('<p>Linked</p>')
        expect(block.editorDispatch.resetEditorBlocks).toHaveBeenCalledWith([{ html: '<p>Linked</p>' }])
        expect(block.editorDispatch.savePost).toHaveBeenCalledOnce()

        const visual = { isHidden: () => false, setContent: vi.fn(), setDirty: vi.fn() }
        const classic = classicEnv({ post_ID: '5', content: '' }, visual)
        await reloadContent(5, classic)
        expect(visual.setContent).toHaveBeenCalledWith('<p>Linked</p>')
        expect(classic.elements.content.value).toBe('<p>Linked</p>')
    })

    it('builds the new draft address and reads the wizard flag once', () => {
        const env = { location: { href: 'https://site.test/wp-admin/edit.php?post_type=page' }, history: { state: null, replaceState: vi.fn() } }
        expect(newDraftUrl('page', env)).toBe('https://site.test/wp-admin/post-new.php?post_type=page&statute_seo_wizard=1')
        expect(newDraftUrl('post', env)).toBe('https://site.test/wp-admin/post-new.php?statute_seo_wizard=1')

        expect(takeWizardFlag(env)).toBe(false)
        env.location.href = 'https://site.test/wp-admin/post-new.php?statute_seo_wizard=1'
        expect(takeWizardFlag(env)).toBe(true)
        expect(env.history.replaceState).toHaveBeenCalledWith(null, '', 'https://site.test/wp-admin/post-new.php')
    })
})

describe('wizard launcher and Posts list button', () => {
    it('opens the wizard once the editor knows its post', async () => {
        let ready = false
        const open = vi.fn(() => ready)
        const wait = vi.fn(async () => { ready = true })

        expect(await openWizardWhenRequested({ taken: () => false, open, wait })).toBe(false)
        expect(open).not.toHaveBeenCalled()
        expect(await openWizardWhenRequested({ taken: () => true, open, wait })).toBe(true)
        expect(open).toHaveBeenCalledTimes(2)
    })

    it('adds Add new with AI beside Add New for covered post types only', () => {
        const added = []
        const addNew = { insertAdjacentElement: (where, element) => added.push(element) }
        const env = (href, isList = true) => ({
            location: { href },
            document: {
                body: { classList: { contains: (name) => isList && name === 'edit-php' } },
                querySelector: (selector) => (selector === '.wrap .page-title-action' ? addNew : added.length ? added[0] : null),
                createElement: () => ({}),
            },
        })

        expect(installAddNewWithAi({ postTypes: ['post'] }, env('https://site.test/wp-admin/edit.php?post_type=product'))).toBe(false)
        expect(installAddNewWithAi({ postTypes: ['post'] }, env('https://site.test/wp-admin/upload.php', false))).toBe(false)
        expect(installAddNewWithAi({ postTypes: ['post'] }, env('https://site.test/wp-admin/edit.php'))).toBe(true)
        expect(added[0]).toMatchObject({ className: 'page-title-action statute-seo-add-with-ai', href: 'https://site.test/wp-admin/post-new.php?statute_seo_wizard=1', textContent: 'Add new with AI' })
        expect(installAddNewWithAi({ postTypes: ['post'] }, env('https://site.test/wp-admin/edit.php'))).toBe(false)
    })
})
