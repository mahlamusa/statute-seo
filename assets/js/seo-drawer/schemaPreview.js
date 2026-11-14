/**
 * Statute SEO - JSON-LD preview object for the drawer Schema tab.
 *
 * The SEO title and meta description can hold template variables such as
 * %sep% and %sitename%. The front end resolves them in the schema it outputs,
 * so the preview resolves them the same way and never shows a raw variable.
 *
 * @since 1.0.0
 */

/**
 * Build the JSON-LD preview object for the current post.
 *
 * Matches the front end: the name falls back to the post title when the
 * post has no SEO title, and the description is the resolved SEO meta
 * description.
 *
 * @since 1.0.0
 *
 * @param {Object}   store           Drawer store with fields, objectLabel and objectUrl.
 * @param {Function} resolveTemplate Resolver that substitutes template variables in a string.
 * @returns {Object} JSON-LD preview object.
 */
export function buildJsonLdPreview(store, resolveTemplate) {
    const fields = store.fields || {}
    const obj = {
        '@context': 'https://schema.org',
        '@type': fields._statute_seo_schema_type || 'Article',
        name: fields._statute_seo_title ? resolveTemplate(fields._statute_seo_title) : (store.objectLabel || ''),
        description: fields._statute_seo_meta_description ? resolveTemplate(fields._statute_seo_meta_description) : '',
    }
    if (store.objectUrl) obj.url = store.objectUrl
    return obj
}
