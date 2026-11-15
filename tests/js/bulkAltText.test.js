/**
 * Tests for the Media Library AI alt text bulk action and its AI page tool link.
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it } from 'vitest'
import { chosenAction, showBulkAltTextError, startBulkAltText } from '@/js/media-alt-text/bulkAltText'
import { closeBulkAltText, maxRunCost, useBulkAltText } from '@/js/media-alt-text/useBulkAltText'
import { closeCloudDialog, useCloudDialogs } from '@/js/cloud/cloudDialogs'
import { useCloudContext } from '@/js/cloud/cloudContext'
import { getAiTools, registerAiTool } from '@/js/cloud/aiTools'
import { missingAltUrl, registerBulkAltTextTool } from '@/js/cloud/tools/bulk-alt-text'

afterEach(() => {
    closeBulkAltText()
    closeCloudDialog()
})

describe('startBulkAltText', () => {
    it('opens the confirm dialog when the site is connected', async () => {
        Object.assign(useCloudContext(), { connected: true, unreachable: false, site_moved: false })

        expect(await startBulkAltText(3, () => {})).toBe(true)
        expect(useBulkAltText().open).toBe(true)
        expect(useBulkAltText().count).toBe(3)
        expect(useCloudDialogs().dialog).toBe('')
    })

    it('opens the Connect dialog instead when the site is not connected', async () => {
        Object.assign(useCloudContext(), { connected: false, unreachable: false, site_moved: false })

        expect(await startBulkAltText(3, () => {})).toBe(false)
        expect(useBulkAltText().open).toBe(false)
        expect(useCloudDialogs().dialog).toBe('connect')
    })
})

describe('showBulkAltTextError', () => {
    it('opens the credits dialog for a credit shortfall', () => {
        expect(showBulkAltTextError({ bulkAltTextError: { code: 'insufficient_credits', message: 'Top up.', cta: 'top_up' } })).toBe(true)
        expect(useCloudDialogs().dialog).toBe('credits')
    })

    it('does nothing without a pending error', () => {
        expect(showBulkAltTextError({})).toBe(false)
        expect(showBulkAltTextError(undefined)).toBe(false)
    })
})

describe('chosenAction', () => {
    it('prefers the top select and falls back to the bottom one', () => {
        const values = { 'select[name="action"]': { value: '-1' }, 'select[name="action2"]': { value: 'statute_seo_bulk_alt_text' } }
        const form = { querySelector: (selector) => values[selector] || null }
        expect(chosenAction(form)).toBe('statute_seo_bulk_alt_text')
        values['select[name="action"]'].value = 'delete'
        expect(chosenAction(form)).toBe('delete')
    })
})

describe('maxRunCost', () => {
    it('multiplies the per-image price, capped at one run', () => {
        expect(maxRunCost(3, 1)).toBe(3)
        expect(maxRunCost(80, 2)).toBe(100)
        expect(maxRunCost(3, null)).toBe(null)
    })
})

describe('bulk alt text tool', () => {
    it('builds the Media Library link', () => {
        expect(missingAltUrl('https://site.com/wp-admin/')).toBe('https://site.com/wp-admin/upload.php?mode=list&post_mime_type=image&statute_seo_alt=missing')
        expect(missingAltUrl('')).toBe('')
    })

    it('links the PHP-registered tool and skips users without it', () => {
        expect(registerBulkAltTextTool({ adminUrl: 'https://site.com/wp-admin/' })).toBe(false)

        registerAiTool({ id: 'bulk-alt-text', label: 'Bulk image alt text', action: 'image_alt' })
        expect(registerBulkAltTextTool({ adminUrl: 'https://site.com/wp-admin' })).toBe(true)
        const tool = getAiTools().find((t) => t.id === 'bulk-alt-text')
        expect(tool.url).toContain('statute_seo_alt=missing')
        expect(tool.action).toBe('image_alt')
    })
})
