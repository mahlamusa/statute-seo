/**
 * Statute SEO - Find the adapter for the editor on this screen.
 *
 * @since 1.0.0
 */
import { createBlockEditorAdapter } from './blockEditorAdapter'
import { createClassicEditorAdapter } from './classicEditorAdapter'
import { createElementorAdapter, findPanelEditor } from './elementorAdapter'

/**
 * The adapter for the current editor.
 *
 * Elementor when its editor API is on the page (it may load the block
 * editor's scripts too), the block editor when its store is registered, the classic editor when
 * TinyMCE or the content textarea is on the page, otherwise null (for
 * example on the AI page, where there is no editor to insert into).
 *
 * @since 1.0.0
 *
 * @param {Object} [env] `window`, replaceable for tests.
 * @returns {Object|null} Adapter, or null when there is no editor.
 */
export function pickEditorAdapter(env = typeof window === 'undefined' ? {} : window) {
    if (env.elementor && typeof env.elementor.getPreviewContainer === 'function' && env.$e && typeof env.$e.run === 'function') {
        return createElementorAdapter({ elementor: env.elementor, $e: env.$e, elementorCommon: env.elementorCommon || {}, getPanelEditor: () => findPanelEditor(env) })
    }

    const wp = env.wp || {}
    try {
        if (wp.data && wp.data.select('core/block-editor') && wp.blocks && wp.richText) {
            return createBlockEditorAdapter({ data: wp.data, blocks: wp.blocks, richText: wp.richText })
        }
    } catch (error) {
        // The block editor store is not registered on this screen.
    }

    const textarea = env.document ? env.document.getElementById('content') : null
    if (env.tinymce || textarea) {
        return createClassicEditorAdapter({ tinymce: env.tinymce, textarea })
    }

    return null
}
