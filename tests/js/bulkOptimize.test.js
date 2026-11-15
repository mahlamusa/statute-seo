/**
 * Tests for the Posts-list "Optimize SEO" bulk action dialogs.
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { openBulkOptimize, prepareBulkOptimizeForm, showBulkOptimizeError } from '@/js/seo-drawer/triggers/bulkOptimize'
import { closeOptimizeScope, openOptimizeScope, useOptimizeScope } from '@/js/seo-drawer/optimize/useOptimizeScope'
import { closeCloudDialog, useCloudDialogs } from '@/js/cloud/cloudDialogs'
import { useCloudContext } from '@/js/cloud/cloudContext'

afterEach(() => {
    closeOptimizeScope()
    closeCloudDialog()
    vi.unstubAllGlobals()
})

describe('openBulkOptimize', () => {
    it('opens the scope modal when the site is connected', async () => {
        const onConfirm = () => {}
        Object.assign(useCloudContext(), { connected: true, unreachable: false, site_moved: false })

        expect(await openBulkOptimize(['4', '7'], onConfirm)).toBe(true)
        expect(useOptimizeScope().open).toBe(true)
        expect(useOptimizeScope().postIds).toEqual([4, 7])
        expect(useOptimizeScope().bulk).toBe(true)
        expect(useCloudDialogs().dialog).toBe('')
    })

    it('leaves the single-post scope modal as a fresh-audit preview', () => {
        openOptimizeScope({ postIds: [4], onConfirm: () => {} })

        expect(useOptimizeScope().bulk).toBe(false)
    })

    it('opens the Connect dialog instead when the site is not connected', async () => {
        Object.assign(useCloudContext(), { connected: false, unreachable: false, site_moved: false })

        expect(await openBulkOptimize(['4'], () => {})).toBe(false)
        expect(useOptimizeScope().open).toBe(false)
        expect(useCloudDialogs().dialog).toBe('connect')
    })

    it('opens the Connect dialog when Statute Cloud is still unreachable', async () => {
        Object.assign(useCloudContext(), { connected: false, unreachable: true, site_moved: false })
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: true, json: () => Promise.resolve({ connected: false, unreachable: true }) }))

        expect(await openBulkOptimize(['4'], () => {})).toBe(false)
        expect(useCloudDialogs().dialog).toBe('connect')
    })
})

describe('showBulkOptimizeError', () => {
    it('opens the credits dialog for a credit shortfall', () => {
        const error = { code: 'insufficient_credits', message: 'Top up.', cta: 'top_up', credit_balance: 2 }

        expect(showBulkOptimizeError({ bulkOptimizeError: error })).toBe(true)
        expect(useCloudDialogs().dialog).toBe('credits')
        expect(useCloudDialogs().error.credit_balance).toBe(2)
    })

    it('opens the credits dialog for a plan gate', () => {
        expect(showBulkOptimizeError({ bulkOptimizeError: { code: 'plan_required', message: 'Upgrade.', cta: 'upgrade' } })).toBe(true)
        expect(useCloudDialogs().dialog).toBe('credits')
        expect(useCloudDialogs().error.code).toBe('plan_required')
    })

    it('opens the Connect dialog when the connection was lost', () => {
        expect(showBulkOptimizeError({ bulkOptimizeError: { code: 'not_connected', message: 'Connect.', cta: 'connect' } })).toBe(true)
        expect(useCloudDialogs().dialog).toBe('connect')
    })

    it('does nothing without a pending error', () => {
        expect(showBulkOptimizeError({})).toBe(false)
        expect(showBulkOptimizeError(undefined)).toBe(false)
        expect(useCloudDialogs().dialog).toBe('')
    })
})

/**
 * Minimal stand-in for the list-table form: supports the `input[name="..."]`
 * selectors (optionally `:checked`) the trigger uses.
 *
 * @param {string[]} checkedIds Post IDs whose checkbox is checked.
 * @returns {Object} Fake form.
 */
function fakeForm(checkedIds) {
    const inputs = checkedIds.map((id) => ({ name: 'post[]', value: id, checked: true }))
    const form = {
        inputs,
        ownerDocument: { createElement: () => ({}) },
        appendChild: (input) => { inputs.push(input) },
        querySelectorAll: (selector) => {
            const names = Array.from(selector.matchAll(/name="([^"]+)"/g), (match) => match[1])
            return inputs
                .filter((input) => names.includes(input.name) && (!selector.includes(':checked') || input.checked))
                .map((input) => ({ ...input, remove: () => inputs.splice(inputs.indexOf(input), 1), set checked(value) { input.checked = value } }))
        },
        field: (name) => inputs.filter((input) => input.name === name).map((input) => input.value),
        checked: () => inputs.filter((input) => input.name === 'post[]' && input.checked).map((input) => input.value),
    }
    return form
}

describe('prepareBulkOptimizeForm', () => {
    it('sends only the posts the modal previewed and priced', () => {
        const form = fakeForm(['4', '7', '9', '12'])

        prepareBulkOptimizeForm(form, ['seo_title'], { featuredImage: false, postIds: [4, 9], notAudited: 2 })

        expect(form.checked()).toEqual(['4', '9'])
        expect(form.field('statute_seo_optimize_groups[]')).toEqual(['seo_title'])
        expect(form.field('statute_seo_optimize_featured_image')).toEqual([])
    })

    it('carries the count of posts left out for lack of an audit so the notice still reports them', () => {
        const form = fakeForm(['4', '7'])

        prepareBulkOptimizeForm(form, ['seo_title'], { featuredImage: true, postIds: [4], notAudited: 1 })

        expect(form.field('statute_seo_optimize_not_audited')).toEqual(['1'])
        expect(form.field('statute_seo_optimize_featured_image')).toEqual(['1'])
    })

    it('replaces the fields an earlier confirm left on the form', () => {
        const form = fakeForm(['4', '7'])

        prepareBulkOptimizeForm(form, ['seo_title', 'body'], { featuredImage: true, postIds: [4, 7], notAudited: 3 })
        prepareBulkOptimizeForm(form, ['body'], { featuredImage: false, postIds: [4, 7], notAudited: 0 })

        expect(form.checked()).toEqual(['4', '7'])
        expect(form.field('statute_seo_optimize_groups[]')).toEqual(['body'])
        expect(form.field('statute_seo_optimize_featured_image')).toEqual([])
        expect(form.field('statute_seo_optimize_not_audited')).toEqual([])
    })
})
