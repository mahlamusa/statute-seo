/**
 * Tests for a chat turn: the run it starts and the exchange it saves.
 *
 * @since 1.0.0
 */
import { describe, expect, it, vi } from 'vitest'
import { runChatTurn } from '@/js/writing/chatTurn'
import { initialRunState } from '@/js/writing/createWritingRun'

/**
 * A run controller whose start() ends in a given state.
 *
 * @param {Object} end State fields after the run.
 * @returns {Object} Controller with a `start` spy.
 */
function fakeRun(end) {
    const state = initialRunState()
    return {
        state,
        start: vi.fn(async () => Object.assign(state, end)),
    }
}

const INPUT = { message: 'Write an SEO title', title: 'Trail shoes' }
const OPTIONS = { input: INPUT, postId: 12, conversationId: 0, tier: 'standard', voiceId: 'v1' }
const FITS = { characters: 30, fitsSeoTitle: true, fitsMetaDescription: true }

describe('runChatTurn', () => {
    it('starts a chat run and saves the exchange with the history ID', async () => {
        const run = fakeRun({ status: 'done', text: ' Trail Shoes Guide ', historyId: 9, reply: FITS })
        const api = { saveExchange: vi.fn(async () => ({ conversation: { id: 4, title: 'Write an SEO title' } })) }

        const turn = await runChatTurn({ run, api, ...OPTIONS })

        expect(run.start).toHaveBeenCalledWith({ action: 'chat', kind: 'chat', tool: 'chat', tier: 'standard', language: 'auto', max_words: 600, post_id: 12, voice_id: 'v1', input: INPUT })
        expect(api.saveExchange).toHaveBeenCalledWith({ conversation_id: 0, post_id: 12, message: 'Write an SEO title', reply: 'Trail Shoes Guide', run_id: 9 })
        expect(turn.conversation.id).toBe(4)
        expect(turn.messages[0]).toEqual({ role: 'user', content: 'Write an SEO title' })
        expect(turn.messages[1]).toMatchObject({ role: 'assistant', content: 'Trail Shoes Guide', run_id: 9, targets: { seoTitle: true, metaDescription: false } })
    })

    it('saves a stopped reply but offers no SEO fields for it', async () => {
        const run = fakeRun({ status: 'stopped', text: 'Part of a', historyId: 3, reply: null })
        const api = { saveExchange: vi.fn(async () => ({ conversation: { id: 4 } })) }

        const turn = await runChatTurn({ run, api, ...OPTIONS, conversationId: 4 })

        expect(api.saveExchange.mock.calls[0][0].conversation_id).toBe(4)
        expect(turn.messages[1].targets).toEqual({ seoTitle: false, metaDescription: false })
    })

    it('saves nothing when no reply was written', async () => {
        const run = fakeRun({ status: 'failed', text: '' })
        const api = { saveExchange: vi.fn() }

        expect(await runChatTurn({ run, api, ...OPTIONS })).toBeNull()
        expect(api.saveExchange).not.toHaveBeenCalled()
    })

    it('keeps the reply when the exchange could not be saved', async () => {
        const run = fakeRun({ status: 'done', text: 'Hello', historyId: 2, reply: FITS })
        const api = { saveExchange: vi.fn(async () => { throw new Error('Database down') }) }

        const turn = await runChatTurn({ run, api, ...OPTIONS })

        expect(turn.conversation).toBeNull()
        expect(turn.saveError).toBe('Database down')
        expect(turn.messages[1].content).toBe('Hello')
    })
})
