/**
 * Statute SEO - Content AI in the classic editor.
 *
 * Mounts the inline panel and opens it with the command list when the
 * Content AI button of a TinyMCE editor is clicked. The selection is captured
 * at that moment; when the panel closes, focus goes back to the editor.
 *
 * @since 1.0.0
 */
import { createClassicEditorAdapter } from '@/js/writing/classicEditorAdapter'
import { classicAnchor } from '@/js/writing/classic/classicAnchor'
import { mountInlinePanel } from '@/js/writing/inline/mountInlinePanel'

const panel = mountInlinePanel()

window.addEventListener('statute-seo:content-ai', (event) => {
    const editorId = event.detail && event.detail.editorId
    const editor = editorId && window.tinymce ? window.tinymce.get(editorId) : null
    if (!editor) return

    const postField = document.getElementById('post_ID')
    panel.open({
        adapter: createClassicEditorAdapter({ tinymce: window.tinymce, textarea: document.getElementById(editorId), editorId }),
        anchor: classicAnchor(editor),
        postId: postField ? Number(postField.value) || 0 : 0,
        returnFocus: () => editor.focus(),
    })
})
