/**
 * Statute SEO - Vue composable for a writing run.
 *
 * Wraps {@see createWritingRun} with a reactive state, the plugin's REST
 * client, the stream client, the Connect and credits dialogs for cloud
 * errors, and a credit balance refresh when a run ends. A React screen (the
 * block editor) uses `createWritingRun` directly with its own state.
 *
 * @since 1.0.0
 */
import { reactive } from 'vue'
import { refreshCloudContext } from '@/js/cloud/cloudContext'
import { handleCloudError } from '@/js/cloud/handleCloudError'
import { createWritingRun, initialRunState } from './createWritingRun'
import { readStream } from './streamClient'
import writingApi from './writingApi'

/**
 * Use one writing run in a component.
 *
 * @since 1.0.0
 *
 * @param {Object} [options]
 * @param {Object} [options.api] REST client, as `writingApi.js`; the inline commands wrap it to explain an action Statute Cloud does not offer yet.
 * @returns {{state: Object, start: function, stop: function, tryAgain: function, runInBackground: function}} Reactive `state` and the run controls.
 */
export function useWritingRun({ api = writingApi } = {}) {
    return createWritingRun({
        state: reactive(initialRunState()),
        api,
        readStream,
        handleError: handleCloudError,
        afterRun: () => refreshCloudContext(true),
    })
}
