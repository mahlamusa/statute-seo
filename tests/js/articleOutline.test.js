/**
 * Tests for the article wizard's outline editor.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import {
    MAX_SECTIONS,
    MAX_SUBHEADINGS,
    addSection,
    addSubheading,
    createSection,
    focusAfterRemoval,
    moveSection,
    outlineForRequest,
    outlineFrom,
    outlineProblem,
    removeSection,
    removeSubheading,
    renameSection,
    renameSubheading,
    toggleBrief,
} from '@/js/writing/wizard/outline'

const headings = (outline) => outline.map((section) => section.heading)

describe('outline editor', () => {
    const base = () => outlineFrom([
        { heading: 'Fit', subheadings: ['Toe box'] },
        { heading: 'Grip', subheadings: [] },
        { heading: 'Price' },
    ])

    it('builds an outline with unique keys from suggested sections', () => {
        const outline = base()
        expect(headings(outline)).toEqual(['Fit', 'Grip', 'Price'])
        expect(outline[2].subheadings).toEqual([])
        expect(new Set(outline.map((section) => section.key)).size).toBe(3)
        expect(outline.every((section) => section.brief === false)).toBe(true)
    })

    it('adds a section after another or at the end, never past the limit', () => {
        const outline = base()
        expect(headings(addSection(outline, 0))).toEqual(['Fit', '', 'Grip', 'Price'])
        expect(headings(addSection(outline))).toEqual(['Fit', 'Grip', 'Price', ''])
        const full = Array.from({ length: MAX_SECTIONS }, (item, i) => createSection(`S${i}`))
        expect(addSection(full)).toBe(full)
    })

    it('removes, renames and marks a section brief without changing the original', () => {
        const outline = base()
        expect(headings(removeSection(outline, 1))).toEqual(['Fit', 'Price'])
        expect(renameSection(outline, 0, 'Sizing')[0].heading).toBe('Sizing')
        expect(renameSection(outline, 0, 'x'.repeat(400))[0].heading).toHaveLength(300)
        expect(toggleBrief(outline, 2)[2].brief).toBe(true)
        expect(toggleBrief(toggleBrief(outline, 2), 2)[2].brief).toBe(false)
        expect(headings(outline)).toEqual(['Fit', 'Grip', 'Price'])
        expect(outline[2].brief).toBe(false)
    })

    it('moves a section, as drag and drop and the move buttons do', () => {
        const outline = base()
        expect(headings(moveSection(outline, 0, 2))).toEqual(['Grip', 'Price', 'Fit'])
        expect(headings(moveSection(outline, 2, 0))).toEqual(['Price', 'Fit', 'Grip'])
        expect(moveSection(outline, 0, 0)).toBe(outline)
        expect(moveSection(outline, -1, 1)).toBe(outline)
        expect(moveSection(outline, 0, 3)).toBe(outline)
    })

    it('adds, renames and removes subheadings up to the limit', () => {
        let outline = addSubheading(base(), 0)
        expect(outline[0].subheadings).toEqual(['Toe box', ''])
        outline = renameSubheading(outline, 0, 1, 'Heel')
        expect(outline[0].subheadings).toEqual(['Toe box', 'Heel'])
        outline = removeSubheading(outline, 0, 0)
        expect(outline[0].subheadings).toEqual(['Heel'])

        const full = [createSection('A', Array.from({ length: MAX_SUBHEADINGS }, (item, i) => `S${i}`))]
        expect(addSubheading(full, 0)).toBe(full)
        expect(addSubheading(full, 5)).toBe(full)
    })

    it('reports what keeps an outline from being written', () => {
        expect(outlineProblem([])).toBe('empty')
        expect(outlineProblem(renameSection(base(), 1, '  '))).toBe('missing_heading')
        expect(outlineProblem(base())).toBe('')
    })

    it('sends trimmed headings, no empty subheadings and no local keys', () => {
        const outline = toggleBrief(renameSubheading(addSubheading(renameSection(base(), 0, ' Fit '), 1), 0, 0, ' Toe '), 1)
        expect(outlineForRequest(outline)).toEqual([
            { heading: 'Fit', subheadings: ['Toe'], brief: false },
            { heading: 'Grip', subheadings: [], brief: true },
            { heading: 'Price', subheadings: [], brief: false },
        ])
    })

    it('moves focus to the next item after a removal, or to the add button after the last', () => {
        expect(focusAfterRemoval(1, 3)).toBe(1)
        expect(focusAfterRemoval(3, 3)).toBe(-1)
        expect(focusAfterRemoval(0, 0)).toBe(-1)
    })
})
