/**
 * Statute SEO - The flow of an inline command.
 *
 * Framework-free, so the block editor toolbar and the classic editor button
 * drive the same code and Vitest can test it without a DOM. `open()` captures
 * the editor's selection; picking a command asks for the tone or the
 * language when the command needs one, then runs it with the writing run
 * controller. Replace and Insert below put the output in the post at the
 * captured selection; Discard (and Esc) throws it away. Either way the panel
 * closes and focus goes back to the editor. Nothing changes in the post until
 * the author picks Replace or Insert below.
 *
 * Phases: `menu` (the classic editor's command list), `options` (tone or
 * language, or a notice that there is no text to work on) and `result`
 * (the streamed output).
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'
import { MAX_TEXT_CHARS, buildCommandRun, commandSources, commandText, findCommand } from '../commands'
import { initialRunState } from '../createWritingRun'
import { applyPreviewAction } from '../previewState'

/**
 * The state of a closed panel.
 *
 * The tier, voice, tone and language stay as the author left them for the
 * next command on the same screen. `sources` holds the text each command
 * would work on while the command list shows, for its estimates.
 *
 * @since 1.0.0
 *
 * @param {string} language The language Translate starts with, from `defaultCommandLanguage()`.
 * @returns {Object} Fresh state.
 */
export function initialInlineState(language) {
    return {
        open: false,
        phase: 'menu',
        commandId: '',
        sourceText: '',
        sources: {},
        anchor: null,
        notice: '',
        tier: 'standard',
        voiceId: '',
        tone: 'professional',
        language,
    }
}

/**
 * Create the inline command controller.
 *
 * @since 1.0.0
 *
 * @param {Object}   deps
 * @param {Object}   deps.run   A writing run controller from `createWritingRun()`.
 * @param {Object}   [deps.state] State object to fill; pass a Vue `reactive()` for a reactive panel.
 * @param {function} [deps.connectWhenNeeded] Opens the Connect dialog when the site cannot run AI; returns, or resolves to, true when it did.
 * @param {function} [deps.apply] Puts the output in the editor, as `applyPreviewAction()`.
 * @returns {Object} Controller: `state`, `run`, `open`, `choose`, `runCommand`, `apply`, `discard`.
 */
export function createInlineCommand({ run, state = initialInlineState('en'), connectWhenNeeded = () => false, apply = applyPreviewAction }) {
    let session = null

    /**
     * Close the panel and give focus back to the editor.
     *
     * @since 1.0.0
     *
     * @returns {void}
     */
    function close() {
        state.open = false
        const ended = session
        session = null
        if (ended) ended.returnFocus()
    }

    /**
     * Forget the output of the last run.
     *
     * @since 1.0.0
     *
     * @returns {void}
     */
    function clearRun() {
        run.stop()
        Object.assign(run.state, initialRunState())
    }

    return {
        state,
        run,

        /**
         * Open the panel on the editor's current selection.
         *
         * @since 1.0.0
         *
         * @param {Object}   options
         * @param {Object}   options.adapter     Editor adapter.
         * @param {string}   [options.commandId] Command to start with; none shows the command list.
         * @param {Object}   [options.anchor]    Where to show the panel: `{ top, bottom, left }` in viewport pixels.
         * @param {number}   [options.postId]    The post being edited.
         * @param {function} [options.returnFocus] Puts focus back in the editor when the panel closes.
         * @returns {Promise<void>} Resolves when the first run, if any, has ended.
         */
        open({ adapter, commandId = '', anchor = null, postId = 0, returnFocus = () => {} }) {
            clearRun()
            session = { target: adapter.captureSelection(), postId, returnFocus }
            // The command list shows what each command may cost, so it needs the text each one would work on.
            const sources = commandId ? {} : commandSources(session.target)
            Object.assign(state, { open: true, phase: 'menu', commandId: '', sourceText: '', sources, anchor, notice: '' })
            return commandId ? this.choose(commandId) : Promise.resolve()
        },

        /**
         * Pick a command.
         *
         * @since 1.0.0
         *
         * @param {string} commandId Command ID.
         * @returns {Promise<void>} Resolves when the run, if one started, has ended.
         */
        choose(commandId) {
            const command = findCommand(commandId)
            if (!command || !session) return Promise.resolve()
            state.commandId = command.id
            state.sourceText = commandText(command, session.target)
            if (command.tone || command.language) {
                state.phase = 'options'
                return Promise.resolve()
            }
            return this.runCommand()
        },

        /**
         * Run the picked command with the current options. Also what Try again does.
         *
         * @since 1.0.0
         *
         * @returns {Promise<void>} Resolves when the run has ended.
         */
        async runCommand() {
            const command = findCommand(state.commandId)
            if (!command || !session) return
            state.notice = ''

            if (state.sourceText.trim() === '') {
                state.phase = 'options'
                state.notice = command.id === 'continue'
                    ? __( 'Write something first, then Continue writing picks up where the cursor is.', 'statute-seo' )
                    : __( 'Select the text to work on first, or put the cursor in a paragraph.', 'statute-seo' )
                return
            }
            if (state.sourceText.length > MAX_TEXT_CHARS) {
                state.phase = 'options'
                state.notice = __( 'That selection is too long for one command. Select a shorter part and try again.', 'statute-seo' )
                return
            }
            // Not connected or unreachable: the Connect dialog opens, and Run is there for when the site can use Statute Cloud.
            const checked = session
            const blocked = await connectWhenNeeded()
            // The panel can close, or open on another selection, while Statute Cloud is checked again.
            if (session !== checked) return
            if (blocked) {
                state.phase = 'options'
                return
            }

            state.phase = 'result'
            return run.start(buildCommandRun(command, {
                text: state.sourceText,
                tier: state.tier,
                voiceId: state.voiceId,
                postId: session.postId,
                tone: state.tone,
                language: state.language,
            }))
        },

        /**
         * Put the output in the post at the captured selection, then close.
         *
         * @since 1.0.0
         *
         * @param {string} action `replace` or `insert`.
         * @returns {void}
         */
        apply(action) {
            if (!session) return
            try {
                apply(action, { adapter: session.target, text: run.state.text })
            } catch (error) {
                state.notice = __( 'The text could not be put into the post. The part you selected may have been removed.', 'statute-seo' )
                return
            }
            close()
        },

        /**
         * Throw the output away and close. A run still writing is stopped.
         *
         * @since 1.0.0
         *
         * @returns {void}
         */
        discard() {
            clearRun()
            close()
        },
    }
}
