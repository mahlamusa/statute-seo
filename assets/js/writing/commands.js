/**
 * Statute SEO - The Content AI inline commands.
 *
 * The commands an author runs on selected text in the block and classic
 * editors (Improve, Shorten, Translate and so on), the tones and languages
 * they offer, how many words each may write, and the run request each one
 * sends. Statute Cloud runs them all through its `command` writing action
 * with `{ command, text, tone }` (the tone only for Rewrite in a tone; a
 * translation's target is the run language). The action name and the input
 * fields are defined here only.
 *
 * Statute Cloud's tool catalogue lists the commands and tones it offers.
 * When it is available ({@see applyCommandCatalog}) the menu and the tone
 * picker follow it, so a command or tone Statute Cloud adds or removes
 * shows without a plugin release; otherwise the built-in lists are used.
 * Labels of the commands and tones this plugin knows stay translated.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'
import { countWords, estimateFromContext } from './estimate'

// Statute Cloud writing action that runs an inline command.
export const COMMAND_ACTION = 'command'

// Most words of text before the cursor that Continue writing sends.
export const CONTINUE_CONTEXT_WORDS = 1500

// Most words a run may write; the same limit as the plugin's run request.
const MAX_WORDS = 4000

// Fewest words a run is allowed to write, so a very short selection still gets an answer.
const MIN_WORDS = 30

// Most characters of text Statute Cloud accepts for a command.
export const MAX_TEXT_CHARS = 30000

// What Statute Cloud's catalogue offers, once known: `{ commands, tones }`, each a list of IDs and labels.
let catalog = { commands: null, tones: null }

/**
 * Use the commands and tones of Statute Cloud's tool catalogue.
 *
 * Lists that are missing or empty keep the built-in ones.
 *
 * @since 1.0.0
 *
 * @param {Object} response The tool catalogue: `commands` as `[{ id, label }]` and `tones` as `[{ value, label }]`.
 * @returns {void}
 */
export function applyCommandCatalog(response) {
    const list = (items, key) => (Array.isArray(items)
        ? items.filter((item) => item && typeof item[key] === 'string' && item[key] !== '' && typeof item.label === 'string')
        : [])
    const commands = list(response && response.commands, 'id')
    const tones = list(response && response.tones, 'value')
    catalog = { commands: commands.length > 0 ? commands : null, tones: tones.length > 0 ? tones : null }
}

/**
 * A built-in list narrowed and ordered by the catalogue, with the catalogue's entries this plugin does not know added.
 *
 * @since 1.0.0
 *
 * @param {Object[]}      builtIn Built-in entries.
 * @param {Object[]|null} offered Catalogue entries, or null to keep the built-in list.
 * @param {string}        key     ID field: `id` or `value`.
 * @param {function}      make    Builds an entry the plugin does not know from a catalogue entry.
 * @returns {Object[]} Entries.
 */
function followCatalog(builtIn, offered, key, make) {
    if (!offered) return builtIn
    return offered.map((item) => builtIn.find((known) => known[key] === item[key]) || make(item))
}

/**
 * The commands, in menu order: the ones Statute Cloud offers when its catalogue is known.
 *
 * `size` is how many words a command may write: `factor` times the words of
 * the text it works on plus `extra`, or `fixed` words.
 *
 * @since 1.0.0
 *
 * @returns {Array<{id: string, label: string, size: Object, tone?: boolean, language?: boolean, replaces: boolean}>} Commands.
 */
export function inlineCommands() {
    return followCatalog(builtInCommands(), catalog.commands, 'id', (item) => ({ id: item.id, label: item.label, size: { factor: 1.3 }, replaces: true }))
}

/**
 * The commands this plugin knows, in menu order.
 *
 * @since 1.0.0
 *
 * @returns {Object[]} Commands, as {@see inlineCommands} describes them.
 */
function builtInCommands() {
    return [
        { id: 'improve', label: __( 'Improve', 'statute-seo' ), size: { factor: 1.3 }, replaces: true },
        { id: 'rewrite', label: __( 'Rewrite in a tone', 'statute-seo' ), size: { factor: 1.3 }, tone: true, replaces: true },
        { id: 'shorten', label: __( 'Shorten', 'statute-seo' ), size: { factor: 0.7 }, replaces: true },
        { id: 'expand', label: __( 'Expand', 'statute-seo' ), size: { factor: 2 }, replaces: true },
        { id: 'simplify', label: __( 'Simplify', 'statute-seo' ), size: { factor: 1.2 }, replaces: true },
        { id: 'continue', label: __( 'Continue writing', 'statute-seo' ), size: { fixed: 300 }, replaces: false },
        { id: 'fix_grammar', label: __( 'Fix grammar and spelling', 'statute-seo' ), size: { factor: 1.2 }, replaces: true },
        { id: 'summarize', label: __( 'Summarize', 'statute-seo' ), size: { factor: 0.5 }, replaces: true },
        { id: 'list', label: __( 'Turn into a list', 'statute-seo' ), size: { factor: 1.3 }, replaces: true },
        { id: 'analogy', label: __( 'Explain with an analogy', 'statute-seo' ), size: { factor: 1, extra: 150 }, replaces: true },
        { id: 'translate', label: __( 'Translate', 'statute-seo' ), size: { factor: 1.6 }, language: true, replaces: true },
    ]
}

