/**
 * Tests for the Redirections screen extension hooks.
 *
 * @since 1.0.0
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createHooks } from '@wordpress/hooks'
import { HOOKS, createRedirectionExtensions } from '@/js/lib/redirectionExtensions'

const render = () => {}

let hooks
let ext

beforeEach(() => {
    hooks = createHooks()
    ext = createRedirectionExtensions(hooks)
    vi.spyOn(console, 'error').mockImplementation(() => {})
})

afterEach(() => {
    vi.restoreAllMocks()
})

describe('with nothing registered', () => {
    it('returns empty lists and the payload unchanged', () => {
        const payload = { source_url: '/a', header_code: 301 }
        expect(ext.formFields({ mode: 'create', row: null })).toEqual([])
        expect(ext.listColumns()).toEqual([])
        expect(ext.rowActions({ id: 1 })).toEqual([])
        expect(ext.bulkActions()).toEqual([])
        expect(ext.toolbarActions()).toEqual([])
        expect(ext.savePayload(payload, { mode: 'create' })).toEqual(payload)
    })

    it('works without a hooks instance', () => {
        const none = createRedirectionExtensions(undefined)
        const payload = { source_url: '/a' }
        expect(none.listColumns()).toEqual([])
        expect(none.savePayload(payload, {})).toBe(payload)
        expect(() => none.saved({ id: 1 })).not.toThrow()
        expect(typeof none.onReload(() => {})).toBe('function')
        expect(typeof none.onChange(() => {})).toBe('function')
    })
})

describe('formFields', () => {
    it('passes the form context and defaults the slot', () => {
        const seen = []
        hooks.addFilter(HOOKS.formFields, 'test', (fields, context) => {
            seen.push(context)
            return [
                ...fields,
                { id: 'regex', render, slot: 'afterSource' },
                { id: 'group', render },
                { id: 'odd', render, slot: 'nowhere' },
            ]
        })
        const row = { id: 7 }
        const fields = ext.formFields({ mode: 'edit', row })
        expect(seen).toEqual([{ mode: 'edit', row }])
        expect(fields.map((f) => [f.id, f.slot])).toEqual([
            ['regex', 'afterSource'],
            ['group', 'beforeAdvanced'],
            ['odd', 'beforeAdvanced'],
        ])
    })

    it('drops descriptors without a render function or a valid id, and duplicate ids', () => {
        hooks.addFilter(HOOKS.formFields, 'test', () => [
            { id: 'ok', render },
            { id: 'ok', render },
            { id: 'no-render' },
            { id: 'bad id!', render },
            { render },
            null,
            'text',
        ])
        expect(ext.formFields({}).map((f) => f.id)).toEqual(['ok'])
    })

    it('returns an empty list when a filter returns something other than an array', () => {
        hooks.addFilter(HOOKS.formFields, 'test', () => 'nope')
        expect(ext.formFields({})).toEqual([])
    })

    it('returns an empty list when a filter throws', () => {
        hooks.addFilter(HOOKS.formFields, 'test', () => {
            throw new Error('boom')
        })
        expect(ext.formFields({})).toEqual([])
        expect(console.error).toHaveBeenCalled()
    })
})

describe('listColumns, rowActions, bulkActions, toolbarActions', () => {
    it('keeps only descriptors with a label and their callback', () => {
        hooks.addFilter(HOOKS.listColumns, 'test', (list) => [...list, { id: 'group', label: 'Group', render }, { id: 'nolabel', render }])
        hooks.addFilter(HOOKS.bulkActions, 'test', (list) => [...list, { id: 'move', label: 'Move', onApply: () => {} }, { id: 'x', label: 'X' }])
        hooks.addFilter(HOOKS.toolbarActions, 'test', (list) => [...list, { id: 'csv', label: 'CSV', onClick: () => {} }, { id: 'y', label: ' ', onClick: () => {} }])
        expect(ext.listColumns().map((c) => c.id)).toEqual(['group'])
        expect(ext.bulkActions().map((a) => a.id)).toEqual(['move'])
        expect(ext.toolbarActions().map((a) => a.id)).toEqual(['csv'])
    })

    it('returns an empty list when a descriptor getter throws', () => {
        hooks.addFilter(HOOKS.listColumns, 'test', () => [
            { get id() { throw new Error('boom') }, label: 'X', render },
        ])
        expect(ext.listColumns()).toEqual([])
    })

    it('passes the row to the row actions filter', () => {
        hooks.addFilter(HOOKS.rowActions, 'test', (list, row) => (row.is_regex ? [...list, { id: 'test', label: 'Test', icon: 'wand', onClick: () => {} }] : list))
        expect(ext.rowActions({ id: 1, is_regex: 0 })).toEqual([])
        expect(ext.rowActions({ id: 2, is_regex: 1 }).map((a) => a.icon)).toEqual(['wand'])
    })
})

describe('savePayload', () => {
    it('lets extensions add keys and passes the save context', () => {
        let seen
        hooks.addFilter(HOOKS.savePayload, 'test', (payload, context) => {
            seen = context
            return { ...payload, is_regex: true, group_id: 3 }
        })
        const payload = { source_url: '/old/(.*)', header_code: 301 }
        const context = { mode: 'edit', id: 5, row: { id: 5 }, form: {} }
        expect(ext.savePayload(payload, context)).toEqual({ source_url: '/old/(.*)', header_code: 301, is_regex: true, group_id: 3 })
        expect(seen).toBe(context)
        expect(payload).toEqual({ source_url: '/old/(.*)', header_code: 301 })
    })

    it('keeps the original payload when a filter returns a non-object', () => {
        const payload = { source_url: '/a' }
        hooks.addFilter(HOOKS.savePayload, 'test', () => null)
        expect(ext.savePayload(payload, {})).toBe(payload)
        hooks.removeAllFilters(HOOKS.savePayload)
        hooks.addFilter(HOOKS.savePayload, 'test', () => [1])
        expect(ext.savePayload(payload, {})).toBe(payload)
    })

    it('reports and throws on when a filter throws, so the save is cancelled', () => {
        hooks.addFilter(HOOKS.savePayload, 'test', () => {
            throw new Error('boom')
        })
        expect(() => ext.savePayload({ source_url: '/a' }, {})).toThrow('boom')
        expect(console.error).toHaveBeenCalled()
    })
})

describe('signals', () => {
    it('fires the saved action with the detail', () => {
        const listener = vi.fn()
        hooks.addAction(HOOKS.saved, 'test', listener)
        const detail = { mode: 'create', id: 9, redirect: { id: 9 }, payload: { source_url: '/a' } }
        ext.saved(detail)
        expect(listener).toHaveBeenCalledWith(detail)
    })

    it('does not throw when a saved listener throws', () => {
        hooks.addAction(HOOKS.saved, 'test', () => {
            throw new Error('boom')
        })
        expect(() => ext.saved({ id: 1 })).not.toThrow()
    })

    it('calls the reload callback on the reload action until removed', () => {
        const reload = vi.fn()
        const stop = ext.onReload(reload)
        hooks.doAction(HOOKS.reload)
        expect(reload).toHaveBeenCalledTimes(1)
        stop()
        hooks.doAction(HOOKS.reload)
        expect(reload).toHaveBeenCalledTimes(1)
    })

    it('reports hooks of this screen added or removed by other namespaces only', () => {
        const changed = vi.fn()
        const stop = ext.onChange(changed)
        ext.onReload(() => {})
        hooks.addFilter('other.hook', 'test', (v) => v)
        expect(changed).not.toHaveBeenCalled()
        hooks.addFilter(HOOKS.listColumns, 'test', (v) => v)
        expect(changed).toHaveBeenCalledTimes(1)
        hooks.removeFilter(HOOKS.listColumns, 'test')
        expect(changed).toHaveBeenCalledTimes(2)
        stop()
        hooks.addFilter(HOOKS.listColumns, 'test', (v) => v)
        expect(changed).toHaveBeenCalledTimes(2)
    })
})
