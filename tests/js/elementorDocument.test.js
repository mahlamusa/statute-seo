/**
 * Tests for the Elementor page operations of the article wizard and the FAQ.
 *
 * @since 1.0.0
 */
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { cloudRequest } from '@/js/cloud/cloudContext'
import { editsPostOrPage, elementorPost, insertElementorFaq, isElementorEditor, saveElementorDraft, setElementorTitle } from '@/js/writing/elementor/elementorDocument'
import { currentPostTitle, setFeaturedImage } from '@/js/writing/images/imageOptions'
import { insertAfterHeading } from '@/js/writing/wizard/wizardImages'
import { initialWizardState } from '@/js/writing/wizard/articleWizard'

vi.mock('@/js/cloud/cloudContext', () => ({ cloudRequest: vi.fn(() => Promise.resolve({})) }))

/**
 * A fake Elementor container.
 *
 * @param {string}   id       Element ID.
 * @param {Object}   attrs    `elType`, `widgetType` and `settings`.
 * @param {Object[]} children Child containers.
 * @returns {Object} Container.
 */
function node(id, { elType = 'widget', widgetType = '', settings = {} } = {}, children = []) {
    const values = { ...settings }
    const container = { id, model: { get: (key) => ({ elType, widgetType }[key]) }, settings: { get: (key) => values[key], set: (key, value) => { values[key] = value } }, children, parent: null }
    for (const child of children) child.parent = container
    return container
}

/**
 * A fake window in the Elementor editor.
 *
 * @param {Object} [options]
 * @param {string} [options.status] Page status.
 * @param {string} [options.editor] Content of the Text Editor widget.
 * @param {string} [options.type]   Elementor document type.
 * @param {boolean} [options.changed] Whether the document has unsaved changes.
 * @param {string} [options.postType] Post type named in the link to its list screen.
 * @returns {Object} Window, the page settings container and the commands run.
 */
function fakeEnv({ status = 'draft', editor = '<p>Hello</p>', type = 'wp-page', changed = true, postType = 'page' } = {}) {
    const text = node('t1', { widgetType: 'text-editor', settings: { editor } })
    const document = node('document', { elType: 'document' }, [node('c1', { elType: 'container' }, [text])])
    const pageSettings = { id: 'page' }
    const runs = []
    const env = {
        elementor: {
            getPreviewContainer: () => document,
            documents: { getCurrent: () => ({ config: { id: 31, type, urls: { all_post_type: `https://example.test/wp-admin/edit.php?post_type=${postType}` } }, editor: { isChanged: changed } }) },
            settings: { page: { model: { get: (key) => ({ post_status: status, post_title: 'Trail shoes' }[key] || '') }, getEditedView: () => ({ getContainer: () => pageSettings }) } },
        },
        $e: {
            run: vi.fn((command, args) => {
                runs.push([command, args])
                if (command === 'document/elements/settings') for (const [key, value] of Object.entries(args.settings)) args.container.settings && args.container.settings.set(key, value)
                if (command === 'document/elements/create') {
                    const created = node(args.model.id, { elType: args.model.elType }, (args.model.elements || []).map((m) => node(m.id, { widgetType: m.widgetType, settings: m.settings })))
                    args.container.children.push(created)
                    return created
                }
                return Promise.resolve()
            }),
        },
        elementorCommon: { config: { experimentalFeatures: { container: true } }, helpers: { getUniqueId: () => 'new' } },
    }
    return { env, text, pageSettings, runs }
}

