/**
 * Statute SEO - The Posts list **Add new with AI** button.
 *
 * Adds a button beside **Add New** on the list screen of each post type the
 * SEO settings cover. It opens a new draft with the article wizard open.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'
import { newDraftUrl } from './articleDraft'

/**
 * Add the button.
 *
 * @since 1.0.0
 *
 * @param {Object}   options
 * @param {string[]} options.postTypes Post types the button may appear for.
 * @param {Object}   [env]   `window`, replaceable for tests.
 * @returns {boolean} True when the button was added.
 */
export function installAddNewWithAi({ postTypes }, env = window) {
    const doc = env.document
    if (!doc.body.classList.contains('edit-php') || doc.querySelector('.statute-seo-add-with-ai')) return false
    const addNew = doc.querySelector('.wrap .page-title-action')
    if (!addNew) return false

    const postType = new URL(env.location.href).searchParams.get('post_type') || 'post'
    if (!postTypes.includes(postType)) return false

    const button = doc.createElement('a')
    button.className = 'page-title-action statute-seo-add-with-ai'
    button.href = newDraftUrl(postType, env)
    button.textContent = __( 'Add new with AI', 'statute-seo' )
    addNew.insertAdjacentElement('afterend', button)
    return true
}
