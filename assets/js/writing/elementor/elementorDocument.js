/**
 * Statute SEO - The page open in the Elementor editor, for the article wizard and the FAQ.
 *
 * The article wizard and the FAQ generator know how to read, title and save
 * a post in the block and the classic editor; in the Elementor editor they
 * call these instead. The page's title is an Elementor page setting, saving
 * a draft is Elementor's own Save as draft (which saves the widgets), the
 * slug, which Elementor does not edit, is saved through the article draft
 * route, and the article and the FAQ go into Text Editor widgets through the
 * Elementor editor adapter. Images go after a heading in a Text Editor
 * widget, and the featured image is a page setting.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'
import { cloudRequest } from '@/js/cloud/cloudContext'
import { createElementorAdapter, settingKey } from '../elementorAdapter'

// Statuses of a page the wizard may save, as in `articleDraft.js`.
const DRAFT_STATUSES = ['auto-draft', 'draft', 'pending']

// Elementor document types of posts, pages and landing pages; headers, footers and other templates are left alone.
const CONTENT_DOCUMENT_TYPES = ['wp-post', 'wp-page', 'landing-page']

/**
 * Whether the page is the Elementor editor, with the API the adapter uses.
 *
 * @since 1.0.0
 *
 * @param {Object} env `window`.
 * @returns {boolean} True in the Elementor editor.
 */
export function isElementorEditor(env) {
    return Boolean(env && env.elementor && typeof env.elementor.getPreviewContainer === 'function' && env.$e && typeof env.$e.run === 'function')
}

/**
 * The document the Elementor editor is editing now.
 *
 * Editing a header or footer in place makes it the current document.
 *
 * @since 1.0.0
 *
 * @param {Object} elementor The `elementor` global.
 * @returns {Object|null} Document, or null when Elementor does not say.
 */
function currentDocument(elementor) {
    return elementor.documents && typeof elementor.documents.getCurrent === 'function' ? elementor.documents.getCurrent() : null
}

/**
 * Whether the document being edited is a post, a page or a landing page, not a template such as a header or footer.
 *
 * @since 1.0.0
 *
 * @param {Object} env `window`.
 * @returns {boolean} True for a post, page or landing page document.
 */
export function editsPostOrPage(env) {
    const document = currentDocument(env.elementor)
    const config = document && document.config ? document.config : env.elementor.config && env.elementor.config.document ? env.elementor.config.document : {}
    return CONTENT_DOCUMENT_TYPES.includes(config.type)
}

/**
 * The status of the page being edited.
 *
 * @since 1.0.0
 *
 * @param {Object} elementor The `elementor` global.
 * @returns {string} Post status, or an empty string when unknown.
 */
function pageStatus(elementor) {
    const model = elementor.settings && elementor.settings.page ? elementor.settings.page.model : null
    if (model && typeof model.get === 'function' && model.get('post_status')) return String(model.get('post_status'))
    const document = currentDocument(elementor)
    return document && document.config && document.config.status ? String(document.config.status.value || '') : ''
}

/**
 * The post type of the page, from the link Elementor keeps to its list screen.
 *
 * @since 1.0.0
 *
 * @param {Object} config Elementor document config.
 * @returns {string} Post type; `post` when the link names none.
 */
