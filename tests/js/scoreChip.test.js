/**
 * Tests for the shared ScoreChip component and the props its callers bind.
 *
 * @since 1.0.0
 */
import { readFileSync, readdirSync } from 'fs'
import path from 'path'
import { fileURLToPath } from 'url'
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { describe, expect, it } from 'vitest'
import ScoreChip from '@/js/components/ui/ScoreChip.vue'

const jsRoot = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../assets/js')

/**
 * Render the chip to an HTML string for the given score.
 *
 * @since 1.0.0
 *
 * @param {number|null} value Score passed to the chip.
 *
 * @returns {Promise<string>} Rendered chip markup.
 */
function renderChip(value) {
    return renderToString(createSSRApp(ScoreChip, { value }))
}

/**
 * Collect every `<ScoreChip ...>` opening tag in the Vue files under assets/js.
 *
 * @since 1.0.0
 *
 * @returns {Array<{file: string, tag: string}>} The tags with their file path.
 */
function scoreChipTags() {
    return readdirSync(jsRoot, { recursive: true })
        .filter((file) => file.endsWith('.vue'))
        .flatMap((file) => [...readFileSync(path.join(jsRoot, file), 'utf8').matchAll(/<ScoreChip\b[^>]*>/g)]
            .map(([tag]) => ({ file, tag })))
}

describe('ScoreChip', () => {
    it('shows the score and its band label', async () => {
        const good = await renderChip(72)
        expect(good).toContain('>72<')
        expect(good).toContain('Good')

        const critical = await renderChip(0)
        expect(critical).toContain('>0<')
        expect(critical).toContain('Critical')
    })

    it('shows the No data band without a score', async () => {
        const html = await renderChip(null)
        expect(html).toContain('—')
        expect(html).toContain('No data')
    })

    it('is given its score through the value prop by every caller', () => {
        const tags = scoreChipTags()
        expect(tags.length).toBeGreaterThan(0)
        for (const { file, tag } of tags) {
            expect(tag, file).toMatch(/:value=/)
            expect(tag, file).not.toMatch(/:score=/)
        }
    })
})
