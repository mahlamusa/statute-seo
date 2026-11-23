/**
 * Tests for the AI page tabs.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { aiPageTabs } from '@/js/pages/ai/aiPageTabs'

const keys = (access) => aiPageTabs(access).map((tab) => tab.key)
const ALL = { canManageAi: true, canWrite: true, canManageVoices: true, writerOn: true }

describe('aiPageTabs', () => {
    it('shows every tab to a writer who manages templates on a connected site', () => {
        expect(keys({ ...ALL, connected: true })).toEqual(['overview', 'write', 'voices', 'history', 'templates'])
    })

    it('keeps Voices and History, which are stored on the site, when it is not connected', () => {
        expect(keys({ ...ALL, connected: false })).toEqual(['overview', 'voices', 'history'])
    })

    it('follows the user permissions', () => {
        expect(keys({ canManageAi: true, canWrite: false, canManageVoices: true, writerOn: true, connected: false })).toEqual(['overview', 'voices'])
        expect(keys({ canManageAi: true, canWrite: true, canManageVoices: false, writerOn: true, connected: true })).toEqual(['overview', 'write', 'history'])
        expect(keys({ canManageAi: true, canWrite: false, canManageVoices: false, writerOn: false, connected: true })).toEqual(['overview'])
    })

    it('gives users who may run the AI actions a Tools tab instead of the Overview', () => {
        const optimizer = { canManageAi: false, canOptimize: true, canWrite: false, canManageVoices: false, writerOn: false }
        expect(keys({ ...optimizer, connected: true })).toEqual(['tools'])
        expect(keys({ ...optimizer, connected: false })).toEqual(['tools'])
        expect(keys({ ...optimizer, canWrite: true, writerOn: true, connected: true })).toEqual(['tools', 'write', 'history'])
    })

    it('keeps the tools in the Overview for users with the settings permission', () => {
        expect(keys({ ...ALL, canOptimize: true, connected: true })).toEqual(['overview', 'write', 'voices', 'history', 'templates'])
    })

    it('shows no Tools tab to an editor without the optimizer permission', () => {
        expect(keys({ canManageAi: false, canOptimize: false, canWrite: false, canManageVoices: false, writerOn: false, connected: true })).toEqual([])
    })

    it('gives editors and authors who write with Content AI their history without the Overview', () => {
        const writer = { canManageAi: false, canWrite: true, canManageVoices: false, writerOn: true }
        expect(keys({ ...writer, connected: true })).toEqual(['write', 'history'])
        expect(keys({ ...writer, connected: false })).toEqual(['history'])
    })
})
