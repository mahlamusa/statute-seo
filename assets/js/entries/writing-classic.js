/**
 * Statute SEO - Content AI in the classic editor.
 *
 * Mounts the inline panel and opens it with the command list when the
 * Content AI button of a TinyMCE editor is clicked. The selection is captured
 * at that moment; when the panel closes, focus goes back to the editor.
 * Adds the Generate with AI tab to the media modal.
 *
 * @since 1.0.0
 */
import { createClassicEditorAdapter } from '@/js/writing/classicEditorAdapter'
import { classicAnchor } from '@/js/writing/classic/classicAnchor'
import { registerMediaTab } from '@/js/writing/images/mediaTab'
import { mountInlinePanel } from '@/js/writing/inline/mountInlinePanel'

const panel = mountInlinePanel()

/**
 * The ID of the post being edited.
 *
 * @since 1.0.0
 *
 * @returns {number} Post ID, or 0.
 */
function currentPostId() {
    const postField = document.getElementById('post_ID')
    return postField ? Number(postField.value) || 0 : 0
}

window.addEventListener('statute-seo:content-ai', (event) => {
    const editorId = event.detail && event.detail.editorId
    const editor = editorId && window.tinymce ? window.tinymce.get(editorId) : null
    if (!editor) return

    panel.open({
        adapter: createClassicEditorAdapter({ tinymce: window.tinymce, textarea: document.getElementById(editorId), editorId }),
        anchor: classicAnchor(editor),
        postId: currentPostId(),
        returnFocus: () => editor.focus(),
    })
})

// AI images go into the Media Library, so only users who may upload get the tab.
if ((window.statuteSeoDrawer || {}).canUploadFiles) registerMediaTab(window.wp, currentPostId)
