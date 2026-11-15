/**
 * Tests for the list-table Filter button check and the bulk AI triggers that use it.
 *
 * Each trigger is installed against a stand-in Posts or Media list form, then
 * its submit listener is called with a Filter or Apply submitter.
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { isFilterSubmit } from '@/js/lib/filterSubmit'
import { installBulkOptimizeTrigger } from '@/js/seo-drawer/triggers/bulkOptimize'
import { installBulkMetaTrigger } from '@/js/seo-drawer/triggers/bulkMeta'
import { installBulkAltTextTrigger } from '@/js/media-alt-text/bulkAltText'
import { BULK_META_ACTION, BULK_OPTIMIZE_ACTION } from '@/js/seo-drawer/constants'
import { BULK_ALT_TEXT_ACTION } from '@/js/media-alt-text/useBulkAltText'
import { closeOptimizeScope, useOptimizeScope } from '@/js/seo-drawer/optimize/useOptimizeScope'
import { closeBulkMetaDialog, useBulkMetaDialog } from '@/js/bulk-meta/useBulkMetaDialog'
import { closeBulkAltText, useBulkAltText } from '@/js/media-alt-text/useBulkAltText'
import { closeCloudDialog, useCloudDialogs } from '@/js/cloud/cloudDialogs'
import { useCloudContext } from '@/js/cloud/cloudContext'

afterEach(() => {
    closeOptimizeScope()
    closeBulkMetaDialog()
    closeBulkAltText()
    closeCloudDialog()
    vi.unstubAllGlobals()
})

/**
 * Install a trigger against a stand-in list-table form and return its submit listener.
 *
 * @param {Function} install   Trigger installer.
 * @param {string}   action    Bulk action chosen in the top select.
 * @param {string}   checkName Name of the row checkboxes.
 * @returns {Function} Submit listener.
 */
function installOn(install, action, checkName) {
    let listener = null
    const form = {
        addEventListener: (type, callback) => { if (type === 'submit') listener = callback },
        querySelector: (selector) => (selector === 'select[name="action"]' ? { value: action } : null),
        querySelectorAll: (selector) => (selector.includes(checkName) ? [{ value: '4' }, { value: '7' }] : []),
    }
    vi.stubGlobal('window', { addEventListener: () => {} })
    vi.stubGlobal('document', { getElementById: (id) => (id === 'posts-filter' ? form : null) })
    install()
    return listener
}

/**
 * Submit event stand-in.
 *
 * @param {string} submitterName Name of the button that submitted the form.
 * @returns {Object} Event with a spied preventDefault.
 */
function submitBy(submitterName) {
    return { submitter: { name: submitterName }, preventDefault: vi.fn() }
}

describe('isFilterSubmit', () => {
    it('is true when the Filter button submitted the form', () => {
        expect(isFilterSubmit({ submitter: { name: 'filter_action' } })).toBe(true)
    })

    it('is false for Apply, the search button or a submit without a submitter', () => {
        expect(isFilterSubmit({ submitter: { name: '' } })).toBe(false)
        expect(isFilterSubmit({ submitter: null })).toBe(false)
        expect(isFilterSubmit({})).toBe(false)
    })
})

describe.each([
    ['Optimize SEO', installBulkOptimizeTrigger, BULK_OPTIMIZE_ACTION, 'post[]', () => useOptimizeScope().open],
    ['titles and descriptions', installBulkMetaTrigger, BULK_META_ACTION, 'post[]', () => useBulkMetaDialog().view !== ''],
    ['alt text', installBulkAltTextTrigger, BULK_ALT_TEXT_ACTION, 'media[]', () => useBulkAltText().open],
])('%s bulk trigger', (label, install, action, checkName, dialogOpen) => {
    it('lets the Filter button submit the form without opening a dialog', () => {
        const event = submitBy('filter_action')

        installOn(install, action, checkName)(event)

        expect(event.preventDefault).not.toHaveBeenCalled()
        expect(dialogOpen()).toBe(false)
        expect(useCloudDialogs().dialog).toBe('')
    })

    it('still opens the dialog when Apply submits the form', async () => {
        Object.assign(useCloudContext(), { connected: true, site_moved: false, unreachable: false })
        const event = submitBy('')

        installOn(install, action, checkName)(event)

        expect(event.preventDefault).toHaveBeenCalled()
        await vi.waitFor(() => expect(dialogOpen()).toBe(true))
    })
})
