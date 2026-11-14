/**
 * Statute SEO - Plugin REST client for the writing tools library.
 *
 * Calls `statute-seo/v1/write/tools` (the built-in tools from Statute Cloud
 * and the site's custom templates), `write/tools/product` (the facts that
 * prefill the Product tools) and `write/templates` (managing templates).
 *
 * @since 1.0.0
 */
import { cloudRequest } from '@/js/cloud/cloudContext'

/**
 * The tools library.
 *
 * @since 1.0.0
 *
 * @returns {Promise<{available: boolean, categories: Object[], tools: Object[], templates: Object[], error?: string}>} Built-in tools and custom templates.
 */
export function listTools() {
    return cloudRequest('write/tools')
}

/**
 * The facts about a WooCommerce product.
 *
 * @since 1.0.0
 *
 * @param {number} postId Product ID.
 * @returns {Promise<{product: Object|null}>} Name, type, attributes, categories, price, description and short description; null for a post that is not a product.
 */
export function productFacts(postId) {
    return cloudRequest('write/tools/product', { query: { post_id: postId } })
}

/**
 * Every custom template, with its instructions.
 *
 * @since 1.0.0
 *
 * @returns {Promise<{templates: Object[], max: number}>} Templates and the most a site can have.
 */
export function listTemplates() {
    return cloudRequest('write/templates')
}

/**
 * Create a template.
 *
 * @since 1.0.0
 *
 * @param {Object} template name, category, description, fields, instructions, voice_id, tier.
 * @returns {Promise<Object>} The saved template.
 */
export function createTemplate(template) {
    return cloudRequest('write/templates', { method: 'POST', body: JSON.stringify(template) })
}

/**
 * Update a template.
 *
 * @since 1.0.0
 *
 * @param {number} id       Template ID.
 * @param {Object} template Fields, as for {@see createTemplate}.
 * @returns {Promise<Object>} The saved template.
 */
export function updateTemplate(id, template) {
    return cloudRequest(`write/templates/${encodeURIComponent(id)}`, { method: 'PUT', body: JSON.stringify(template) })
}

/**
 * Delete a template.
 *
 * @since 1.0.0
 *
 * @param {number} id Template ID.
 * @returns {Promise<{deleted: boolean}>} Result.
 */
export function deleteTemplate(id) {
    return cloudRequest(`write/templates/${encodeURIComponent(id)}`, { method: 'DELETE' })
}

export default { listTools, productFacts, listTemplates, createTemplate, updateTemplate, deleteTemplate }
