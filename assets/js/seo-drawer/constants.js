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
])
