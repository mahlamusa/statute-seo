/**
 * Statute SEO - Generate with AI tab in the media modal.
 *
 * Adds a Generate with AI tab next to Upload files and Media Library in the
 * WordPress media modal, in the block editor (image blocks, featured image)
 * and the classic editor (Add Media, featured image). The tab shows the image
 * generator, one per modal, kept while the user switches tabs; the image the user adds is selected in the Media Library tab, so
 * the modal's own button inserts it or sets it as the featured image. Modals
 * that only take other media (audio, video) do not get the tab.
 *
 * @since 1.0.0
 */
import './mediaTab.css'
import { createApp } from 'vue'
import { __ } from '@wordpress/i18n'
import ImageGenerator from './ImageGenerator.vue'
import { currentPostTitle } from './imageOptions'

export const MEDIA_TAB = 'statute-seo-ai-images'

const DRAWER_ROOT_ID = 'statute-seo-drawer-root'

/**
 * Let screen readers reach the Connect and credits dialogs while the media modal is open.
 *
 * The modal hides every other child of the body from assistive technology;
 * the dialogs the generator opens live in the SEO drawer's root, which is
 * closed behind the modal. The modal restores the attribute when it closes.
 *
 * @since 1.0.0
 *
 * @param {Document} doc Document.
 * @returns {void}
 */
export function exposeCloudDialogs(doc) {
    const root = doc && doc.getElementById(DRAWER_ROOT_ID)
    if (root) root.removeAttribute('aria-hidden')
}

/**
 * Whether a media frame's library takes images.
 *
 * @since 1.0.0
 *
 * @param {Object} frame Media frame.
 * @returns {boolean} True when the library shows images or every type.
 */
export function acceptsImages(frame) {
    const state = frame && typeof frame.state === 'function' ? frame.state() : null
    const library = state && typeof state.get === 'function' ? state.get('library') : null
    const type = library && library.props ? library.props.get('type') : null
    if (!type) return true
    return [].concat(type).some((value) => String(value).indexOf('image') === 0)
}

/**
 * Select an attachment the generator added and show it in the Media Library tab.
 *
 * @since 1.0.0
 *
 * @param {Object} media      `wp.media`.
 * @param {Object} frame      Media frame.
 * @param {Object} attachment Attachment from the sideload route.
 * @returns {Promise<void>}
 */
export async function selectAdded(media, frame, attachment) {
    const model = media.attachment(attachment.id)
    await new Promise((resolve) => { model.fetch().always(resolve) })
    const state = frame.state()
    const library = state.get('library')
    if (library) library.add(model, { at: 0 })
    const selection = state.get('selection')
    if (selection) {
        if (selection.multiple) selection.add(model)
        else selection.reset([model])
    }
    frame.content.mode('browse')
}

/**
 * Add the tab to every media frame created from now on.
 *
 * @since 1.0.0
 *
 * @param {Object}   wp           `window.wp`.
 * @param {Function} getPostId    Returns the ID of the post being edited, or 0.
 * @returns {boolean} True when the media modal is on the screen and the tab was added.
 */
export function registerMediaTab(wp, getPostId) {
    const media = wp && wp.media
    const Select = media && media.view && media.view.MediaFrame && media.view.MediaFrame.Select
    if (!Select || !media.View) return false
    if (Select.prototype.statuteSeoAiImages) return true
    Select.prototype.statuteSeoAiImages = true

    // One generator per frame, kept while the user switches tabs, so options they paid for are not lost.
    const TabView = media.View.extend({
        className: 'statute-seo-media-ai',
        initialize(options) {
            const frame = options.frame
            if (!frame.statuteSeoAiHost) {
                const host = document.createElement('div')
                const app = createApp(ImageGenerator, {
                    postId: Number(getPostId()) || 0,
                    initialPrompt: currentPostTitle(),
                    onAdded: (attachment) => selectAdded(media, frame, attachment),
                })
                app.config.idPrefix = 'statute-seo-media-ai'
                app.mount(host)
                frame.statuteSeoAiHost = host
            }
            this.el.appendChild(frame.statuteSeoAiHost)
            exposeCloudDialogs(document)
        },
    })

    const browseRouter = Select.prototype.browseRouter
    Select.prototype.browseRouter = function (routerView) {
        browseRouter.apply(this, arguments)
        if (acceptsImages(this)) {
            routerView.set({ [MEDIA_TAB]: { text: __( 'Generate with AI', 'statute-seo' ), priority: 60 } })
        }
    }

    const bindHandlers = Select.prototype.bindHandlers
    Select.prototype.bindHandlers = function () {
        bindHandlers.apply(this, arguments)
        this.on(`content:render:${MEDIA_TAB}`, function () {
            this.content.set(new TabView({ frame: this }))
        }, this)
    }

    return true
}
