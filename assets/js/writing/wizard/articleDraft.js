/**
 * Statute SEO - The post the article wizard writes into.
 *
 * Reads what the wizard needs to know about the post open in the block or
 * classic editor, sets its title and slug, saves it as a draft and takes
 * back content that changed on the server. The block editor saves through
 * its own store (an auto-draft becomes a draft); the classic editor has no
 * save that keeps the page open, so it saves through
 * `statute-seo/v1/write/article/draft/<id>`, which refuses any post that is
 * not a draft. In the Elementor editor the page is read, titled and saved
 * through `elementorDocument.js`. The wizard never publishes.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'
import { cloudRequest } from '@/js/cloud/cloudContext'
import { elementorPost, isElementorEditor, saveElementorDraft, setElementorTitle } from '../elementor/elementorDocument'

/**
 * Query flag that opens the wizard when the edit screen loads.
 *
 * @since 1.0.0
 */
export const WIZARD_FLAG = 'statute_seo_wizard'

/**
 * Statuses of a post the wizard may save.
 *
 * @since 1.0.0
 */
export const DRAFT_STATUSES = ['auto-draft', 'draft', 'pending']

/**
 * The block editor's post store, when the block editor is on the page.
 *
 * @param {Object} env `window`.
 * @returns {Object|null} `core/editor` selectors.
 */
function blockEditor(env) {
    try {
        const editor = env.wp && env.wp.data ? env.wp.data.select('core/editor') : null
        return editor && typeof editor.getCurrentPostId === 'function' && editor.getCurrentPostId() ? editor : null
    } catch (error) {
        return null
    }
}

/**
 * The classic editor's Visual tab, when it is showing.
 *
 * @param {Object} env `window`.
 * @returns {Object|null} TinyMCE editor.
 */
function visualEditor(env) {
    const editor = env.tinymce && typeof env.tinymce.get === 'function' ? env.tinymce.get('content') : null
    return editor && !editor.isHidden() ? editor : null
}

/**
 * The value of a field of the classic edit form.
 *
 * @param {Object} env `window`.
 * @param {string} id  Element ID.
 * @returns {string} Value, or an empty string when the field is missing.
 */
function field(env, id) {
    const element = env.document ? env.document.getElementById(id) : null
    return element ? String(element.value) : ''
}

/**
 * The classic editor's content as HTML.
 *
 * @since 1.0.0
 *
 * @param {Object} [env] `window`, replaceable for tests.
 * @returns {string} HTML.
 */
export function classicContent(env = window) {
    const editor = visualEditor(env)
    return editor ? String(editor.getContent()) : field(env, 'content')
}

/**
 * What the wizard needs to know about the post being edited.
 *
 * @since 1.0.0
 *
 * @param {Object} [env] `window`, replaceable for tests.
 * @returns {{editor: string, postId: number, postType: string, isDraft: boolean, hasContent: boolean, canLink: boolean}|null}
 *     Post facts, or null without an editor on the page. `canLink` is whether internal links can be inserted.
 */
export function editedPost(env = window) {
    if (isElementorEditor(env)) return elementorPost(env)

    const editor = blockEditor(env)
    if (editor) {
        return {
            editor: 'block',
            postId: Number(editor.getCurrentPostId()) || 0,
            postType: String(editor.getCurrentPostType() || 'post'),
            isDraft: DRAFT_STATUSES.includes(editor.getEditedPostAttribute('status')),
            hasContent: String(editor.getEditedPostContent() || '').trim() !== '',
            canLink: true,
        }
    }

    const postId = Number(field(env, 'post_ID')) || 0
    if (!postId) return null
    return {
        editor: 'classic',
        postId,
        postType: field(env, 'post_type') || 'post',
        isDraft: DRAFT_STATUSES.includes(field(env, 'original_post_status')),
        hasContent: classicContent(env).trim() !== '',
        canLink: true,
    }
}

/**
 * Set a field of the classic edit form and tell the page it changed.
 *
 * @param {Object} env   `window`.
 * @param {string} id    Element ID.
 * @param {string} value Value.
 * @returns {void}
 */
function setField(env, id, value) {
    const element = env.document ? env.document.getElementById(id) : null
    if (!element) return
    element.value = value
    element.dispatchEvent(new env.Event('input', { bubbles: true }))
    element.dispatchEvent(new env.Event('change', { bubbles: true }))
}

/**
 * Set the post's title in the editor.
 *
 * @since 1.0.0
 *
 * @param {string} title Title.
 * @param {Object} [env] `window`, replaceable for tests.
 * @returns {void}
 */
export function setPostTitle(title, env = window) {
    if (isElementorEditor(env)) {
        setElementorTitle(env, title)
        return
    }
    if (blockEditor(env)) {
        env.wp.data.dispatch('core/editor').editPost({ title })
        return
    }
    setField(env, 'title', title)
    // The classic title field shows a placeholder label until it has a value.
    const prompt = env.document ? env.document.getElementById('title-prompt-text') : null
    if (prompt) prompt.classList.add('screen-reader-text')
}

/**
 * Set the post's slug in the editor.
 *
 * @since 1.0.0
 *
 * @param {string} slug Slug.
 * @param {Object} [env] `window`, replaceable for tests.
 * @returns {void}
 */
export function setPostSlug(slug, env = window) {
    // Elementor does not edit the slug; saveDraft() saves it.
    if (isElementorEditor(env)) return
    if (blockEditor(env)) {
        env.wp.data.dispatch('core/editor').editPost({ slug })
        return
    }
    setField(env, 'post_name', slug)
}

