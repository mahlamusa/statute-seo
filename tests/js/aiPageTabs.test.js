/**
 * Tests for the AI page tabs.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { aiPageTabs } from '@/js/pages/ai/aiPageTabs'

const keys = (access) => aiPageTabs(access).map((tab) => tab.key)
const ALL = { canWrite: true, canManageVoices: true, writerOn: true }

describe('aiPageTabs', () => {
    it('shows every tab to a writer who manages templates on a connected site', () => {
        expect(keys({ ...ALL, connected: true })).toEqual(['overview', 'write', 'voices', 'history', 'templates'])
    })

    it('keeps Voices and History, which are stored on the site, when it is not connected', () => {
        expect(keys({ ...ALL, connected: false })).toEqual(['overview', 'voices', 'history'])
    })

    it('follows the user permissions', () => {
        expect(keys({ canWrite: false, canManageVoices: true, writerOn: true, connected: false })).toEqual(['overview', 'voices'])
        expect(keys({ canWrite: true, canManageVoices: false, writerOn: true, connected: true })).toEqual(['overview', 'write', 'history'])
        expect(keys({ canWrite: false, canManageVoices: false, writerOn: false, connected: true })).toEqual(['overview'])
    })
})
