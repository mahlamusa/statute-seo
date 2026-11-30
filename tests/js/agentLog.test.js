/**
 * Tests for the AI agent log client, its display helpers and the module card ceiling helpers.
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/js/api', () => ({ default: { get: vi.fn(), post: vi.fn() } }))

const { default: api } = await import('@/js/api')
const { abilityLabel, agentLogFilters, agentLogQuery, listAgentLog, objectsLabel, resultLabel, resultTone } = await import('@/js/pages/logs/agentLog')
const { DEFAULT_CEILING, MAX_CEILING, loadCeiling, parseCeiling, saveCeiling } = await import('@/js/pages/modules/agentAccess')

afterEach(() => vi.clearAllMocks())

describe('AI agent log client', () => {
    it('sends only the filters that are set', () => {
        expect(agentLogQuery({ user_id: 0, ability: '  ' }, 0)).toEqual({ page: 1 })
        expect(agentLogQuery({ user_id: '4', ability: 'statute-seo/create-redirect' }, 3)).toEqual({ page: 3, user_id: 4, ability: 'statute-seo/create-redirect' })
    })

    it('reads a page and the filter options', async () => {
        api.get.mockResolvedValueOnce({ data: { items: [{ id: 1 }], total: 1 } })
        api.get.mockResolvedValueOnce({ data: { users: [], abilities: ['statute-seo/x'] } })

        expect(await listAgentLog({ user_id: 2 }, 1)).toEqual({ items: [{ id: 1 }], total: 1 })
        expect(api.get).toHaveBeenNthCalledWith(1, '/ability-log', { params: { page: 1, user_id: 2 } })
        expect((await agentLogFilters()).abilities).toEqual(['statute-seo/x'])
        expect(api.get).toHaveBeenNthCalledWith(2, '/ability-log/filters')
    })
})

describe('AI agent log display', () => {
    it('drops the plugin namespace from ability names only', () => {
        expect(abilityLabel('statute-seo/update-post-seo')).toBe('update-post-seo')
        expect(abilityLabel('statute-seo-pro/regex-redirect')).toBe('statute-seo-pro/regex-redirect')
        expect(abilityLabel(null)).toBe('')
    })

    it('labels and colours results', () => {
        expect([resultLabel('success'), resultLabel('partial'), resultLabel('error')]).toEqual(['Done', 'Partly done', 'Failed'])
        expect([resultTone('success'), resultTone('partial'), resultTone('error')]).toEqual(['green', 'gold', 'red'])
    })

    it('summarises the objects', () => {
        expect(objectsLabel('post', [12, 14])).toBe('post 12, 14')
        expect(objectsLabel('post', [1, 2, 3, 4, 5, 6, 7])).toBe('post 1, 2, 3, 4, 5 and 2 more')
        expect(objectsLabel('none', [1])).toBe('')
        expect(objectsLabel('post', [])).toBe('')
    })
})

describe('Max credits per agent call', () => {
    it('parses whole numbers within the bounds', () => {
        expect(parseCeiling('25')).toBe(25)
        expect(parseCeiling(-3)).toBe(0)
        expect(parseCeiling(12.9)).toBe(12)
        expect(parseCeiling(MAX_CEILING + 5)).toBe(MAX_CEILING)
        expect(parseCeiling('')).toBeNull()
        expect(parseCeiling('lots')).toBeNull()
    })

    it('loads the stored value or the default', async () => {
        api.get.mockResolvedValueOnce({ data: { values: { abilities: { max_credits_per_call: 80 } } } })
        expect(await loadCeiling()).toBe(80)

        api.get.mockResolvedValueOnce({ data: { values: {} } })
        expect(await loadCeiling()).toBe(DEFAULT_CEILING)
    })

    it('saves the abilities group only', async () => {
        api.post.mockResolvedValueOnce({ data: { settings: { values: { abilities: { max_credits_per_call: 30 } } } } })

        expect(await saveCeiling(30)).toBe(30)
        expect(api.post).toHaveBeenCalledWith('/settings', { settings: { abilities: { max_credits_per_call: 30 } } })
    })
})
