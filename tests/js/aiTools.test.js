/**
 * Tests for the JavaScript AI tools registry.
 *
 * @since 1.0.0
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

/**
 * Import a fresh registry seeded with the given PHP tools.
 *
 * @param {Array|undefined} tools Tools PHP localized, or undefined for none.
 * @returns {Promise<Object>} Registry module.
 */
async function loadRegistry(tools) {
    vi.resetModules()
    vi.stubGlobal('window', { statuteSeoConfig: { cloud: { context: {}, tools } } })
    return import('@/js/cloud/aiTools')
}

describe('AI tools registry', () => {
    beforeEach(() => vi.unstubAllGlobals())
    afterEach(() => vi.unstubAllGlobals())

    it('is empty until a tool registers', async () => {
        const { getAiTools } = await loadRegistry(undefined)
        expect(getAiTools()).toHaveLength(0)
    })

    it('starts with the tools PHP registered', async () => {
        const { getAiTools } = await loadRegistry([{ id: 'keyword-research', label: 'Keyword research', action: 'keyword_research' }])
        expect(getAiTools()).toEqual([
            { id: 'keyword-research', label: 'Keyword research', description: '', action: 'keyword_research', icon: '' },
        ])
    })

    it('registers a tool with defaults for missing fields', async () => {
        const { getAiTools, registerAiTool } = await loadRegistry([])
        expect(registerAiTool({ id: 'faq', label: 'FAQ' })).toBe(true)
        expect(getAiTools()).toEqual([{ id: 'faq', label: 'FAQ', description: '', action: '', icon: '' }])
    })

    it('extends a tool registered with the same id', async () => {
        const component = { name: 'Panel' }
        const { getAiTools, registerAiTool } = await loadRegistry([{ id: 'faq', label: 'FAQ', action: 'faq' }])
        registerAiTool({ id: 'faq', label: 'FAQ generator', component })
        expect(getAiTools()).toHaveLength(1)
        expect(getAiTools()[0]).toMatchObject({ id: 'faq', label: 'FAQ generator', action: 'faq', component })
    })

    it('rejects a tool without an id or label', async () => {
        const { getAiTools, registerAiTool } = await loadRegistry([])
        expect(registerAiTool(null)).toBe(false)
        expect(registerAiTool({ id: 'x' })).toBe(false)
        expect(registerAiTool({ label: 'X' })).toBe(false)
        expect(registerAiTool({ id: '', label: 'X' })).toBe(false)
        expect(getAiTools()).toHaveLength(0)
    })
})

describe('AI page tool links', () => {
    beforeEach(() => vi.unstubAllGlobals())
    afterEach(() => vi.unstubAllGlobals())

    it('links to the AI page with a tool open', async () => {
        const { aiToolUrl } = await loadRegistry([])
        expect(aiToolUrl('https://example.test/wp-admin/', 'bulk-meta')).toBe('https://example.test/wp-admin/admin.php?page=statute-seo-ai&tool=bulk-meta')
    })

    it('opens the tool the query asks for when it renders in place', async () => {
        const component = { name: 'Panel' }
        const { registerAiTool, requestedAiTool } = await loadRegistry([{ id: 'bulk-meta', label: 'Bulk' }])
        registerAiTool({ id: 'bulk-meta', label: 'Bulk', component })
        expect(requestedAiTool('?page=statute-seo-ai&tool=bulk-meta')).toMatchObject({ id: 'bulk-meta', component })
    })

    it('opens nothing for a missing, unknown or link-only tool', async () => {
        const { requestedAiTool } = await loadRegistry([{ id: 'faq', label: 'FAQ', url: 'https://example.test' }])
        expect(requestedAiTool('?page=statute-seo-ai')).toBeNull()
        expect(requestedAiTool('?tool=nope')).toBeNull()
        expect(requestedAiTool('?tool=faq')).toBeNull()
    })
})

describe('canRunOptimizerTools', () => {
    beforeEach(() => vi.unstubAllGlobals())
    afterEach(() => vi.unstubAllGlobals())

    it('is true when PHP listed the bulk titles and descriptions tool', async () => {
        const { canRunOptimizerTools } = await loadRegistry([{ id: 'bulk-meta', label: 'Bulk' }])
        expect(canRunOptimizerTools()).toBe(true)
    })

    it('is false when PHP left it out for this user', async () => {
        const { canRunOptimizerTools } = await loadRegistry([{ id: 'og-image', label: 'OG image' }])
        expect(canRunOptimizerTools()).toBe(false)
    })
})