/**
 * One command.
 *
 * @since 1.0.0
 *
 * @param {string} id Command ID.
 * @returns {Object|null} The command, or null when there is no such command.
 */
export function findCommand(id) {
    return inlineCommands().find((command) => command.id === id) || null
}

/**
 * The tones Rewrite in a tone offers: Statute Cloud's when its catalogue is known.
 *
 * @since 1.0.0
 *
 * @returns {Array<{value: string, label: string}>} Tones; the first is the default.
 */
export function commandTones() {
    const builtIn = [
        { value: 'professional', label: __( 'Professional', 'statute-seo' ) },
        { value: 'friendly', label: __( 'Friendly', 'statute-seo' ) },
        { value: 'casual', label: __( 'Casual', 'statute-seo' ) },
        { value: 'formal', label: __( 'Formal', 'statute-seo' ) },
        { value: 'confident', label: __( 'Confident', 'statute-seo' ) },
        { value: 'persuasive', label: __( 'Persuasive', 'statute-seo' ) },
        { value: 'empathetic', label: __( 'Empathetic', 'statute-seo' ) },
        { value: 'playful', label: __( 'Playful', 'statute-seo' ) },
        { value: 'informative', label: __( 'Informative', 'statute-seo' ) },
    ]
    return followCatalog(builtIn, catalog.tones, 'value', (item) => ({ value: item.value, label: item.label }))
}

/**
 * The languages Translate offers: the output languages Content AI supports.
 *
 * @since 1.0.0
 *
 * @returns {Array<{value: string, label: string}>} Languages by code, in alphabetical order of their English names.
 */
export function commandLanguages() {
    return [
        { value: 'en', label: __( 'English', 'statute-seo' ) },
        { value: 'ar', label: __( 'Arabic', 'statute-seo' ) },
        { value: 'bg', label: __( 'Bulgarian', 'statute-seo' ) },
        { value: 'zh', label: __( 'Chinese', 'statute-seo' ) },
        { value: 'cs', label: __( 'Czech', 'statute-seo' ) },
        { value: 'da', label: __( 'Danish', 'statute-seo' ) },
        { value: 'nl', label: __( 'Dutch', 'statute-seo' ) },
        { value: 'et', label: __( 'Estonian', 'statute-seo' ) },
        { value: 'fi', label: __( 'Finnish', 'statute-seo' ) },
        { value: 'fr', label: __( 'French', 'statute-seo' ) },
        { value: 'de', label: __( 'German', 'statute-seo' ) },
        { value: 'el', label: __( 'Greek', 'statute-seo' ) },
        { value: 'he', label: __( 'Hebrew', 'statute-seo' ) },
        { value: 'hu', label: __( 'Hungarian', 'statute-seo' ) },
        { value: 'id', label: __( 'Indonesian', 'statute-seo' ) },
        { value: 'it', label: __( 'Italian', 'statute-seo' ) },
        { value: 'ja', label: __( 'Japanese', 'statute-seo' ) },
        { value: 'ko', label: __( 'Korean', 'statute-seo' ) },
        { value: 'lv', label: __( 'Latvian', 'statute-seo' ) },
        { value: 'lt', label: __( 'Lithuanian', 'statute-seo' ) },
        { value: 'nb', label: __( 'Norwegian', 'statute-seo' ) },
        { value: 'pl', label: __( 'Polish', 'statute-seo' ) },
        { value: 'pt', label: __( 'Portuguese', 'statute-seo' ) },
        { value: 'ro', label: __( 'Romanian', 'statute-seo' ) },
        { value: 'ru', label: __( 'Russian', 'statute-seo' ) },
        { value: 'sk', label: __( 'Slovak', 'statute-seo' ) },
        { value: 'sl', label: __( 'Slovenian', 'statute-seo' ) },
        { value: 'es', label: __( 'Spanish', 'statute-seo' ) },
        { value: 'sv', label: __( 'Swedish', 'statute-seo' ) },
        { value: 'tr', label: __( 'Turkish', 'statute-seo' ) },
    ]
}

/**
 * The language Translate starts with: the post language when Content AI writes in it, else English.
 *
 * @since 1.0.0
 *
 * @param {string} postLanguage The post language as a code or locale (`fr`, `pt_BR`, `pt-BR`); empty when unknown.
 * @returns {string} A language code from {@see commandLanguages}.
 */
export function defaultCommandLanguage(postLanguage) {
    const code = String(postLanguage || '').toLowerCase().split(/[-_]/u)[0]
    return commandLanguages().some((language) => language.value === code) ? code : 'en'
}

/**
 * The texts each command would work on, by command ID.
 *
 * Read once when the command list opens, so the list can show what each
 * command may cost before the author picks one. The estimates are only a
 * help: a text the editor cannot give is left empty, so the command shows
 * without an estimate and the list still opens.
 *
 * @since 1.0.0
 *
 * @param {Object} target A selection from an editor adapter's `captureSelection()`.
 * @returns {Object<string, string>} Text by command ID, as {@see commandText} gives it.
 */