describe('Elementor page for the article wizard', () => {
    beforeEach(() => cloudRequest.mockClear())

    it('detects the editor and reads the page, with no internal links', () => {
        const { env } = fakeEnv()
        expect(isElementorEditor(env)).toBe(true)
        expect(isElementorEditor({ elementor: {} })).toBe(false)
        expect(elementorPost(env)).toEqual({ editor: 'elementor', postId: 31, postType: 'page', isDraft: true, hasContent: true, canLink: false })
        expect(elementorPost(fakeEnv({ status: 'publish', editor: '' }).env)).toMatchObject({ isDraft: false, hasContent: false })
    })

    it('leaves headers, footers and other templates alone', () => {
        expect(editsPostOrPage(fakeEnv({ type: 'wp-post' }).env)).toBe(true)
        const header = fakeEnv({ type: 'header' }).env
        expect(editsPostOrPage(header)).toBe(false)
        expect(elementorPost(header)).toBeNull()
    })

    it('writes into an Elementor landing page like a page', () => {
        const { env } = fakeEnv({ type: 'landing-page', postType: 'e-landing-page' })
        expect(editsPostOrPage(env)).toBe(true)
        expect(elementorPost(env)).toMatchObject({ postId: 31, postType: 'e-landing-page' })
    })

    it('saves only the slug of a page Elementor would refuse to save because nothing changed', async () => {
        const { env, runs } = fakeEnv({ status: 'pending', changed: false })
        await saveElementorDraft(env, 31, 'trail-shoes')
        expect(runs).toEqual([])
        expect(cloudRequest).toHaveBeenCalledWith('write/article/draft/31', { method: 'POST', body: JSON.stringify({ slug: 'trail-shoes' }) })
    })

    it('sets the title as a page setting', () => {
        const { env, pageSettings, runs } = fakeEnv()
        setElementorTitle(env, 'Trail shoes')
        expect(runs[0]).toEqual(['document/elements/settings', { container: pageSettings, settings: { post_title: 'Trail shoes' }, options: { external: true } }])
    })

    it('saves a draft with Elementor and the slug through the draft route, and refuses a published page', async () => {
        const { env, runs } = fakeEnv()
        await saveElementorDraft(env, 31, 'trail-shoes')
        expect(runs[0][0]).toBe('document/save/draft')
        expect(cloudRequest).toHaveBeenCalledWith('write/article/draft/31', { method: 'POST', body: JSON.stringify({ slug: 'trail-shoes' }) })

        cloudRequest.mockClear()
        await saveElementorDraft(env, 31, '')
        expect(cloudRequest).not.toHaveBeenCalled()

        await expect(saveElementorDraft(fakeEnv({ status: 'publish' }).env, 31, '')).rejects.toMatchObject({ payload: { code: 'not_a_draft' } })
    })

    it('replaces the FAQ a Text Editor holds, or appends it in a new section', () => {
        const pattern = /<div class="faq">[\s\S]*?<\/div>/
        const withFaq = fakeEnv({ editor: '<p>Intro</p><div class="faq">old</div>' })
        expect(insertElementorFaq(withFaq.env, '<div class="faq">new</div>', pattern)).toBe('replaced')
        expect(withFaq.text.settings.get('editor')).toBe('<p>Intro</p><div class="faq">new</div>')

        const without = fakeEnv()
        expect(insertElementorFaq(without.env, '<div class="faq">new</div>', pattern)).toBe('inserted')
        expect(without.runs[0][0]).toBe('document/elements/create')
        expect(without.runs[0][1].model.elements[0].settings.editor).toBe('<div class="faq">new</div>')
    })

    it('puts images after a heading in a Text Editor and sets the featured image as a page setting', () => {
        const { env, text, pageSettings, runs } = fakeEnv({ editor: '<h2>Why lugs</h2><p>Grip.</p><h2>Plates</h2><p>Rocks.</p>' })
        expect(insertAfterHeading('Plates', '<figure>img</figure>', env)).toBe(true)
        expect(text.settings.get('editor')).toBe('<h2>Why lugs</h2><p>Grip.</p><h2>Plates</h2><figure>img</figure><p>Rocks.</p>')
        expect(insertAfterHeading('Missing', '<figure>img</figure>', env)).toBe(false)

        env.wp = { media: { attachment: () => ({ get: () => 'https://example.test/a.png' }) } }
        expect(setFeaturedImage(7, env)).toBe(true)
        expect(runs[runs.length - 1][1]).toEqual({ container: pageSettings, settings: { post_featured_image: { id: 7, url: 'https://example.test/a.png' } }, options: { external: true } })
        expect(currentPostTitle(env)).toBe('Trail shoes')
    })

    it('leaves internal links out of the wizard when the editor cannot take them', () => {
        const state = initialWizardState({ canLink: false })
        expect(state.canLink).toBe(false)
        expect(state.brief.extras.links).toBe(false)
        expect(initialWizardState().brief.extras.links).toBe(true)
    })
})
