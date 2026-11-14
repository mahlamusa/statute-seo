/**
 * Tests for turning AI output into HTML.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { outputToHtml } from '@/js/writing/outputHtml'

describe('outputToHtml', () => {
    it('turns Markdown bold, italics and code in list items into tags', () => {
        expect(outputToHtml('- **Tools**: why it matters\n- *Pests* and `code`')).toBe(
            '<ul><li><strong>Tools</strong>: why it matters</li><li><em>Pests</em> and <code>code</code></li></ul>'
        )
    })

    it('turns a # line into a heading and a Markdown link into a link', () => {
        expect(outputToHtml('## Missing heading\nSome **bold** text with [a link](https://example.com).')).toBe(
            '<h2>Missing heading</h2>\n<p>Some <strong>bold</strong> text with <a href="https://example.com">a link</a>.</p>'
        )
    })

    it('keeps inline HTML tags instead of escaping them', () => {
        expect(outputToHtml('Use <strong>this</strong> one')).toBe('<p>Use <strong>this</strong> one</p>')
    })

    it('escapes text without HTML and leaves snake_case and arithmetic alone', () => {
        expect(outputToHtml('a < b and snake_case_word and 2*3*4')).toBe('<p>a &lt; b and snake_case_word and 2*3*4</p>')
    })

    it('passes block HTML through untouched', () => {
        expect(outputToHtml('<p>Already <em>html</em></p>')).toBe('<p>Already <em>html</em></p>')
    })

    it('does not link non-http URLs', () => {
        expect(outputToHtml('[x](javascript:alert(1))')).toBe('<p>[x](javascript:alert(1))</p>')
    })
})
