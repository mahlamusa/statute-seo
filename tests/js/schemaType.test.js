/**
 * Tests for the schema type choices in the drawer Schema tab.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { buildJsonLdPreview } from '@/js/seo-drawer/schemaPreview'
import { defaultOptionLabel, effectiveSchemaType, schemaTypeOptions } from '@/js/seo-drawer/schemaType'

/**
 * Drawer store stand-in for a post.
 *
 * @param {string}  defaultType Default type the server sends.
 * @param {string}  saved       Type saved on the post.
 * @param {boolean} editable    Whether the Rich Snippet module is on.
 * @returns {Object} Store.
 */
function store(defaultType, saved = '', editable = true) {
    return {
        schemaTypeEditable: editable,
        fields: { _statute_seo_schema_type: saved },
        defaults: { _statute_seo_schema_type: defaultType },
    }
}

describe('defaultOptionLabel', () => {
    it('names TechArticle for a knowledge base article', () => {
        expect(defaultOptionLabel(store('TechArticle'))).toBe('Default (TechArticle)')
    })

    it('names the site default article type for a post', () => {
        expect(defaultOptionLabel(store('BlogPosting'))).toBe('Default (BlogPosting)')
    })

    it('says there is no article schema when the post outputs none', () => {
        expect(defaultOptionLabel(store(''))).toBe('Default (no article schema)')
    })
})

describe('schemaTypeOptions', () => {
    it('offers every article subtype after the default option', () => {
        const options = schemaTypeOptions(store('TechArticle'))

        expect(options[0]).toEqual({ value: '', label: 'Default (TechArticle)' })
        const values = options.map((option) => option.value)
        expect(values).toEqual(expect.arrayContaining([ 'Article', 'BlogPosting', 'NewsArticle', 'TechArticle' ]))
        expect(values.filter((value) => value === 'TechArticle')).toHaveLength(1)
    })

    it('keeps a saved type outside the list as an option', () => {
        const options = schemaTypeOptions(store('Article', 'none'))

        expect(options[options.length - 1]).toEqual({ value: 'none', label: 'None' })
    })

    it('keeps the type the post loaded with after the user picks another', () => {
        const options = schemaTypeOptions({ ...store('Article', 'BlogPosting'), loadedSchemaType: 'Course' })

        expect(options.map((option) => option.value)).toContain('Course')
    })

    it('lists a loaded type that is still picked once', () => {
        const options = schemaTypeOptions({ ...store('Article', 'Course'), loadedSchemaType: 'Course' })

        expect(options.filter((option) => option.value === 'Course')).toHaveLength(1)
    })
})

describe('effectiveSchemaType', () => {
    it('takes the default type when the post picks none', () => {
        expect(effectiveSchemaType(store('TechArticle'))).toBe('TechArticle')
    })

    it('takes the type picked on the post', () => {
        expect(effectiveSchemaType(store('TechArticle', 'NewsArticle'))).toBe('NewsArticle')
    })

    it('ignores the type picked on the post while it is not output', () => {
        expect(effectiveSchemaType(store('TechArticle', 'NewsArticle', false))).toBe('TechArticle')
    })

    it('names the same type as the JSON-LD preview', () => {
        const cases = [ store('TechArticle'), store('Article', 'NewsArticle'), store('TechArticle', 'Recipe', false) ]
        cases.forEach((s) => {
            expect(buildJsonLdPreview(s, (str) => str)['@type']).toBe(effectiveSchemaType(s))
        })
    })
})
