/**
 * Statute SEO - The article wizard's outline editor.
 *
 * An outline is a list of H2 sections, each with H3 subheadings and a
 * "write briefly" flag. Every function returns a new outline and leaves the
 * one it was given alone, so the editor can keep the previous outline and
 * Vue sees each change. Sections carry a local `key` for list rendering and
 * drag and drop; it is never sent to Statute Cloud.
 *
 * @since 1.0.0
 */

/**
 * Most sections an outline may have (Statute Cloud writes at most 20).
 *
 * @since 1.0.0
 */
export const MAX_SECTIONS = 20

/**
 * Most subheadings a section may have.
 *
 * @since 1.0.0
 */
export const MAX_SUBHEADINGS = 10

/**
 * Longest heading Statute Cloud accepts.
 *
 * @since 1.0.0
 */
export const MAX_HEADING_LENGTH = 300

let nextKey = 0

/**
 * A new section.
 *
 * @since 1.0.0
 *
 * @param {string}   [heading]     Heading.
 * @param {string[]} [subheadings] Subheadings.
 * @param {boolean}  [brief]       Whether to write the section briefly.
 * @returns {{key: string, heading: string, subheadings: string[], brief: boolean}} Section.
 */
export function createSection(heading = '', subheadings = [], brief = false) {
    nextKey += 1
    return { key: `section-${nextKey}`, heading, subheadings: subheadings.slice(0, MAX_SUBHEADINGS), brief }
}

/**
 * An outline from the sections Statute Cloud suggested.
 *
 * @since 1.0.0
 *
 * @param {Array<{heading: string, subheadings: string[]}>} sections Suggested sections.
 * @returns {Object[]} Outline.
 */
export function outlineFrom(sections) {
    return sections.slice(0, MAX_SECTIONS).map((section) => createSection(section.heading, section.subheadings || []))
}

/**
 * Change one section.
 *
 * @since 1.0.0
 *
 * @param {Object[]} outline Outline.
 * @param {number}   index   Section index.
 * @param {function(Object): Object} change Returns the changed section.
 * @returns {Object[]} New outline.
 */
function changeSection(outline, index, change) {
    return outline.map((section, i) => (i === index ? change(section) : section))
}

/**
 * Add a section after another, or at the end.
 *
 * @since 1.0.0
 *
 * @param {Object[]} outline Outline.
 * @param {number}   [after] Index to add after; the end when omitted.
 * @returns {Object[]} New outline, unchanged when it is full.
 */
export function addSection(outline, after = outline.length - 1) {
    if (outline.length >= MAX_SECTIONS) return outline
    const next = outline.slice()
    next.splice(after + 1, 0, createSection())
    return next
}

/**
 * Remove a section.
 *
 * @since 1.0.0
 *
 * @param {Object[]} outline Outline.
 * @param {number}   index   Section index.
 * @returns {Object[]} New outline.
 */
export function removeSection(outline, index) {
    return outline.filter((section, i) => i !== index)
}

/**
 * Rename a section.
 *
 * @since 1.0.0
 *
 * @param {Object[]} outline Outline.
 * @param {number}   index   Section index.
 * @param {string}   heading New heading.
 * @returns {Object[]} New outline.
 */
export function renameSection(outline, index, heading) {
    return changeSection(outline, index, (section) => ({ ...section, heading: String(heading).slice(0, MAX_HEADING_LENGTH) }))
}

/**
 * Turn "write briefly" on or off for a section.
 *
 * @since 1.0.0
 *
 * @param {Object[]} outline Outline.
 * @param {number}   index   Section index.
 * @returns {Object[]} New outline.
 */
export function toggleBrief(outline, index) {
    return changeSection(outline, index, (section) => ({ ...section, brief: !section.brief }))
}

/**
 * Move a section to another place.
 *
 * Used by drag and drop and by the move up and move down buttons.
 *
 * @since 1.0.0
 *
 * @param {Object[]} outline Outline.
 * @param {number}   from    Index of the section to move.
 * @param {number}   to      Index it should end up at.
 * @returns {Object[]} New outline, unchanged for an index outside the outline.
 */
export function moveSection(outline, from, to) {
    if (from === to || from < 0 || to < 0 || from >= outline.length || to >= outline.length) return outline
    const next = outline.slice()
    const [moved] = next.splice(from, 1)
    next.splice(to, 0, moved)
    return next
}

/**
 * Add a subheading to a section.
 *
 * @since 1.0.0
 *
 * @param {Object[]} outline Outline.
 * @param {number}   index   Section index.
 * @returns {Object[]} New outline, unchanged when the section has the most subheadings.
 */
export function addSubheading(outline, index) {
    if (!outline[index] || outline[index].subheadings.length >= MAX_SUBHEADINGS) return outline
    return changeSection(outline, index, (section) => ({ ...section, subheadings: [...section.subheadings, ''] }))
}

/**
 * Rename a subheading.
 *
 * @since 1.0.0
 *
 * @param {Object[]} outline Outline.
 * @param {number}   index   Section index.
 * @param {number}   sub     Subheading index.
 * @param {string}   heading New subheading.
 * @returns {Object[]} New outline.
 */
export function renameSubheading(outline, index, sub, heading) {
    return changeSection(outline, index, (section) => ({
        ...section,
        subheadings: section.subheadings.map((item, i) => (i === sub ? String(heading).slice(0, MAX_HEADING_LENGTH) : item)),
    }))
}

/**
 * Remove a subheading.
 *
 * @since 1.0.0
 *
 * @param {Object[]} outline Outline.
 * @param {number}   index   Section index.
 * @param {number}   sub     Subheading index.
 * @returns {Object[]} New outline.
 */
export function removeSubheading(outline, index, sub) {
    return changeSection(outline, index, (section) => ({ ...section, subheadings: section.subheadings.filter((item, i) => i !== sub) }))
}

/**
 * Which item takes focus after one was removed from a list.
 *
 * The item that moved into the removed one's place; none when the last
 * item was removed, so focus goes to the list's add button.
 *
 * @since 1.0.0
 *
 * @param {number} index Index of the removed item.
 * @param {number} left  Items left in the list.
 * @returns {number} Index to focus, or -1 when no item follows the removed one.
 */
export function focusAfterRemoval(index, left) {
    return index < left ? index : -1
}

/**
 * Why an outline cannot be written yet.
 *
 * @since 1.0.0
 *
 * @param {Object[]} outline Outline.
 * @returns {string} `empty`, `too_many` or `missing_heading`, or an empty string when it is ready.
 */
export function outlineProblem(outline) {
    if (outline.length === 0) return 'empty'
    if (outline.length > MAX_SECTIONS) return 'too_many'
    if (outline.some((section) => section.heading.trim() === '')) return 'missing_heading'
    return ''
}

/**
 * The outline as Statute Cloud reads it: headings trimmed, empty subheadings left out, no local keys.
 *
 * @since 1.0.0
 *
 * @param {Object[]} outline Outline.
 * @returns {Array<{heading: string, subheadings: string[], brief: boolean}>} Outline for the request.
 */
export function outlineForRequest(outline) {
    return outline.map((section) => ({
        heading: section.heading.trim(),
        subheadings: section.subheadings.map((item) => item.trim()).filter(Boolean),
        brief: section.brief,
    }))
}