function postTypeOf(config) {
    const link = config.urls && typeof config.urls.all_post_type === 'string' ? config.urls.all_post_type : ''
    const match = link.match(/[?&]post_type=([^&#]+)/)
    return match ? decodeURIComponent(match[1]) : 'post'
}

/**
 * What the article wizard needs to know about the page.
 *
 * Internal links are inserted into the saved post content on the server,
 * which Elementor rebuilds from its widgets on the next save, so they are
 * not offered here. A header, footer or other template, also one edited in
 * place from a page, is not a page the wizard writes into.
 *
 * @since 1.0.0
 *
 * @param {Object} env `window`.
 * @returns {{editor: string, postId: number, postType: string, isDraft: boolean, hasContent: boolean, canLink: boolean}|null} Page facts,
 *     or null without a post or page document.
 */
export function elementorPost(env) {
    if (!editsPostOrPage(env)) return null
    const elementor = env.elementor
    const document = currentDocument(elementor)
    const config = document && document.config ? document.config : elementor.config && elementor.config.document ? elementor.config.document : {}
    const postId = Number(config.id) || 0
    if (!postId) return null
    return {
        editor: 'elementor',
        postId,
        postType: postTypeOf(config),
        isDraft: DRAFT_STATUSES.includes(pageStatus(elementor)),
        hasContent: createElementorAdapter({ elementor, $e: env.$e }).getContent() !== '',
        canLink: false,
    }
}

/**
 * The page settings container, where the title and the featured image live.
 *
 * @since 1.0.0
 *
 * @param {Object} env `window`.
 * @returns {Object|null} Container, or null when Elementor has no page settings.
 */
function pageSettings(env) {
    const page = env.elementor.settings && env.elementor.settings.page
    const view = page && typeof page.getEditedView === 'function' ? page.getEditedView() : null
    return view && typeof view.getContainer === 'function' ? view.getContainer() : null
}

/**
 * The page's title.
 *
 * @since 1.0.0
 *
 * @param {Object} env `window`.
 * @returns {string} Title, or an empty string.
 */
export function elementorTitle(env) {
    const model = env.elementor.settings && env.elementor.settings.page ? env.elementor.settings.page.model : null
    return model && typeof model.get === 'function' ? String(model.get('post_title') || '').trim() : ''
}

/**
 * Make an attachment the page's featured image.
 *
 * Elementor saves the `post_featured_image` page setting as the post
 * thumbnail when the page is saved; the address only feeds its preview.
 *
 * @since 1.0.0
 *
 * @param {Object} env `window`.
 * @param {number} id  Attachment ID.
 * @returns {boolean} True when the setting was changed.
 */
export function setElementorFeaturedImage(env, id) {
    const container = pageSettings(env)
    if (!container) return false
    const media = env.wp && env.wp.media && typeof env.wp.media.attachment === 'function' ? env.wp.media.attachment(id) : null
    const url = media && typeof media.get === 'function' ? String(media.get('url') || '') : ''
    env.$e.run('document/elements/settings', { container, settings: { post_featured_image: { id, url } }, options: { external: true } })
    return true
}

/**
 * Put HTML right after a level 2 heading in a Text Editor widget.
 *
 * @since 1.0.0
 *
 * @param {Object}   env     `window`.
 * @param {string}   heading Heading text.
 * @param {string}   html    HTML the caller already escaped.
 * @param {function(string, string, string): (string|null)} place Puts the HTML after the heading in a widget's
 *     content, or returns null when the heading is not there (`insertAfterHeadingHtml()`).
 * @returns {boolean} True when the heading was found and the HTML added.
 */
export function insertElementorAfterHeading(env, heading, html, place) {
    const find = (container) => {
        if (settingKey(container) === 'editor') {
            const next = place(String(container.settings.get('editor') || ''), heading, html)
            if (next !== null) {
                env.$e.run('document/elements/settings', { container, settings: { editor: next }, options: { external: true } })
                return true
            }
        }
        return (container.children || []).some(find)
    }
    return find(env.elementor.getPreviewContainer())
}

/**
 * Set the page's title.
 *
 * @since 1.0.0
 *
 * @param {Object} env   `window`.
 * @param {string} title Title.
 * @returns {void}
 */
export function setElementorTitle(env, title) {
    const container = pageSettings(env)
    if (container) env.$e.run('document/elements/settings', { container, settings: { post_title: title }, options: { external: true } })
}

/**
 * Save the page as a draft with Elementor, and the slug when there is one.
 *
 * Elementor refuses to save a page that is not a draft yet (an auto-draft,
 * or a page waiting for review) when nothing changed since its last save,
 * so then only the slug is saved.
 *
 * @since 1.0.0
 *
 * @param {Object} env    `window`.
 * @param {number} postId Page ID.
 * @param {string} slug   Slug to save, or an empty string.
 * @returns {Promise<void>}
 * @throws {Error} When the page is not a draft (`not_a_draft` as `payload.code`), or the save failed.
 */
export async function saveElementorDraft(env, postId, slug) {
    if (!DRAFT_STATUSES.includes(pageStatus(env.elementor))) {
        const error = new Error(__( 'This post is not a draft, so the wizard does not save it.', 'statute-seo' ))
        error.payload = { code: 'not_a_draft' }
        throw error
    }
    const document = currentDocument(env.elementor)
    const unchanged = Boolean(document && document.editor && document.editor.isChanged === false)
    try {
        if (!unchanged) await env.$e.run('document/save/draft')
    } catch (error) {
        throw new Error(__( 'The draft could not be saved. Save it from the editor.', 'statute-seo' ))
    }
    if (slug) await cloudRequest(`write/article/draft/${postId}`, { method: 'POST', body: JSON.stringify({ slug }) })
}

/**
 * Add the FAQ to the page, or replace the FAQ section a Text Editor already holds.
 *
 * @since 1.0.0
 *
 * @param {Object} env     `window`.
 * @param {string} html    The FAQ section's HTML, built and escaped by the FAQ generator.
 * @param {RegExp} pattern Matches the FAQ section in a widget's HTML.
 * @returns {string} `replaced` or `inserted`.
 */
export function insertElementorFaq(env, html, pattern) {
    const elementor = env.elementor
    const holder = (function find(container) {
        if (settingKey(container) === 'editor' && pattern.test(String(container.settings.get('editor') || ''))) return container
        for (const child of container.children || []) {
            const found = find(child)
            if (found) return found
        }
        return null
    }(elementor.getPreviewContainer()))

    if (holder) {
        const content = String(holder.settings.get('editor') || '').replace(pattern, () => html)
        env.$e.run('document/elements/settings', { container: holder, settings: { editor: content }, options: { external: true } })
        return 'replaced'
    }
    createElementorAdapter({ elementor, $e: env.$e, elementorCommon: env.elementorCommon || {} }).appendBlocks(html)
    return 'inserted'
}
