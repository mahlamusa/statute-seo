/**
 * Tests for the AI image tools: the REST client, the cost, the editor helpers and the media modal tab.
 *
 * @since 1.0.0
 */
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { cloudRequest } from '@/js/cloud/cloudContext'
import { generateImages, sideloadImage } from '@/js/writing/imagesApi'
import { currentPostTitle, houseStyle, imageAspectRatios, imageCost, imageFigureHtml, imageModes, imageStyles, isProductScreen, mayBeMisspelt, retryRequest, setFeaturedImage } from '@/js/writing/images/imageOptions'
import { MEDIA_TAB, acceptsImages, exposeCloudDialogs, registerMediaTab, selectAdded } from '@/js/writing/images/mediaTab'

vi.mock('@/js/cloud/cloudContext', () => ({
    cloudRequest: vi.fn(() => Promise.resolve({})),
    useCloudContext: () => ({}),
}))

describe('imagesApi', () => {
    beforeEach(() => cloudRequest.mockClear())

    it('posts the generation request to the generate route', async () => {
        const request = { prompt: 'A fox', style: 'photo', aspect_ratio: '1:1', count: 2, post_id: 4 }
        await generateImages(request)
        expect(cloudRequest).toHaveBeenCalledWith('images/generate', { method: 'POST', body: JSON.stringify(request) })
    })

    it('says the site stopped the request before the image was ready', async () => {
        const stopped = Object.assign(new Error('The site stopped the request before it finished. Try again.'), { status: 500, siteStopped: true })
        cloudRequest.mockRejectedValueOnce(stopped)
        const error = await generateImages({ prompt: 'A fox', style: 'photo', aspect_ratio: '1:1', count: 1 }).catch((e) => e)
        expect(error.message).toBe('The site stopped the request before the image was ready. Try again.')
        expect(error.status).toBe(500)
    })

    it('keeps the message of any other image error', async () => {
        cloudRequest.mockRejectedValueOnce(Object.assign(new Error('Statute Cloud took too long to answer. Try again in a moment.'), { status: 504, siteStopped: false }))
        const error = await generateImages({ prompt: 'A fox', style: 'photo', aspect_ratio: '1:1', count: 1 }).catch((e) => e)
        expect(error.message).toBe('Statute Cloud took too long to answer. Try again in a moment.')
    })

    it('posts only the chosen option to the sideload route', async () => {
        const request = { url: 'https://api.test/i/b', alt: 'A fox', prompt: 'A fox', post_id: 4 }
        await sideloadImage(request)
        expect(cloudRequest).toHaveBeenCalledWith('images/sideload', { method: 'POST', body: JSON.stringify(request) })
    })
})

describe('image options', () => {
    it('offers the styles and shapes Statute Cloud accepts', () => {
        expect(imageStyles().map((style) => style.value)).toEqual(['photo', 'illustration', 'flat', '3d', 'watercolour'])
        expect(imageAspectRatios().map((ratio) => ratio.value)).toEqual(['16:9', '4:3', '1:1', '9:16'])
    })

    it('prices every requested image, or not at all when the price is unknown', () => {
        expect(imageCost({ pricing: { writing: { image_credits: 2 } } }, 3)).toBe(6)
        expect(imageCost({ pricing: { writing: null } }, 3)).toBeNull()
        expect(imageCost({}, 1)).toBeNull()
    })

    it('builds an escaped image block for an attachment', () => {
        expect(imageFigureHtml({ id: 7, url: 'https://example.com/a.png', alt: 'A "fox" <b>' }))
            .toBe('<figure class="wp-block-image"><img src="https://example.com/a.png" alt="A &quot;fox&quot; &lt;b&gt;" class="wp-image-7"/></figure>')
        expect(imageFigureHtml({ id: 7, url: 'javascript:alert(1)', alt: '' })).toBe('')
        expect(imageFigureHtml({ id: 0, url: 'https://example.com/a.png' })).toBe('')
    })

    it('reads the post title from the block editor or the classic title field', () => {
        const block = { wp: { data: { select: () => ({ getEditedPostAttribute: () => ' Trail shoes ' }) } } }
        expect(currentPostTitle(block)).toBe('Trail shoes')
        const classic = { document: { getElementById: (id) => (id === 'title' ? { value: 'Classic title' } : null) } }
        expect(currentPostTitle(classic)).toBe('Classic title')
        expect(currentPostTitle({})).toBe('')
    })

    it('sets the featured image in the block editor, then the classic editor', () => {
        const editPost = vi.fn()
        expect(setFeaturedImage(5, { wp: { data: { dispatch: () => ({ editPost }) } } })).toBe(true)
        expect(editPost).toHaveBeenCalledWith({ featured_media: 5 })

        const set = vi.fn()
        expect(setFeaturedImage(6, { wp: { media: { featuredImage: { set } } } })).toBe(true)
        expect(set).toHaveBeenCalledWith(6)
        expect(setFeaturedImage(6, {})).toBe(false)
    })
})

/**
 * A media frame stand-in with a library of a type and a selection.
 *
 * @since 1.0.0
 *
 * @param {string|null} type     Library type.
 * @param {boolean}     multiple Whether the selection takes several attachments.
 * @returns {Object} Frame.
 */
