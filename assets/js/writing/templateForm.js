/**
 * Statute SEO - The custom template editor's form.
 *
 * Turns a saved template into an editable form and back. In the form a
 * select field keeps its options as one comma-separated line, each option
 * its value, or `value|label` when the label differs, and a field's
 * name (the `{name}` placeholder in the instructions) is made from its label
 * unless the user typed one.
 *
 * @since 1.0.0
 */

/**
 * A field name from a label: lower case, words joined with underscores.
 *
 * @since 1.0.0
 *
 * @param {string} label Field label.
 * @returns {string} Name of a letter then letters, digits and underscores, at most 40 characters.
 */
export function fieldNameFromLabel(label) {
    return String(label || '')
        .toLowerCase()
        .normalize('NFKD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[^a-z0-9]+/g, '_')
        .replace(/^_+|_+$/g, '')
        // Statute Cloud needs a name that starts with a letter.
        .replace(/^(?=\d)/, 'f_')
        .slice(0, 40)
}

/**
 * The placeholders in instructions that no field has.
 *
 * @since 1.0.0
 *
 * @param {string}   instructions Instructions.
 * @param {Object[]} fields       Form fields with `name`.
 * @returns {string[]} Placeholder names, without braces, each once.
 */
export function unknownPlaceholders(instructions, fields) {
    const names = new Set(fields.map((field) => field.name))
    const found = [...String(instructions || '').matchAll(/\{([a-z][a-z0-9_]*)\}/g)].map((match) => match[1])
    return [...new Set(found)].filter((name) => !names.has(name))
}

/**
 * An empty template form.
 *
 * @since 1.0.0
 *
 * @returns {Object} Form.
 */
export function emptyTemplateForm() {
    return { id: 0, name: '', category: 'other', description: '', fields: [], instructions: '', voice_id: '', tier: 'standard' }
}

/**
 * An empty field row.
 *
 * @since 1.0.0
 *
 * @returns {Object} Field row.
 */
export function emptyField() {
    return { name: '', label: '', type: 'text', required: false, help: '', options: '' }
}

/**
 * A saved template as a form.
 *
 * @since 1.0.0
 *
 * @param {Object} template Template from the REST API.
 * @returns {Object} Form.
 */
export function templateToForm(template) {
    return {
        ...emptyTemplateForm(),
        ...template,
        fields: (template.fields || []).map((field) => ({
            name: field.name,
            label: field.label,
            type: field.type,
            required: Boolean(field.required),
            help: field.help || '',
            options: (field.options || []).map((option) => (option.label && option.label !== option.value ? `${option.value}|${option.label}` : option.value)).join(', '),
        })),
    }
}

/**
 * A form as the body to save.
 *
 * @since 1.0.0
 *
 * @param {Object} form Form.
 * @returns {Object} Template fields for `POST` or `PUT /write/templates`.
 */
export function formToTemplate(form) {
    return {
        name: form.name.trim(),
        category: form.category,
        description: form.description.trim(),
        instructions: form.instructions.trim(),
        voice_id: form.voice_id,
        tier: form.tier,
        fields: form.fields
            .filter((field) => field.label.trim() !== '' || field.name.trim() !== '')
            .map((field) => ({
                name: field.name.trim() || fieldNameFromLabel(field.label),
                label: field.label.trim(),
                type: field.type,
                required: field.required,
                help: field.help.trim(),
                options: field.type === 'select' ? field.options.split(',').map((option) => option.trim()).filter(Boolean).map(optionFromText) : [],
            })),
    }
}

/**
 * An option from its text in the form: `value` or `value|label`.
 *
 * @param {string} text Option text.
 * @returns {{value: string, label: string}} Option.
 */
function optionFromText(text) {
    const [value, ...label] = text.split('|')
    const name = label.join('|').trim()
    return { value: value.trim(), label: name || value.trim() }
}
