/**
 * Statute SEO - Drawer-wide constants.
 *
 * @since 1.0.0
 */

import { __ } from '@wordpress/i18n'

export const OBJECT_TYPES = Object.freeze({
    POST: 'post',
    TERM: 'term',
    USER: 'user',
})

export const OBJECT_TYPE_VALUES = Object.freeze([
    OBJECT_TYPES.POST,
    OBJECT_TYPES.TERM,
    OBJECT_TYPES.USER,
])

/**
 * Template variables offered as chips in the SEO title / description / social
 * fields. Each `token` is the `%percent%` placeholder the server resolves at
 * render time (see MetaOutput::replace_title_vars); only tokens the frontend
 * actually resolves are listed here so a chip never renders to nothing.
 *
 * @since 1.0.0
 */
export const TEMPLATE_VARIABLES = Object.freeze([
    { token: '%title%', label: __( 'Post Title', 'statute-seo' ), description: __( 'The title of the current post, page, term, or author.', 'statute-seo' ) },
    { token: '%excerpt%', label: __( 'Post Excerpt', 'statute-seo' ), description: __( 'The excerpt (or trimmed content) of the current post.', 'statute-seo' ) },
    { token: '%sitename%', label: __( 'Site Name', 'statute-seo' ), description: __( 'Your site title from Settings → General.', 'statute-seo' ) },
    { token: '%sitedesc%', label: __( 'Tagline', 'statute-seo' ), description: __( 'Your site tagline from Settings → General.', 'statute-seo' ) },
    { token: '%sep%', label: __( 'Separator', 'statute-seo' ), description: __( 'The title separator character (e.g. “-”).', 'statute-seo' ) },
    { token: '%term_title%', label: __( 'Term Name', 'statute-seo' ), description: __( 'The name of the current category, tag, or taxonomy term.', 'statute-seo' ) },
    { token: '%primary_category%', label: __( 'Primary Category', 'statute-seo' ), description: __( 'The primary category of the current post, or its first category when none is chosen.', 'statute-seo' ) },
])

/**
 * Value of the Posts-list "Optimize SEO" bulk action (BulkActions::ACTION_OPTIMIZE).
 *
 * @since 1.0.0
 */
export const BULK_OPTIMIZE_ACTION = 'statute_seo_bulk_optimize'

/**
 * Value of the Posts-list "Generate SEO titles and descriptions" bulk action (BulkActions::ACTION_META).
 *
 * @since 1.0.0
 */
export const BULK_META_ACTION = 'statute_seo_bulk_meta'

/**
 * Request field the scope modal adds to the bulk action form (BulkActions::GROUPS_FIELD).
 *
 * @since 1.0.0
 */
export const OPTIMIZE_GROUPS_FIELD = 'statute_seo_optimize_groups'

/**
 * Request field set when the modal's featured image option is checked (BulkActions::FEATURED_IMAGE_FIELD).
 *
 * @since 1.0.0
 */
export const OPTIMIZE_FEATURED_IMAGE_FIELD = 'statute_seo_optimize_featured_image'

/**
 * Request field with how many selected posts the modal left out for lack of an audit (BulkActions::NOT_AUDITED_FIELD).
 *
 * @since 1.0.0
 */
export const OPTIMIZE_NOT_AUDITED_FIELD = 'statute_seo_optimize_not_audited'

/**
 * Optimize scope groups, in display order (keys match OptimizeMetrics::GROUPS).
 *
 * @since 1.0.0
 */
export const OPTIMIZE_GROUPS = Object.freeze([
    { key: 'seo_title',        label: __( 'SEO title', 'statute-seo' ) },
    { key: 'meta_description', label: __( 'Meta description', 'statute-seo' ) },
    { key: 'focus_keywords',   label: __( 'Focus keywords', 'statute-seo' ) },
    { key: 'body',             label: __( 'Body content', 'statute-seo' ) },
    { key: 'internal_links',   label: __( 'Internal links', 'statute-seo' ) },
    { key: 'image_alt',        label: __( 'Image alt text', 'statute-seo' ) },
])

/**
 * Groups selected by the "SEO meta only" preset.
 *
 * @since 1.0.0
 */
export const SEO_META_ONLY_GROUPS = Object.freeze(['seo_title', 'meta_description', 'focus_keywords'])