function fakeFrame(type, multiple = false) {
    const library = { props: { get: () => type }, add: vi.fn() }
    const selection = { multiple, add: vi.fn(), reset: vi.fn() }
    const state = { get: (key) => ({ library, selection })[key] }
    return { state: () => state, library, selection, content: { mode: vi.fn(), set: vi.fn() } }
}

describe('media modal tab', () => {
    it('shows only where images can be picked', () => {
        expect(acceptsImages(fakeFrame(null))).toBe(true)
        expect(acceptsImages(fakeFrame('image'))).toBe(true)
        expect(acceptsImages(fakeFrame(['image/png', 'video']))).toBe(true)
        expect(acceptsImages(fakeFrame('video'))).toBe(false)
        expect(acceptsImages(fakeFrame('audio'))).toBe(false)
    })

    it('selects the added image and goes back to the library', async () => {
        const model = { fetch: () => ({ always: (done) => done() }) }
        const media = { attachment: vi.fn(() => model) }

        const single = fakeFrame('image')
        await selectAdded(media, single, { id: 9 })
        expect(media.attachment).toHaveBeenCalledWith(9)
        expect(single.library.add).toHaveBeenCalledWith(model, { at: 0 })
        expect(single.selection.reset).toHaveBeenCalledWith([model])
        expect(single.content.mode).toHaveBeenCalledWith('browse')

        const multiple = fakeFrame(null, true)
        await selectAdded(media, multiple, { id: 9 })
        expect(multiple.selection.add).toHaveBeenCalledWith(model)
    })

    it('adds the tab to image frames once, and does nothing without the media modal', () => {
        expect(registerMediaTab({}, () => 0)).toBe(false)

        const browseRouter = vi.fn()
        const bindHandlers = vi.fn()
        function Select() {}
        Select.prototype.browseRouter = browseRouter
        Select.prototype.bindHandlers = bindHandlers
        const wp = { media: { View: { extend: () => function TabView() {} }, view: { MediaFrame: { Select } } } }

        expect(registerMediaTab(wp, () => 3)).toBe(true)
        const patched = Select.prototype.browseRouter
        expect(registerMediaTab(wp, () => 3)).toBe(true)
        expect(Select.prototype.browseRouter).toBe(patched)

        const router = { set: vi.fn() }
        const imageFrame = Object.assign(Object.create(Select.prototype), fakeFrame('image'))
        imageFrame.browseRouter(router)
        expect(browseRouter).toHaveBeenCalled()
        expect(Object.keys(router.set.mock.calls[0][0])).toEqual([MEDIA_TAB])

        const videoRouter = { set: vi.fn() }
        Object.assign(Object.create(Select.prototype), fakeFrame('video')).browseRouter(videoRouter)
        expect(videoRouter.set).not.toHaveBeenCalled()

        const on = vi.fn()
        const frame = Object.assign(Object.create(Select.prototype), fakeFrame('image'), { on })
        frame.bindHandlers()
        expect(bindHandlers).toHaveBeenCalled()
        expect(on.mock.calls[0][0]).toBe(`content:render:${MEDIA_TAB}`)
        on.mock.calls[0][1].call(frame)
        expect(frame.content.set).toHaveBeenCalled()
    })

    it('lets screen readers reach the drawer dialogs above the modal', () => {
        const root = { removeAttribute: vi.fn() }
        exposeCloudDialogs({ getElementById: (id) => (id === 'statute-seo-drawer-root' ? root : null) })
        expect(root.removeAttribute).toHaveBeenCalledWith('aria-hidden')
        expect(() => exposeCloudDialogs({ getElementById: () => null })).not.toThrow()
    })
})

describe('image look, house style and Try again', () => {
    it('offers a scene and a title poster', () => {
        expect(imageModes().map((mode) => mode.value)).toEqual(['scene', 'poster'])
    })

    it('starts from the house style, or photo when it is unknown', () => {
        expect(houseStyle({ statuteSeoDrawer: { imageStyle: 'watercolour' } })).toBe('watercolour')
        expect(houseStyle({ statuteSeoDrawer: { imageStyle: 'oil' } })).toBe('photo')
        expect(houseStyle({})).toBe('photo')
    })

    it('draws an edited prompt used exactly, and repeats the request when it is unchanged or empty', () => {
        const request = { prompt: '', context: { title: 'Raised beds' }, mode: 'scene', exact: false }
        expect(retryRequest(request, 'A raised bed', ' A raised bed ')).toBe(request)
        expect(retryRequest(request, 'A raised bed', '   ')).toBe(request)
        expect(retryRequest(request, 'A raised bed', 'A raised bed at dawn')).toEqual({ ...request, prompt: 'A raised bed at dawn', exact: true })
    })

    it('warns only for a poster whose text may be misspelt', () => {
        expect(mayBeMisspelt({ text_check: 'mismatch' })).toBe(true)
        expect(mayBeMisspelt({ text_check: 'skipped' })).toBe(false)
        expect(mayBeMisspelt({ text_check: null })).toBe(false)
        expect(mayBeMisspelt(null)).toBe(false)
    })

    it('knows the product screen', () => {
        expect(isProductScreen({ typenow: 'product' })).toBe(true)
        expect(isProductScreen({ typenow: 'post' })).toBe(false)
    })
})
