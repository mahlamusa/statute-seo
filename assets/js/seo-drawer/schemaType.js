/**
 * Statute SEO - Schema type choices for the drawer Schema tab.
 *
 * The server sends the type a post outputs when it picks none of its own
 * (`defaults._statute_seo_schema_type`, from RichSnippet::get_default_schema_type())
 * and whether a type picked on the post is output at all
 * (`schemaTypeEditable`, true only while the Rich Snippet module is on). The
 * select and the JSON-LD preview both read the type from here, so they always
 * name the same type and match the front end.
 *
 * @since 1.0.0
 */
import { __, sprintf } from '@wordpress/i18n'

/**
 * Types a post can pick. Every one has a schema builder: the Article
 * subtypes in SchemaOutput, the others in RichSnippet. Product schema comes
 * from the WooCommerce integration.
 *
 * @since 1.0.0
 *
 * @type {string[]}
 */
export const SCHEMA_TYPES = [
    'Article',
    'BlogPosting',
    'NewsArticle',
    'TechArticle',
    'FAQ',
    'HowTo',
    'Recipe',
    'Event',
    'LocalBusiness',
]

/**
 * The schema type the post takes when it picks none of its own.
 *
 * @since 1.0.0
 *
 * @param {Object} store Drawer store with defaults.
 * @returns {string} Default type, empty when the post outputs no article schema.
 */
export function defaultSchemaType(store) {
    return store.defaults?._statute_seo_schema_type || ''
}

/**
 * The schema type the front end outputs for the post.
 *
 * The type picked on the post counts only while it is editable; otherwise,
 * or when none is picked, the post takes its default type.
 *
 * @since 1.0.0
 *
 * @param {Object} store Drawer store with fields, defaults and schemaTypeEditable.
 * @returns {string} Schema type, empty or `none` when the post outputs none.
 */
export function effectiveSchemaType(store) {
    const picked = store.schemaTypeEditable ? store.fields?._statute_seo_schema_type : ''
    return picked || defaultSchemaType(store)
}

/**
 * Label of the select's empty option, which names the default type.
 *
 * @since 1.0.0
 *
 * @param {Object} store Drawer store with defaults.
 * @returns {string} Option label, such as "Default (TechArticle)".
 */
export function defaultOptionLabel(store) {
    const type = defaultSchemaType(store)
    if (!type) {
        return __( 'Default (no article schema)', 'statute-seo' )
    }
    /* translators: %s: schema.org type, such as TechArticle. */
    return sprintf( __( 'Default (%s)', 'statute-seo' ), type )
}

/**
 * Options of the schema type select.
 *
 * The empty option names the default type. A type outside the list, such as
 * one imported from another SEO plugin, is kept as an option while it is
 * picked and, for the type the post loaded with, for the rest of the drawer
 * session, so the user can pick it again after trying another.
 *
 * @since 1.0.0
 *
 * @param {Object} store Drawer store with fields, defaults and loadedSchemaType.
 * @returns {{value: string, label: string}[]} Options, the default first.
 */
export function schemaTypeOptions(store) {
    const options = [ { value: '', label: defaultOptionLabel(store) } ]
    const extra = [ store.loadedSchemaType, store.fields?._statute_seo_schema_type ]
        .filter((type, index, list) => type && !SCHEMA_TYPES.includes(type) && list.indexOf(type) === index)
    const types = [ ...SCHEMA_TYPES, ...extra ]
    types.forEach((type) => {
        options.push({ value: type, label: 'none' === type ? __( 'None', 'statute-seo' ) : type })
    })
    return options
}
