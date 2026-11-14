/**
 * Tests for the description shown in the SEO drawer search preview.
 *
 * Without a description of its own, a post's preview must show what the front
 * end prints (the description template with the excerpt trimmed to 30 words),
 * cut to the search snippet length, never the whole post body.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { EXCERPT_WORDS, excerptFromContent, snippetText } from '@/js/seo-drawer/useTemplateResolver'
import { decodeEntities } from '@/js/internal-links/api'

describe('excerptFromContent', () => {
    it('keeps the first 30 words of long content with an ellipsis, like wp_trim_words', () => {
        const words = Array.from({ length: 80 }, (_, i) => `w${i}`)
        const excerpt = excerptFromContent(`<p>${words.join(' ')}</p>`)

        expect(excerpt).toBe(words.slice(0, EXCERPT_WORDS).join(' ') + '…')
    })

    it('strips tags and keeps short content whole', () => {
        expect(excerptFromContent('<p>Short <strong>post</strong> body.</p>')).toBe('Short post body.')
        expect(excerptFromContent('')).toBe('')
    })
})

describe('snippetText', () => {
    it('cuts long text at a word boundary within the limit, with an ellipsis', () => {
        const text = 'Learn how to bake sourdough bread at home with a simple weekend schedule, mixing, stretch and folds, an overnight prove and baking in a lidded pot so it rises.'
        const snippet = snippetText(text, 60)

        expect(snippet.length).toBeLessThanOrEqual(61)
        expect(snippet.endsWith('…')).toBe(true)
        expect(text.startsWith(snippet.slice(0, -1))).toBe(true)
    })

    it('leaves text within the limit unchanged', () => {
        expect(snippetText('A short description.', 160)).toBe('A short description.')
    })
})

describe('server resolved description', () => {
    it('decodes the ellipsis entity WordPress adds to a trimmed excerpt', () => {
        expect(decodeEntities('First words&hellip;')).toBe('First words…')
    })
})
