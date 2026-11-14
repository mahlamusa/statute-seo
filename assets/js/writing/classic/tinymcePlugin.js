/**
 * Statute SEO - The Content AI button of the classic editor (TinyMCE plugin).
 *
 * Loaded by TinyMCE itself through `mce_external_plugins`, as a plain script,
 * so it imports nothing. The button only announces the click with a
 * `statute-seo:content-ai` event carrying the editor ID; the classic editor
 * entry shows the command list and the panel. The label comes from the
 * `statute_content_ai_label` editor setting, which PHP translates.
 *
 * @since 1.0.0
 */
// TinyMCE calls the plugin with `new`, so it must be a function, not an arrow function.
window.tinymce.PluginManager.add('statute_content_ai', function statuteContentAi(editor) {
    editor.addButton('statute_content_ai', {
        text: editor.getParam('statute_content_ai_label') || 'Content AI',
        tooltip: editor.getParam('statute_content_ai_label') || 'Content AI',
        onclick: () => {
            window.dispatchEvent(new CustomEvent('statute-seo:content-ai', { detail: { editorId: editor.id } }))
        },
    })
})
