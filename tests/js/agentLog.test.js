/**
 * Tests for the AI agent log client, its display helpers, the Logs sub-tab hash and the module card ceiling helpers.
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/js/api', () => ({ default: { get: vi.fn(), post: vi.fn() } }))

const { default: api } = await import('@/js/api')
const { abilityLabel, agentLogFilters, agentLogQuery, creditsLabel, jobLabel, listAgentLog, objectTypeLabel, objectsSummary, resultLabel, resultTone } = await import('@/js/pages/logs/agentLog')
const { DEFAULT_LOGS_TAB, logsTabFromHash, logsTabHash } = await import('@/js/pages/logs/logsTab')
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

    it('labels object types, singular and plural', () => {
        expect(objectTypeLabel('post', 1)).toBe('Post')
        expect(objectTypeLabel('post', 2)).toBe('Posts')
        expect([objectTypeLabel('term', 2), objectTypeLabel('user', 1), objectTypeLabel('redirect', 3), objectTypeLabel('setting', 1), objectTypeLabel('job', 1), objectTypeLabel('404_entry', 1), objectTypeLabel('404_entry', 2)])
            .toEqual(['Terms', 'User', 'Redirects', 'Setting', 'Job', '404 entry', '404 entries'])
        expect(objectTypeLabel('widget', 1)).toBe('widget')
    })

    it('summarises the objects with the edit links the server gave', () => {
        expect(objectsSummary('post', [12, 14], [{ id: 12, url: 'https://example.test/edit-12' }])).toEqual({
            label: 'Posts',
            items: [{ id: 12, url: 'https://example.test/edit-12' }, { id: 14, url: '' }],
            more: '',
        })
        const many = objectsSummary('post', [1, 2, 3, 4, 5, 6, 7])
        expect(many.items.map((item) => item.id)).toEqual([1, 2, 3, 4, 5])
        expect(many.more).toBe('and 2 more')
        expect(objectsSummary('setting', ['title_separator'], undefined)).toEqual({ label: 'Setting', items: [{ id: 'title_separator', url: '' }], more: '' })
        expect(objectsSummary('none', [1])).toBeNull()
        expect(objectsSummary('post', [])).toBeNull()
    })

    it('shortens job IDs', () => {
        expect(jobLabel('1f0c2a9b-7d1e-4c2a-9b7d-1e4c2a9b7d1e')).toBe('Job 1f0c2a9b')
        expect(jobLabel('')).toBe('')
        expect(jobLabel(null)).toBe('')
    })

    it('shows the most a run could charge while nothing is charged yet', () => {
        expect(creditsLabel(0, 50)).toBe('up to 50')
        expect(creditsLabel(12, 50)).toBe('12')
        expect(creditsLabel(0, null)).toBe('0')
        expect(creditsLabel(0, 0)).toBe('0')
    })
})

describe('Logs sub-tab hash', () => {
    it('reads the AI agent tab and falls back to Activity', () => {
        expect(logsTabFromHash('#logs/agent')).toBe('agent')
        expect(logsTabFromHash('')).toBe(DEFAULT_LOGS_TAB)
        expect(logsTabFromHash('#logs/unknown')).toBe('activity')
        expect(logsTabFromHash('#agent')).toBe('activity')
    })

    it('writes a hash for the AI agent tab only', () => {
        expect(logsTabHash('agent')).toBe('#logs/agent')
        expect(logsTabHash('activity')).toBe('')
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
