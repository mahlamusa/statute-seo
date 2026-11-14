/**
 * Statute SEO - The writing tools library: what to list and what to run.
 *
 * Framework-free helpers shared by the drawer Write tab, the AI page Write
 * tab and the product screen. A library entry is a built-in tool from the
 * Statute Cloud catalogue (`kind: 'tool'`) or a site custom template
 * (`kind: 'custom'`), with the same form shape: `fields` of `name`,
 * `label`, `type` (`text`, `textarea`, `select`), `required`, `help`,
 * `placeholder`, `max_length` and `options`.
 *
 * Runs: a tool run is the `tool` action with `{ tool, fields }`; the
 * catalogue's Freeform tool runs as the `freeform` action with its fields
 * (`prompt`, `context`) as the input; a template run is the `custom` action
 * with `{ template_id, fields }` (the site adds the saved instructions).
 * `max_words` is always sent: the tool's default length unless the user
 * picks another within its range. Make longer and Make shorter rewrite the last
 * result with the `freeform` action.
 *
 * @since 1.0.0
 */
import { countWords } from './estimate'

// Most words one run may write, as the plugin's run validator allows.
export const MAX_RUN_WORDS = 4000

// Product facts that prefill a field of the same name.
export const PRODUCT_FIELDS = ['product_name', 'product_type', 'attributes', 'categories', 'price', 'description', 'short_description']

/**
 * The library, grouped by category.
 *
 * @since 1.0.0
 *
 * @param {Object}   catalogue Answer of `GET /write/tools`: `categories`, `tools` and `templates`.
 * @param {Object}   [labels]  Fallback category labels by ID, for categories only custom templates use.
 * @returns {Array<{id: string, label: string, entries: Object[]}>} Categories with their entries, built-in tools first, empty categories left out.
 */
export function buildLibrary(catalogue, labels = {}) {
    const categories = new Map()
    const add = (id, label) => {
        if (!categories.has(id)) categories.set(id, { id, label: label || labels[id] || capitalize(id), entries: [] })
        return categories.get(id)
    }

    for (const category of (catalogue && catalogue.categories) || []) add(category.id, category.label)

    for (const tool of (catalogue && catalogue.tools) || []) {
        add(tool.category).entries.push({
            key: `tool:${tool.id}`,
            kind: 'tool',
            action: tool.action === 'freeform' ? 'freeform' : 'tool',
            id: tool.id,
            name: tool.name,
            description: tool.description || '',
            category: tool.category,
            fields: tool.fields || [],
            minWords: tool.min_words || 1,
            maxWords: tool.max_words || MAX_RUN_WORDS,
            defaultWords: tool.default_words || tool.max_words || 400,
            tier: '',
            voiceId: '',
        })
    }

    for (const template of (catalogue && catalogue.templates) || []) {
        add(template.category || 'other').entries.push({
            key: `custom:${template.id}`,
            kind: 'custom',
            action: 'custom',
            id: template.id,
            name: template.name,
            description: template.description || '',
            category: template.category || 'other',
            fields: template.fields || [],
            minWords: 1,
            maxWords: MAX_RUN_WORDS,
            defaultWords: 400,
            tier: template.tier || '',
            voiceId: template.voice_id || '',
        })
    }

    return [...categories.values()].filter((category) => category.entries.length > 0)
}

/**
 * The categories and entries that match a search.
 *
 * @since 1.0.0
 *
 * @param {Array} library From {@see buildLibrary}.
 * @param {string} query  Search text; matches the name, the description and the category label, case-insensitively.
 * @returns {Array} Categories with only the matching entries; empty ones left out.
 */
export function filterLibrary(library, query) {
    const needle = String(query || '').trim().toLocaleLowerCase()
    if (needle === '') return library

    return library
        .map((category) => ({
            ...category,
            entries: category.entries.filter((entry) => `${entry.name} ${entry.description} ${category.label}`.toLocaleLowerCase().includes(needle)),
        }))
        .filter((category) => category.entries.length > 0)
}

/**
 * The first values of an entry's form.
 *
 * @since 1.0.0
 *
 * @param {Object}      entry   Library entry.
 * @param {Object|null} [facts] Product facts, which fill the fields named after them.
 * @returns {Object} Values by field name: the fact, the first option of a required select, or empty.
 */