export function commandSources(target) {
    const textOf = (command) => {
        try {
            return commandText(command, target)
        } catch (error) {
            return ''
        }
    }
    return Object.fromEntries(inlineCommands().map((command) => [command.id, textOf(command)]))
}

/**
 * The credits a command may cost on a text, before it runs.
 *
 * @since 1.0.0
 *
 * @param {Object} command A command from {@see inlineCommands}.
 * @param {string} text    The text it works on.
 * @param {string} tier    `standard` or `premium`.
 * @param {Object} context Cloud context, with the `pricing.writing` block when Statute Cloud reports it.
 * @returns {{min: number, max: number}|null} Credit range, or null when there is no text, the text is too long to run, or the price is unknown.
 */
export function commandEstimate(command, text, tier, context) {
    if (typeof text !== 'string' || text.trim() === '' || text.length > MAX_TEXT_CHARS) return null
    return estimateFromContext(context, { tier, maxWords: commandMaxWords(command, text), inputWords: countWords(text) })
}

/**
 * The credits each command may cost, before it runs.
 *
 * @since 1.0.0
 *
 * @param {Object<string, string>} sources Text by command ID, from {@see commandSources}.
 * @param {string}                 tier    `standard` or `premium`.
 * @param {Object}                 context Cloud context.
 * @returns {Object<string, {min: number, max: number}|null>} Credit range by command ID, as {@see commandEstimate} gives it.
 */
export function commandEstimates(sources, tier, context) {
    return Object.fromEntries(inlineCommands().map((command) => [command.id, commandEstimate(command, sources[command.id], tier, context)]))
}

/**
 * The label of a quality tier.
 *
 * @since 1.0.0
 *
 * @param {string} tier `standard` or `premium`.
 * @returns {string} Translated label.
 */
export function tierLabel(tier) {
    return tier === 'premium' ? __( 'Premium (best quality)', 'statute-seo' ) : __( 'Standard (fast)', 'statute-seo' )
}

/**
 * The most words a command may write for a text.
 *
 * @since 1.0.0
 *
 * @param {Object} command A command from {@see inlineCommands}.
 * @param {string} text    The text it works on.
 * @returns {number} Words, between the minimum and the plugin's limit of 4,000.
 */
export function commandMaxWords(command, text) {
    const { fixed, factor = 1, extra = 0 } = command.size
    const words = fixed || Math.ceil(countWords(text) * factor + extra)
    return Math.min(MAX_WORDS, Math.max(MIN_WORDS, words))
}

/**
 * The text a command works on.
 *
 * Continue writing works on the text before the cursor, cut to the last
 * characters Statute Cloud accepts; every other command on the selection.
 *
 * @since 1.0.0
 *
 * @param {Object} command A command from {@see inlineCommands}.
 * @param {Object} target  A selection from an editor adapter's `captureSelection()`.
 * @returns {string} Text, empty when there is nothing to work on.
 */
export function commandText(command, target) {
    return command.id === 'continue' ? target.textBefore(CONTINUE_CONTEXT_WORDS).slice(-MAX_TEXT_CHARS) : target.text
}

/**
 * The run request of a command, for `createWritingRun().start()`.
 *
 * @since 1.0.0
 *
 * @param {Object} command A command from {@see inlineCommands}.
 * @param {Object} options
 * @param {string} options.text      The text it works on.
 * @param {string} options.tier      `standard` or `premium`.
 * @param {string} options.voiceId   Voice profile ID; empty for the default voice.
 * @param {number} options.postId    The post being edited, 0 when unknown.
 * @param {string} [options.tone]     Tone, for Rewrite in a tone.
 * @param {string} [options.language] Language code, for Translate: the run is written in it.
 * @returns {Object} Run request.
 */
export function buildCommandRun(command, { text, tier, voiceId, postId, tone = '', language = '' }) {
    const input = { command: command.id, text }
    if (command.tone) input.tone = tone

    return {
        action: COMMAND_ACTION,
        kind: 'command',
        tool: command.id,
        tier,
        // A translation is written in the language asked for; every other command follows the site language.
        language: command.language ? language : 'auto',
        max_words: commandMaxWords(command, text),
        post_id: postId,
        voice_id: voiceId,
        input,
    }
}

/**
 * Turn a refused ticket for an action Statute Cloud does not offer yet into a clear message.
 *
 * Statute Cloud answers a ticket for an action it does not know with a
 * validation error about the action. Any other error is returned unchanged.
 *
 * @since 1.0.0
 *
 * @param {Error} error Error thrown by the ticket request, with `status` and `payload`.
 * @returns {Error} The error to show.
 */
export function commandUnavailableError(error) {
    const message = (error && (error.message || (error.payload && error.payload.message))) || ''
    if (!error || error.status !== 422 || !/\baction\b/i.test(message)) return error

    const unavailable = new Error(__( 'Inline commands are not available on Statute Cloud yet. Try again later.', 'statute-seo' ))
    unavailable.code = 'command_unavailable'
    unavailable.status = error.status
    return unavailable
}
