/**
 * Statute SEO - Decide how the page catches up after the server changed a post.
 *
 * An AI optimize, a revert or an inserted link changes the post on the
 * server, while a post editor open on the same post still holds the old
 * copy and would write it back on the next save. Used by the drawer AI tab
 * and Links tab.
 *
 * @since 1.0.0
 */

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
    const data   = window.wp && window.wp.data
    const editor = data && typeof data.select === 'function' ? data.select('core/editor') : null
    const editorPostId = editor && typeof editor.getCurrentPostId === 'function' ? editor.getCurrentPostId() : 0
    if (editorPostId) {
        if (Number(editorPostId) !== Number(postId)) return ''
        return editor.isEditedPostDirty() || drawerDirty ? 'hint' : 'reload'
    }
    const classes = document.body.classList
    return classes.contains('post-php') || classes.contains('post-new-php') ? 'hint' : ''
}
