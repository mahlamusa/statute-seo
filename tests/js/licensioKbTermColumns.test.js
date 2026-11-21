/**
 * Tests for the SEO column and Edit SEO row action of the Licensio
 * Knowledge Base Categories and Tags apps.
 *
 * @vitest-environment jsdom
 *
 * @since 1.0.0
 */
import { describe, expect, it, vi } from 'vitest'
import { TERM_KEYS, editSeoButton, registerTermExtensions, termExtensions } from '@/js/integrations/termColumns'

/**
 * Record the drawer open events of a target.
 *
 * @param {EventTarget} target Event target.
 * @returns {Object[]} The event details, filled as they come.
 */
function opened(target) {
    const seen = []
    target.addEventListener('statute-seo:open', (event) => seen.push(event.detail))
    return seen
}

/**
 * A term row with its SEO cell.
 *
 * @param {number} id Term ID.
 * @param {boolean} canEdit Whether the user may edit the term.
 * @returns {Object} The row.
 */
function row(id, canEdit) {
    return { id, extensions: { [TERM_KEYS.column]: { can_edit: canEdit } } }
}

describe('editSeoButton', () => {
    it('opens the drawer for the term', () => {
        const target = new EventTarget()
        const seen = opened(target)

        const button = editSeoButton(7, target)
        button.click()

        expect(button.tagName).toBe('BUTTON')
        expect(button.type).toBe('button')
        expect(button.textContent).toBe('Edit SEO')
        expect(button.classList.contains('statute-seo-trigger')).toBe(false)
        expect(seen).toEqual([{ id: 7, type: 'term' }])
    })
})

describe('termExtensions', () => {
    it('renders the Edit SEO button on a term the user may edit', () => {
        const target = new EventTarget()
        const seen = opened(target)
        const el = document.createElement('div')

        termExtensions(target).columns[TERM_KEYS.column].render(el, row(7, true), { screen: 'tags', refresh: vi.fn() })
        el.querySelector('button').click()

        expect(el.textContent).toBe('Edit SEO')
        expect(seen).toEqual([{ id: 7, type: 'term' }])
    })

    it('renders nothing on a term the user may not edit or without data', () => {
        const handlers = termExtensions(new EventTarget())
        const ctx = { screen: 'categories', refresh: vi.fn() }

        for (const data of [row(7, false), { id: 8 }, { id: 9, extensions: {} }]) {
            const el = document.createElement('div')
            handlers.columns[TERM_KEYS.column].render(el, data, ctx)
            expect(el.childNodes).toHaveLength(0)
        }
    })

    it('opens the drawer for the term from the row action', () => {
        const target = new EventTarget()
        const seen = opened(target)

        const result = termExtensions(target).rowActions[TERM_KEYS.edit].run({ id: 4 }, { screen: 'categories', refresh: vi.fn() })

        expect(result).toBeUndefined()
        expect(seen).toEqual([{ id: 4, type: 'term' }])
    })

    it('shows the row action only on terms the user may edit', () => {
        const { visible } = termExtensions(new EventTarget()).rowActions[TERM_KEYS.edit]

        expect(visible(row(7, true))).toBe(true)
        expect(visible(row(7, false))).toBe(false)
        expect(visible({ id: 8 })).toBe(false)
        expect(visible({ id: 9, extensions: {} })).toBe(false)
    })

    it('refreshes a saved term row once when both the cell and the row action ran', () => {
        const target = new EventTarget()
        const handlers = termExtensions(target)
        const ctx = { screen: 'tags', refresh: vi.fn() }

        handlers.columns[TERM_KEYS.column].render(document.createElement('div'), row(7, true), ctx)
        handlers.columns[TERM_KEYS.column].render(document.createElement('div'), row(8, true), ctx)
        handlers.rowActions[TERM_KEYS.edit].run({ id: 7 }, ctx)
        target.dispatchEvent(new CustomEvent('statute-seo:saved', { detail: { id: 7, type: 'term' } }))

        expect(ctx.refresh).toHaveBeenCalledTimes(1)
        expect(ctx.refresh).toHaveBeenCalledWith([7])
    })

    it('ignores a post save with the same ID', () => {
        const target = new EventTarget()
        const ctx = { screen: 'categories', refresh: vi.fn() }

        termExtensions(target).rowActions[TERM_KEYS.edit].run({ id: 7 }, ctx)
        target.dispatchEvent(new CustomEvent('statute-seo:saved', { detail: { id: 7, type: 'post' } }))

        expect(ctx.refresh).not.toHaveBeenCalled()
    })
})

describe('registerTermExtensions', () => {
    it('registers the column and row action on the categories and tags screens', () => {
        const registry = { register: vi.fn() }

        expect(registerTermExtensions(registry)).toBe(true)

        expect(registry.register.mock.calls.map(([screen]) => screen)).toEqual(['categories', 'tags'])
        for (const [, definition] of registry.register.mock.calls) {
            expect(Object.keys(definition.columns)).toEqual([TERM_KEYS.column])
            expect(Object.keys(definition.rowActions)).toEqual([TERM_KEYS.edit])
            expect(typeof definition.rowActions[TERM_KEYS.edit].visible).toBe('function')
        }
    })

    it('does nothing without the KB extension registry', () => {
        expect(registerTermExtensions(undefined)).toBe(false)
        expect(registerTermExtensions({})).toBe(false)
    })
})
