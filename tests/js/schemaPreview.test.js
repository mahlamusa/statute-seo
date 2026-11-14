/**
 * Tests for the JSON-LD preview in the drawer Schema tab.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { buildJsonLdPreview } from '@/js/seo-drawer/schemaPreview'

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
    it('resolves variables in the SEO title', () => {
        const preview = buildJsonLdPreview({
            fields: {
                _statute_seo_schema_type: 'BlogPosting',
                _statute_seo_title: '%title%: 7 Easy Steps %sep% %sitename%',
                _statute_seo_meta_description: 'Grow food.',
            },
            objectUrl: 'https://example.test/garden/',
        }, resolveTemplate)

        expect(preview).toEqual({
            '@context': 'https://schema.org',
            '@type': 'BlogPosting',
            name: 'Plan a Garden: 7 Easy Steps | Green Thumb',
            description: 'Grow food.',
            url: 'https://example.test/garden/',
        })
    })

    it('uses the post title when the post has no SEO title', () => {
        const preview = buildJsonLdPreview({ fields: {}, objectLabel: 'Plan a Garden' }, resolveTemplate)

        expect(preview.name).toBe('Plan a Garden')
        expect(preview.description).toBe('')
        expect(preview['@type']).toBe('Article')
        expect(preview.url).toBeUndefined()
    })
})
