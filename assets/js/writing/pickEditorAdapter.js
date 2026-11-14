/**
 * Statute SEO - Find the adapter for the editor on this screen.
 *
 * @since 1.0.0
 */
import { createBlockEditorAdapter } from './blockEditorAdapter'
import { createClassicEditorAdapter } from './classicEditorAdapter'

/**
 * The adapter for the current editor.
 *
 * The block editor when its store is registered, the classic editor when
 * TinyMCE or the content textarea is on the page, otherwise null (for
 * example on the AI page, where there is no editor to insert into).
 *
 * @since 1.0.0
 *
 * @param {Object} [env] `window`, replaceable for tests.
 * @returns {Object|null} Adapter, or null when there is no editor.
 */
export function pickEditorAdapter(env = typeof window === 'undefined' ? {} : window) {
    const wp = env.wp || {}
    try {
        if (wp.data && wp.data.select('core/block-editor') && wp.blocks) {
            return createBlockEditorAdapter({ data: wp.data, blocks: wp.blocks, getDomSelection: () => env.getSelection() })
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
