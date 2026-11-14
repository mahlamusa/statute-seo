/**
 * Statute SEO - Mount the inline Content AI panel on an editor screen.
 *
 * One panel per screen, in its own root at the end of the body. Its run
 * uses the writing REST client with one change: a ticket refused because
 * Statute Cloud does not offer inline commands yet becomes a clear message.
 * The Connect and credits dialogs are the SEO drawer's, which loads on every
 * editor screen; they share the dialog state through the same modules. The
 * commands and tones follow Statute Cloud's tool catalogue when the plugin's
 * `write/tools` route returns them, and the built-in lists otherwise.
 *
 * @since 1.0.0
 */
import './inlinePanel.css'
import { createApp, reactive } from 'vue'
import { cloudRequest, ensureCloudContext, useCloudContext } from '@/js/cloud/cloudContext'
import { openConnectWhenNeeded } from '@/js/cloud/cloudDialogs'
import { applyCommandCatalog, commandUnavailableError } from '../commands'
import { useWritingRun } from '../useWritingRun'
import writingApi from '../writingApi'
import { createInlineCommand, initialInlineState } from './inlineCommand'
import InlineCommandPanel from './InlineCommandPanel.vue'

const ROOT_ID = 'statute-seo-inline-ai-root'

/**
 * Mount the panel.
 *
 * @since 1.0.0
 *
 * @returns {{open: function(Object): Promise<void>}} `open()` takes the options of the controller's `open()`.
 */
export function mountInlinePanel() {
    const api = {
        ...writingApi,
        requestTicket: (run) => writingApi.requestTicket(run).catch((error) => { throw commandUnavailableError(error) }),
    }
    const controller = createInlineCommand({
        run: useWritingRun({ api }),
        state: reactive(initialInlineState()),
        connectWhenNeeded: () => openConnectWhenNeeded(useCloudContext()),
    })

    const host = document.createElement('div')
    host.id = ROOT_ID
    document.body.appendChild(host)
    createApp(InlineCommandPanel, { controller }).mount(host)

    // Without the catalogue (not connected, or an older route) the built-in commands and tones stay.
    cloudRequest('write/tools').then(applyCommandCatalog).catch(() => {})

    return {
        open(options) {
            // The estimate needs the live prices, not the ones cached at page load.
            ensureCloudContext()
            return controller.open(options)
        },
    }
}
