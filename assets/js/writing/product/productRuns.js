/**
 * Statute SEO - What the product screen's AI buttons ask the AI to do.
 *
 * Write uses the catalogue's Product description or Short description tool,
 * prefilled with the product's facts. When Statute Cloud does not have that
 * tool yet, it falls back to a freeform request built from the same facts,
 * so the button still works. Improve and Shorten rewrite the field's current
 * text with the freeform action. Each button shows what its run may cost
 * before it starts, priced from the request it would send.
 *
 * @since 1.0.0
 */
import { countWords, estimateFromContext } from '../estimate'
import { initialValues, inputWordsOf, MAX_RUN_WORDS, toolRunRequest } from '../toolLibrary'

// The buttons of a product field's bar, in order.
const PRODUCT_BUTTONS = ['write', 'improve', 'shorten']

// The catalogue tool each field's Write button uses, and its length when the catalogue has no tool.
export const FIELD_TOOLS = {
    description: { tool: 'product_description', words: 300 },
    short_description: { tool: 'short_description', words: 50 },
}

/**
 * The run request for a button.
 *
 * @since 1.0.0
 *
 * @param {Object}   options
 * @param {string}   options.button  `write`, `improve` or `shorten`.
 * @param {string}   options.field   `description` or `short_description`.
 * @param {Object}   options.facts   Product facts, with the current name and field texts.
 * @param {string}   options.text    The field's current text.
 * @param {Object[]} options.library Library entries (from `buildLibrary()`, flattened).
 * @param {string}   options.tier    `standard` or `premium`.
 * @param {number}   options.postId  Product ID.
 * @returns {Object|null} Request for `useWritingRun().start()`, or null when Improve or Shorten has no text to work on.
 */
export function productRunRequest({ button, field, facts, text, library, tier, postId }) {
    const setup = FIELD_TOOLS[field]
    const fieldName = field === 'description' ? 'product description' : 'product short description'
    const base = { kind: 'tool', tier, language: 'auto', post_id: postId || 0, voice_id: '' }

    if (button === 'write') {
        const entry = library.find((item) => item.kind === 'tool' && item.id === setup.tool)
        if (entry) {
            return toolRunRequest(entry, { values: initialValues(entry, facts), tier, maxWords: entry.defaultWords, voiceId: '', postId })
        }
        return {
            ...base,
            action: 'freeform',
            tool: setup.tool,
            max_words: setup.words,
            input: {
                prompt: `Write a ${fieldName} for the product described in the context. ${field === 'description' ? 'Persuasive, scannable, with short paragraphs and a feature list.' : 'One or two short sentences.'} Use only the facts given.`,
                context: factsText(facts),
            },
        }
    }

    const words = countWords(text)
    if (words === 0) return null
    const improve = button === 'improve'

    return {
        ...base,
        action: 'freeform',
        tool: improve ? 'product_improve' : 'product_shorten',
        max_words: improve ? Math.min(MAX_RUN_WORDS, Math.max(60, Math.ceil(words * 1.3))) : Math.max(15, Math.ceil(words / 2)),
        input: {
            prompt: improve
                ? `Improve this ${fieldName}: clearer, more persuasive and easier to scan. Keep every fact, the format and the language.`
                : `Shorten this ${fieldName} to about half its length. Keep the key selling points, the format and the language.`,
            context: text,
        },
    }
}

/**
 * The credits a run may cost, before it starts.
 *
 * @since 1.0.0
 *
 * @param {Object|null} request A request from {@see productRunRequest}, or null when the button has nothing to work on.
 * @param {Object}      context Cloud context, with the `pricing.writing` block when Statute Cloud reports it.
 * @returns {{min: number, max: number}|null} Credit range, or null when there is no request or the price is unknown.
 */
export function productRunEstimate(request, context) {
    if (!request) return null
    const input = request.input || {}
    // Like the inline commands, a rewrite counts the text it works on, not its instruction.
    const sent = input.fields || (typeof input.context === 'string' ? { context: input.context } : input)
    return estimateFromContext(context, { tier: request.tier, maxWords: request.max_words, inputWords: inputWordsOf(sent) })
}

/**
 * The credits each button may cost, before it runs.
 *
 * @since 1.0.0
 *
 * @param {Object} options As for {@see productRunRequest}, without the button.
 * @param {Object} context Cloud context.
 * @returns {Object<string, {min: number, max: number}|null>} Credit range by button, as {@see productRunEstimate} gives it.
 */
export function productRunEstimates(options, context) {
    return Object.fromEntries(PRODUCT_BUTTONS.map((button) => [button, productRunEstimate(productRunRequest({ ...options, button }), context)]))
}

/**
 * The product facts as context text.
 *
 * @since 1.0.0
 *
 * @param {Object} facts Product facts.
 * @returns {string} One `Label: value` line per known fact.
 */
export function factsText(facts) {
    const labels = {
        product_name: 'Product name',
        product_type: 'Product type',
        attributes: 'Attributes',
        categories: 'Categories',
        price: 'Price',
        description: 'Current description',
        short_description: 'Current short description',
    }
    return Object.entries(labels)
        .filter(([key]) => facts && String(facts[key] || '').trim() !== '')
        .map(([key, label]) => `${label}: ${String(facts[key]).trim()}`)
        .join('\n')
}
