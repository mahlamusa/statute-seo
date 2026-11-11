/**
 * Statute SEO - Hold an action back until the post editor's edits are saved.
 *
 * Inserting a suggested link, asking for link suggestions, generating a FAQ
 * and generating a social image all work on the saved post, so unsaved block
 * editor edits would be lost on the reload after a link insert, or left out
 * of a paid request. The action waits
 * behind a Save and continue prompt; unsaved classic editor edits ask the
 * user to click Update. Without a post editor on the page (the AI page) the
 * action runs at once. Used by the internal link suggestions panel, the FAQ
 * generator and the social image generator, with SaveFirstPrompt showing the
 * prompt.
 *
 * @since 1.0.0
 */
import { reactive } from 'vue'
import { __ } from '@wordpress/i18n'
import { saveBlockEditorPost, saveFirstAction } from './editorReload'

/**
 * Create a save first guard.
 *
 * @since 1.0.0
 *
 * @returns {{state: {action: string, saving: boolean, error: string}, guard: Function, saveAndContinue: Function, reset: Function}}
 */
export function useSaveFirst() {
    const state = reactive({ action: '', saving: false, error: '' })
    // Post and action waiting for the save; replaced by a newer guard() call.
    let pending = null

    /**
     * Whether the action may run now; otherwise it waits for the save prompt.
     *
     * @since 1.0.0
     *
     * @param {number}   postId  Post the action works on.
     * @param {Function} proceed Runs the action once the edits are saved.
     * @returns {boolean} True when nothing is unsaved and the caller should run the action.
     */
    function guard(postId, proceed) {
        state.error  = ''
        state.action = saveFirstAction(postId, false)
        pending      = state.action ? { postId, proceed } : null
        return !state.action
    }

    /**
     * Save the block editor post, then run the waiting action.
     *
     * The action runs only when nothing is left unsaved afterwards, so a
     * failed or refused save keeps the prompt and shows an error instead.
     *
     * @since 1.0.0
     *
     * @returns {Promise<void>}
     */
    async function saveAndContinue() {
        const waiting = pending
        if (!waiting || state.saving) return
        state.saving = true
        state.error  = ''
        try {
            await saveBlockEditorPost(waiting.postId)
        } catch (err) {
            // The check below finds what is still unsaved.
        } finally {
            state.saving = false
        }
        if (pending !== waiting) return
        state.action = saveFirstAction(waiting.postId, false)
        if (state.action) {
            state.error = __( 'The changes could not be saved. Save the post, then try again.', 'statute-seo' )
            return
        }
        pending = null
        await waiting.proceed()
    }

    /**
     * Drop the prompt and the waiting action, for example when another post opens.
     *
     * @since 1.0.0
     *
     * @returns {void}
     */
    function reset() {
        pending      = null
        state.action = ''
        state.error  = ''
    }

    return { state, guard, saveAndContinue, reset }
}