/**
 * Save the post as a draft.
 *
 * @since 1.0.0
 *
 * @param {Object} post
 * @param {number} post.postId Post ID.
 * @param {string} [post.slug] Slug to save with it (the classic editor and Elementor; the block editor saves the one set with {@see setPostSlug}).
 * @param {Object} [env] `window`, replaceable for tests.
 * @returns {Promise<void>}
 * @throws {Error} When the save failed, with the server message; `not_a_draft` as `payload.code` for a post that is not a draft.
 */
export async function saveDraft({ postId, slug = '' }, env = window) {
    if (isElementorEditor(env)) {
        await saveElementorDraft(env, postId, slug)
        return
    }
    const editor = blockEditor(env)
    if (editor) {
        if (!DRAFT_STATUSES.includes(editor.getEditedPostAttribute('status'))) {
            const error = new Error(__( 'This post is not a draft, so the wizard does not save it.', 'statute-seo' ))
            error.payload = { code: 'not_a_draft' }
            throw error
        }
        await env.wp.data.dispatch('core/editor').savePost()
        // savePost() reports a failed save in the store, not by rejecting.
        if (editor.didPostSaveRequestFail()) {
            throw new Error(__( 'The draft could not be saved. Save it from the editor.', 'statute-seo' ))
        }
        return
    }

    const body = { title: field(env, 'title'), content: classicContent(env) }
    if (slug) body.slug = slug
    await cloudRequest(`write/article/draft/${postId}`, { method: 'POST', body: JSON.stringify(body) })
    markClassicSaved(postId, env)
}

/**
 * Tell the classic editor the post is saved, so leaving the page does not warn about unsaved changes.
 *
 * WordPress warns when the Visual tab is dirty or the title or content
 * differ from what autosave remembered when the page loaded. Autosave
 * remembers them again when it hears that the Visual tab started, after it
 * asks that editor to copy its content into the content field. So this
 * announces that after the save: with the Visual tab's own editor when it
 * is showing, and in the Text tab with a stand-in that copies nothing, so
 * the hidden, out of date Visual tab is not copied over the saved content.
 * In the Visual tab, autosave's browser backup hears it too and then
 * compares itself with the post; the `wp-saving-post` cookie a normal save
 * sets tells it the post was saved, so it drops the backup instead of
 * offering to restore it. The Text tab sets no cookie: a page that loaded
 * there never reads it, and a cookie left behind would drop the backup of
 * later edits on the next load.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post ID.
 * @param {Object} [env]  `window`, replaceable for tests.
 * @returns {void}
 */
export function markClassicSaved(postId, env = window) {
    const tinymce = env.tinymce && typeof env.tinymce.get === 'function' ? env.tinymce.get('content') : null
    if (tinymce && typeof tinymce.setDirty === 'function') tinymce.setDirty(false)
    if (!env.jQuery || !env.document) return
    const editor = visualEditor(env)
    // Only a page that loaded in the Visual tab reads the cookie back; left unread, it would drop a later backup.
    if (editor && env.wpCookies && typeof env.wpCookies.set === 'function') env.wpCookies.set('wp-saving-post', `${postId}-saved`, 24 * 60 * 60)
    env.jQuery(env.document).trigger('tinymce-editor-init.autosave', [editor || { id: 'content', save() {} }])
}

/**
 * Take the saved content back into the editor.
 *
 * Internal links are inserted into the saved post on the server; without
 * this, the next save from the editor would write the old content back.
 *
 * @since 1.0.0
 *
 * @param {number} postId Post ID.
 * @param {Object} [env] `window`, replaceable for tests.
 * @returns {Promise<void>}
 */
export async function reloadContent(postId, env = window) {
    const draft = await cloudRequest(`write/article/draft/${postId}`)
    const content = String(draft.content || '')

    if (blockEditor(env)) {
        env.wp.data.dispatch('core/editor').resetEditorBlocks(env.wp.blocks.parse(content))
        await saveDraft({ postId }, env)
        return
    }
    const editor = visualEditor(env)
    if (editor) editor.setContent(content)
    const textarea = env.document ? env.document.getElementById('content') : null
    if (textarea) textarea.value = content
    markClassicSaved(postId, env)
}

/**
 * The address of a new draft of a post type, with the wizard open.
 *
 * @since 1.0.0
 *
 * @param {string} postType Post type.
 * @param {Object} [env] `window`, replaceable for tests.
 * @returns {string} URL of `post-new.php` in the admin.
 */
export function newDraftUrl(postType, env = window) {
    const url = new URL('post-new.php', env.location.href)
    url.search = ''
    if (postType && postType !== 'post') url.searchParams.set('post_type', postType)
    url.searchParams.set(WIZARD_FLAG, '1')
    return url.toString()
}

/**
 * Whether the page was opened to start the wizard, and forget the flag.
 *
 * The flag is removed from the address, so reloading the editor does not
 * open the wizard again.
 *
 * @since 1.0.0
 *
 * @param {Object} [env] `window`, replaceable for tests.
 * @returns {boolean} True when the address had the flag.
 */
export function takeWizardFlag(env = window) {
    const url = new URL(env.location.href)
    if (url.searchParams.get(WIZARD_FLAG) !== '1') return false
    url.searchParams.delete(WIZARD_FLAG)
    if (env.history && typeof env.history.replaceState === 'function') env.history.replaceState(env.history.state, '', url.toString())
    return true
}
