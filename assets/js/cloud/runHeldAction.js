/**
 * Statute SEO - Run a paid AI action that waited behind the save prompt.
 *
 * AiActionButton routes cloud errors to their dialog and refreshes the
 * balance after its run callback. An action held back until the post
 * editor's edits are saved runs later, outside the button, so this does the
 * same for it. Used by the FAQ generator, the internal link suggestions
 * panel and the social image generator.
 *
 * @since 1.0.0
 */
import { refreshCloudContext } from './cloudContext'
import { handleCloudError } from './handleCloudError'

/**
 * Run a held paid action, refresh the balance, and route its errors.
 *
 * @since 1.0.0
 *
 * @param {Function} run     Sends the paid request.
 * @param {Function} onError Shows an error no cloud dialog handled.
 * @returns {Promise<void>}
 */
export async function runHeldAction(run, onError) {
    try {
        await run()
        refreshCloudContext(true)
    } catch (err) {
        if (!handleCloudError(err)) onError(err)
    }
}
