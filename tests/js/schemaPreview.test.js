/**
 * Tests for the JSON-LD preview in the drawer Schema tab.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { buildJsonLdPreview, highlightJson } from '@/js/seo-drawer/schemaPreview'

const VARS = { '%title%': 'Plan a Garden', '%sep%': '|', '%sitename%': 'Green Thumb', '%excerpt%': 'Grow food.' }

/**
 * Stand-in for the drawer template resolver.
 *
 * @param {string} str Template string.
 * @returns {string} Resolved string.
 */
function resolveTemplate(str) {
    return (str || '').replace(/%[\w-]+%/g, (token) => (VARS[token] !== undefined ? VARS[token] : token))
}

describe('buildJsonLdPreview', () => {
    it('resolves variables in the SEO title and meta description', () => {
        const preview = buildJsonLdPreview({
            schemaTypeEditable: true,
            fields: {
                _statute_seo_schema_type: 'BlogPosting',
                _statute_seo_title: '%title%: 7 Easy Steps %sep% %sitename%',
                _statute_seo_meta_description: '%excerpt% on %sitename%',
            },
            objectUrl: 'https://example.test/garden/',
        }, resolveTemplate)

        expect(preview).toEqual({
            '@context': 'https://schema.org',
            '@type': 'BlogPosting',
            name: 'Plan a Garden: 7 Easy Steps | Green Thumb',
            description: 'Grow food. on Green Thumb',
            url: 'https://example.test/garden/',
        })
    })

    it('uses the post title when the post has no SEO title', () => {
        const preview = buildJsonLdPreview({ fields: {}, objectLabel: 'Plan a Garden' }, resolveTemplate)

        expect(preview.name).toBe('Plan a Garden')
        expect(preview.description).toBe('')
        expect(preview.url).toBeUndefined()
    })

    it('leaves the type out when the post outputs no article schema', () => {
        const preview = buildJsonLdPreview({ fields: {}, defaults: { _statute_seo_schema_type: '' } }, resolveTemplate)

        expect(preview).not.toHaveProperty('@type')
    })

    it('falls back to the default type the server resolves for the post', () => {
        const preview = buildJsonLdPreview({ fields: {}, defaults: { _statute_seo_schema_type: 'TechArticle' } }, resolveTemplate)

        expect(preview['@type']).toBe('TechArticle')
    })

    it('keeps the type picked on the post over the default type', () => {
        const preview = buildJsonLdPreview({
            schemaTypeEditable: true,
            fields: { _statute_seo_schema_type: 'BlogPosting' },
            defaults: { _statute_seo_schema_type: 'TechArticle' },
        }, resolveTemplate)

        expect(preview['@type']).toBe('BlogPosting')
    })

    it('shows the default type when the type picked on the post is not output', () => {
        const preview = buildJsonLdPreview({
            schemaTypeEditable: false,
            fields: { _statute_seo_schema_type: 'BlogPosting' },
            defaults: { _statute_seo_schema_type: 'TechArticle' },
        }, resolveTemplate)

        expect(preview['@type']).toBe('TechArticle')
    })

    it('shows the plain Article and the complex type when the front end prints both', () => {
        const preview = buildJsonLdPreview({
            schemaTypeEditable: true,
            fields: { _statute_seo_schema_type: 'Course', _statute_seo_title: 'Learn Law' },
            defaults: { _statute_seo_schema_type: 'Article' },
            schemaTypesBesideArticle: [ 'Recipe', 'Course' ],
            objectUrl: 'https://example.test/law/',
        }, resolveTemplate)

        expect(preview).toEqual({
            '@context': 'https://schema.org',
            '@graph': [
                { '@type': 'Article', name: 'Learn Law', description: '', url: 'https://example.test/law/' },
                { '@type': 'Course', name: 'Learn Law', description: '', url: 'https://example.test/law/' },
            ],
        })
    })

    it('shows the complex type alone when the front end prints no Article beside it', () => {
        const preview = buildJsonLdPreview({
            schemaTypeEditable: true,
            fields: { _statute_seo_schema_type: 'Course' },
            defaults: { _statute_seo_schema_type: 'Article' },
            schemaTypesBesideArticle: [],
        }, resolveTemplate)

        expect(preview['@type']).toBe('Course')
        expect(preview).not.toHaveProperty('@graph')
    })

    it('shows the Article alone when the picked complex type prints nothing for the post', () => {
        const preview = buildJsonLdPreview({
            schemaTypeEditable: true,
            fields: { _statute_seo_schema_type: 'FAQ' },
            schemaTypesBesideArticle: [ 'FAQ', 'Course' ],
            schemaTypesPrintingNothing: [ 'FAQ' ],
        }, resolveTemplate)

        expect(preview['@type']).toBe('Article')
        expect(preview).not.toHaveProperty('@graph')
    })

    it('shows no type when the picked complex type prints nothing and no Article is printed', () => {
        const preview = buildJsonLdPreview({
            schemaTypeEditable: true,
            fields: { _statute_seo_schema_type: 'FAQ' },
            schemaTypesBesideArticle: [],
            schemaTypesPrintingNothing: [ 'FAQ' ],
        }, resolveTemplate)

        expect(preview).not.toHaveProperty('@type')
    })

    it('names FAQ as FAQPage, the type the front end prints', () => {
        const preview = buildJsonLdPreview({
            schemaTypeEditable: true,
            fields: { _statute_seo_schema_type: 'FAQ' },
            schemaTypesBesideArticle: [ 'FAQ' ],
            schemaTypesPrintingNothing: [],
        }, resolveTemplate)

        expect(preview['@graph'].map((item) => item['@type'])).toEqual([ 'Article', 'FAQPage' ])
    })

    it('keeps one entity for an article type even when complex types print beside an Article', () => {
        const preview = buildJsonLdPreview({
            schemaTypeEditable: true,
            fields: { _statute_seo_schema_type: 'BlogPosting' },
            schemaTypesBesideArticle: [ 'Course' ],
        }, resolveTemplate)

        expect(preview['@type']).toBe('BlogPosting')
        expect(preview).not.toHaveProperty('@graph')
    })
})

describe('highlightJson', () => {
    it('escapes markup in a schema value before adding highlight spans', () => {
        const json = JSON.stringify({ name: '</span><img src=x onerror=alert(1)> & co' }, null, 2)

        const html = highlightJson(json)

        expect(html).not.toContain('<img')
        expect(html).not.toContain('</span><img')
        expect(html).toContain('<span class="c-str">"&lt;/span&gt;&lt;img src=x onerror=alert(1)&gt; &amp; co"</span>')
    })

    it('wraps keys and string values in their spans and leaves numbers as text', () => {
        const json = JSON.stringify({ '@type': 'Recipe', rating: 4.5 }, null, 2)

        const html = highlightJson(json)

        expect(html).toContain('<span class="c-kw">"@type"</span>: <span class="c-str">"Recipe"</span>')
        expect(html).toContain('<span class="c-kw">"rating"</span>: 4.5')
    })
})
