/**
 * A fake answer of `GET statute-seo/v1/write/tools` for the writing tools tests.
 *
 * @since 1.0.0
 */

/**
 * The catalogue: two built-in tools in two categories and one custom template.
 *
 * @since 1.0.0
 *
 * @returns {Object} `{ available, categories, tools, templates }`.
 */
export function fakeToolCatalogue() {
    return {
        available: true,
        categories: [
            { id: 'product', label: 'Product' },
            { id: 'blog', label: 'Blog' },
        ],
        tools: [
            {
                id: 'product_description',
                action: 'tool',
                category: 'product',
                name: 'Product description',
                description: 'A persuasive description.',
                min_words: 50,
                max_words: 600,
                default_words: 250,
                fields: [
                    { name: 'product_name', label: 'Product name', type: 'text', required: true, help: '', placeholder: '', max_length: 10, options: [] },
                    { name: 'attributes', label: 'Attributes', type: 'textarea', required: false, help: '', placeholder: '', max_length: 2000, options: [] },
                    { name: 'tone', label: 'Tone', type: 'select', required: true, help: '', placeholder: '', max_length: 200, options: [{ value: 'fun', label: 'Fun' }, { value: 'calm', label: 'Calm' }] },
                ],
            },
            {
                id: 'introduction',
                action: 'tool',
                category: 'blog',
                name: 'Introduction',
                description: 'Opens a post.',
                min_words: 30,
                max_words: 300,
                default_words: 120,
                fields: [{ name: 'topic', label: 'Topic', type: 'text', required: true, help: '', placeholder: '', max_length: 200, options: [] }],
            },
        ],
        templates: [
            {
                id: 12,
                name: 'Event invite',
                category: 'email',
                description: 'Invite customers.',
                fields: [{ name: 'event', label: 'Event', type: 'text', required: true, help: '', placeholder: '', max_length: 500, options: [] }],
                voice_id: 'voice-1',
                tier: 'premium',
                custom: true,
            },
        ],
    }
}