export function initialValues(entry, facts = null) {
    const values = {}
    for (const field of entry.fields) {
        if (facts && PRODUCT_FIELDS.includes(field.name) && facts[field.name]) {
            values[field.name] = String(facts[field.name]).slice(0, field.max_length || undefined)
        } else if (field.type === 'select' && field.required && field.options.length > 0) {
            values[field.name] = field.options[0].value
        } else {
            values[field.name] = ''
        }
    }
    return values
}

/**
 * The first problem with a form, in the order of its fields.
 *
 * @since 1.0.0
 *
 * @param {Object} entry  Library entry.
 * @param {Object} values Values by field name.
 * @returns {{field: string, problem: string}|null} The field and `required`, `too_long` or `not_an_option`, or null when the form can run.
 */
export function firstProblem(entry, values) {
    for (const field of entry.fields) {
        const value = String(values[field.name] || '').trim()
        if (value === '') {
            if (field.required) return { field: field.name, problem: 'required' }
            continue
        }
        if (field.max_length && value.length > field.max_length) return { field: field.name, problem: 'too_long' }
        if (field.type === 'select' && !field.options.some((option) => option.value === value)) return { field: field.name, problem: 'not_an_option' }
    }
    return null
}

/**
 * The run request for an entry.
 *
 * @since 1.0.0
 *
 * @param {Object} entry Library entry.
 * @param {Object} run
 * @param {Object} run.values   Values by field name.
 * @param {string} run.tier     `standard` or `premium`.
 * @param {number} run.maxWords Most words to write.
 * @param {string} run.voiceId  Voice profile ID; empty for the default voice.
 * @param {number} run.postId   Post the run is for; 0 for none.
 * @returns {Object} Request for `useWritingRun().start()`.
 */
export function toolRunRequest(entry, { values, tier, maxWords, voiceId, postId }) {
    const fields = {}
    for (const field of entry.fields) {
        const value = String(values[field.name] || '').trim()
        if (value !== '') fields[field.name] = value
    }

    let input = { template_id: entry.id, fields }
    if (entry.kind === 'tool') input = entry.action === 'freeform' ? fields : { tool: entry.id, fields }

    return {
        action: entry.action,
        kind: entry.kind,
        tool: entry.kind === 'tool' ? entry.id : `custom_${entry.id}`,
        tier,
        language: 'auto',
        max_words: clampWords(maxWords, entry),
        post_id: postId || 0,
        voice_id: voiceId || '',
        input,
    }
}

/**
 * Words a form sends as input, for the estimate.
 *
 * @since 1.0.0
 *
 * @param {Object} values Values by field name.
 * @returns {number} Words.
 */
export function inputWordsOf(values) {
    return countWords(Object.values(values || {}).join(' '))
}

/**
 * The request that makes the last result longer or shorter.
 *
 * Rewrites the result with the `freeform` action, the result sent as
 * context, keeping the history kind, tool, tier, voice and post of the run
 * it came from.
 *
 * @since 1.0.0
 *
 * @param {Object} previous  The request of the run that wrote the result.
 * @param {string} output    The result.
 * @param {string} direction `longer` or `shorter`.
 * @returns {Object} Request for `useWritingRun().start()`.
 */
export function refineRequest(previous, output, direction) {
    const words = Math.max(1, countWords(output))
    const longer = direction === 'longer'
    const prompt = longer
        ? 'Rewrite the text in the context so it is about twice as long. Add useful detail; keep its meaning, facts, format and language.'
        : 'Rewrite the text in the context so it is about half as long. Keep its key points, format and language.'

    return {
        ...previous,
        action: 'freeform',
        max_words: longer ? Math.min(MAX_RUN_WORDS, Math.max(100, words * 2)) : Math.max(20, Math.ceil(words / 2)),
        input: { prompt, context: output },
    }
}

/**
 * Words within an entry's range.
 *
 * @param {number} words Words asked for.
 * @param {Object} entry Library entry.
 * @returns {number} Words.
 */
function clampWords(words, entry) {
    const value = Number(words) || entry.defaultWords
    return Math.max(entry.minWords || 1, Math.min(entry.maxWords || MAX_RUN_WORDS, MAX_RUN_WORDS, value))
}

/**
 * A category ID as a label.
 *
 * @param {string} id Category ID.
 * @returns {string} Label.
 */
function capitalize(id) {
    const text = String(id || '').replace(/[_-]+/g, ' ')
    return text.charAt(0).toUpperCase() + text.slice(1)
}
