/**
 * Statute SEO - JSON-LD preview object for the drawer Schema tab.
 *
 * The SEO title and meta description can hold template variables such as
 * %sep% and %sitename%. The front end resolves them in the schema it outputs,
 * so the preview resolves them the same way and never shows a raw variable.
 *
 * @since 1.0.0
 */
import { effectiveSchemaType } from './schemaType'

/**
 * Build the JSON-LD preview object for the current post.
 *
 * Matches the front end: the type is the one the Schema tab select names
 * (TechArticle for a knowledge base article with no type of its own, say) and
 * is left out when the post outputs none, the name falls back to the post
 * title when the post has no SEO title, and the description is the resolved
 * SEO meta description.
 *
 * @since 1.0.0
 *
 * @param {Object}   store           Drawer store with fields, defaults, schemaTypeEditable, objectLabel and objectUrl.
 * @param {Function} resolveTemplate Resolver that substitutes template variables in a string.
 * @returns {Object} JSON-LD preview object.
 */
export function buildJsonLdPreview(store, resolveTemplate) {
    const fields = store.fields || {}
    const type = effectiveSchemaType(store)
    const obj = { '@context': 'https://schema.org' }
    if (type && 'none' !== type) obj['@type'] = type
    obj.name = fields._statute_seo_title ? resolveTemplate(fields._statute_seo_title) : (store.objectLabel || '')
    obj.description = fields._statute_seo_meta_description ? resolveTemplate(fields._statute_seo_meta_description) : ''
    if (store.objectUrl) obj.url = store.objectUrl
    return obj
}

/**
 * Turn JSON text into HTML with syntax-highlight spans for the preview.
 *
 * The text is HTML-escaped first, so markup saved in a schema value shows as
 * text and never runs when the preview is rendered with v-html. Quotes are
 * left as they are: the highlighter finds strings by them, and inside the
 * preview's text they cannot open an attribute. Keys get .c-kw and string
 * values get .c-str.
 *
 * @since 1.0.0
 *
 * @param {string} json JSON text, as JSON.stringify returns it.
 * @returns {string} Escaped HTML with highlight spans.
 */
export function highlightJson(json) {
    const escaped = json
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')

    return escaped.replace(
        /("(?:[^"\\]|\\.)*")(\s*:)?/g,
        (match, str, colon) => {
            if (colon) {
                return `<span class="c-kw">${str}</span>${colon}`
            }
            return `<span class="c-str">${str}</span>`
        },
    )
}
