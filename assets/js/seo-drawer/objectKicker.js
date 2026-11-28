/**
 * Statute SEO - The kicker line of the SEO drawer header.
 *
 * Names the open object by its type and ID, such as "Article · #14". A post
 * is named by its post type's singular label and a term by its taxonomy's
 * singular label, which the drawer loads with the object's fields, so a page
 * says Page, a Licensio Knowledge Base article says Article and a category
 * says Category. Until that label has loaded, only the ID shows.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'
import { OBJECT_TYPES } from './constants'

/**
 * The kicker line of an object.
 *
 * @since 1.0.0
 *
 * @param {string} type          Object type: 'post', 'term' or 'user'.
 * @param {number|string} id     Object ID.
 * @param {string} objectTypeLabel Singular label of the post's type or the term's taxonomy; empty for users and while loading.
 * @returns {string} The kicker line.
 */
export function objectKicker(type, id, objectTypeLabel) {
    const typeLabel = {
        [OBJECT_TYPES.POST]: objectTypeLabel,
        [OBJECT_TYPES.TERM]: objectTypeLabel,
        [OBJECT_TYPES.USER]: __( 'User', 'statute-seo' ),
    }[type] || ''

    return typeLabel ? `${typeLabel} · #${id}` : `#${id}`
}
