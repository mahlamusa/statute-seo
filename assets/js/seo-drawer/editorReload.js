/**
 * Statute SEO - Decide how the page and the post editor agree on a post the server changes.
 *
 * An AI optimize, a revert or an inserted link changes the post on the
 * server, while a post editor open on the same post still holds the old
 * copy and would write it back on the next save. Used by the drawer AI tab
 * and Links tab.
 *
 * @since 1.0.0
 */

/**
 * The block editor store, when the block editor is open on a post.
 *
 * @since 1.0.0
 *
 * @returns {Object|null} The core/editor selectors, or null without a block editor post.
 */
function blockEditor() {
    const data   = window.wp && window.wp.data
    const editor = data && typeof data.select === 'function' ? data.select('core/editor') : null
    return editor && typeof editor.getCurrentPostId === 'function' && editor.getCurrentPostId() ? editor : null
}

/**
 * Whether the page is a classic edit or new post screen.
 *
 * @since 1.0.0
 *
 * @returns {boolean} True on the classic post edit screens.
 */
export function isClassicEditScreen() {
    const classes = document.body.classList
    return classes.contains('post-php') || classes.contains('post-new-php')
}

/**
 * How the page should catch up after the server changed the post.
 *
 * The block editor counts as open on the post whenever it reports that
 * post's ID, whatever the screen or post type. Without it, the classic
 * edit and new post screens count as an editor that may hold unsaved edits.
 * The page reloads only when neither the editor nor the drawer holds
 * unsaved edits; otherwise the user is asked to reload.
 *
 * @since 1.0.0
 *
 * @param {number|string} postId      Post the server changed.
 * @param {boolean}       drawerDirty Whether the drawer holds unsaved SEO field edits.
 * @returns {string} reload to reload now, hint to ask the user to reload, or an empty string when no editor shows the post.
 */
export function editorReloadAction(postId, drawerDirty) {
    const editor = blockEditor()
    if (editor) {
        if (Number(editor.getCurrentPostId()) !== Number(postId)) return ''
        return editor.isEditedPostDirty() || drawerDirty ? 'hint' : 'reload'
    }
    return isClassicEditScreen() ? 'hint' : ''
}

/**
 * Whether unsaved edits must be saved before the server works on the post.
 *
 * The AI works on the saved post, so unsaved block editor edits and unsaved
 * drawer fields are saved first; both can be saved from the drawer. Unsaved
 * classic editor edits can only be saved with the screen's own Update
 * button, which reloads the page, so the user has to save them by hand.
 *
 * @since 1.0.0
 *
 * @param {number|string} postId      Post the server is about to change.
 * @param {boolean}       drawerDirty Whether the drawer holds unsaved SEO field edits.
 * @returns {string} save when the drawer can save the edits, manual when the user must save the classic editor, or an empty string when nothing is unsaved.
 */
export function saveFirstAction(postId, drawerDirty) {
    const editor = blockEditor()
    if (editor) {
        if (Number(editor.getCurrentPostId()) === Number(postId) && editor.isEditedPostDirty()) return 'save'
    } else if (isClassicEditScreen() && classicEditorChanged()) {
        return 'manual'
    }
    return drawerDirty ? 'save' : ''
}

/**
 * Whether the classic editor holds unsaved title, content or excerpt edits.
 *
 * @since 1.0.0
 *
 * @returns {boolean} True when the WordPress autosave script reports a change.
 */
function classicEditorChanged() {
    const server = window.wp && window.wp.autosave && window.wp.autosave.server
    return Boolean(server && typeof server.postChanged === 'function' && server.postChanged())
}

/**
 * Save the post in the block editor when it holds unsaved edits of it.
 *
 * Resolves once the save request finished.
 *
 * @since 1.0.0
 *
 * @param {number|string} postId Post to save.
 * @returns {Promise<void>}
 */
export async function saveBlockEditorPost(postId) {
    const editor = blockEditor()
    if (!editor || Number(editor.getCurrentPostId()) !== Number(postId) || !editor.isEditedPostDirty()) return
    await window.wp.data.dispatch('core/editor').savePost()
}
