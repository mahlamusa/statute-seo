/**
 * Tests for the writing, voices and images REST clients.
 *
 * @since 1.0.0
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { completeRun, pollJob, requestTicket, startJob } from '@/js/writing/writingApi'
import { createVoice, deleteVoice, listVoices, updateVoice } from '@/js/writing/voicesApi'
import { generateImages, sideloadImage } from '@/js/writing/imagesApi'
import { getConversation, listConversations, saveExchange } from '@/js/writing/chatApi'

let calls

beforeEach(() => {
    calls = []
    globalThis.window = { statuteSeoDrawer: { restUrl: 'https://site.test/wp-json/statute-seo/v1/', nonce: 'nonce-1' } }
    globalThis.fetch = vi.fn(async (url, init) => {
        calls.push({ url, init })
        return { ok: !String(url).includes('images/'), status: String(url).includes('images/') ? 501 : 200, json: async () => ({ code: 'not_implemented', message: 'Not available' }) }
    })
})

afterEach(() => {
    delete globalThis.window
    delete globalThis.fetch
})

describe('writing REST clients', () => {
    it('post the run to the ticket, complete and job routes with the nonce', async () => {
        await requestTicket({ action: 'freeform' })
        await completeRun({ output: 'x' })
        await startJob({ action: 'freeform' })

        expect(calls.map((c) => c.url)).toEqual([
            'https://site.test/wp-json/statute-seo/v1/write/ticket',
            'https://site.test/wp-json/statute-seo/v1/write/complete',
            'https://site.test/wp-json/statute-seo/v1/write/job',
        ])
        expect(calls[0].init.method).toBe('POST')
        expect(calls[0].init.headers['X-WP-Nonce']).toBe('nonce-1')
        expect(JSON.parse(calls[1].init.body)).toEqual({ output: 'x' })
    })

    it('polls a job with its ID in the query', async () => {
        await pollJob('job 1')
        expect(calls[0].url).toBe('https://site.test/wp-json/statute-seo/v1/write/job?job_id=job+1')
    })
})

describe('voices REST client', () => {
    it('lists, creates, updates and deletes through /voices', async () => {
        await listVoices()
        await createVoice({ name: 'A' })
        await updateVoice('id/1', { name: 'B' })
        await deleteVoice('id-1')

        expect(calls.map((c) => [c.init.method || 'GET', c.url.replace('https://site.test/wp-json/statute-seo/v1/', '')])).toEqual([
            ['GET', 'voices'],
            ['POST', 'voices'],
            ['PUT', 'voices/id%2F1'],
            ['DELETE', 'voices/id-1'],
        ])
    })
})

describe('images REST client', () => {
    it('rejects with the not implemented answer until the feature ships', async () => {
        await expect(generateImages({ prompt: 'x' })).rejects.toMatchObject({ status: 501, payload: { code: 'not_implemented' } })
        await expect(sideloadImage({ url: 'x' })).rejects.toMatchObject({ status: 501 })
    })
})

describe('chat REST client', () => {
    it('lists, reads and saves conversations with the nonce', async () => {
        await listConversations(12)
        await getConversation(5)
        await saveExchange({ conversation_id: 0, post_id: 12, message: 'Hi', reply: 'Hello', run_id: 9 })

        expect(calls.map((c) => c.url)).toEqual([
            'https://site.test/wp-json/statute-seo/v1/chat/conversations?post_id=12',
            'https://site.test/wp-json/statute-seo/v1/chat/conversations/5',
            'https://site.test/wp-json/statute-seo/v1/chat/messages',
        ])
        expect(calls[2].init.method).toBe('POST')
        expect(calls[2].init.headers['X-WP-Nonce']).toBe('nonce-1')
        expect(JSON.parse(calls[2].init.body)).toEqual({ conversation_id: 0, post_id: 12, message: 'Hi', reply: 'Hello', run_id: 9 })
    })
})
