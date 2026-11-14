/**
 * Statute SEO - Statute Cloud writing stream client.
 *
 * This file and `Writing/TicketClient.php` are the only places that know the
 * wire contract of the streaming endpoint, so a change on Statute Cloud is a
 * change in one of the two.
 *
 * The browser posts the single-use ticket to the ticket's `stream_url` (on the
 * API host, never this site) as JSON, `{ "ticket": "..." }`, and reads the
 * server-sent events from the response body with `fetch` and a
 * `ReadableStream`. The request is cross-origin with `Content-Type:
 * application/json`, so the browser sends a CORS preflight first; Statute
 * Cloud must answer it for the site's `home` and `site` origins. No
 * credentials are sent. The ticket is never put in a URL.
 *
 * Events (the `event:` name, then `data:` as one JSON object):
 * - `meta`: `{ run_id, tier, model_family }`.
 * - `sources`: `{ keyword, country, sources: [{ id, rank, url, title, domain, description, read, words }], questions, related_searches, typical_words }` (article research).
 * - `section`: `{ index, total, heading, subheadings, brief, target_words }`, an article section starts; its body follows as `delta` events.
 * - `delta`: `{ text }`, the next piece of text.
 * - `usage`: `{ words, credits }`, words sent so far and the credits they cost so far.
 * - `done`: `{ words, credits_charged, credit_balance, stopped, reply? }`, the final server count, the credits charged, the balance left and why the run ended early (`max_words`, `timeout`, or null). A chat run adds `reply: { characters, fits_seo_title, fits_meta_description }`; other actions leave it out.
 * - `error`: `{ code, message, refunded, words, credits_charged }`; codes `provider_unavailable`, `provider_error`, `empty_output`.
 *
 * Statute Cloud also sends `: connected` and `: keepalive` comment lines, which
 * the parser ignores. Before the stream starts a refusal is JSON with a status:
 * 401 `invalid_ticket`, 403 `origin_not_allowed`, 422, 429 `too_many_streams`.
 *
 * @since 1.0.0
 */
import { __, sprintf } from '@wordpress/i18n'
import { createSseParser } from './sseParser'

/**
 * Event names Statute Cloud sends.
 *
 * @since 1.0.0
 */
export const STREAM_EVENTS = ['meta', 'sources', 'section', 'delta', 'usage', 'done', 'error']

/**
 * Statute Cloud's stream error codes mapped to the codes the plugin dialogs use.
 *
 * A ticket request goes through the plugin's REST route, where PHP maps
 * errors; stream errors come straight from Statute Cloud, so they are mapped
 * here. Any other code passes through unchanged.
 *
 * @since 1.0.0
 */
export const CLOUD_ERROR_CODES = {
    credits_exhausted: 'insufficient_credits',
    plan_upgrade_required: 'plan_required',
}

/**
 * An error from the stream request or the stream itself.
 *
 * @since 1.0.0
 */
export class StreamError extends Error {
    /**
     * @param {string}  message Human-readable message.
     * @param {Object}  details `code` (mapped), `status` (HTTP status, 0 when none), `refunded` and `network` (the connection failed rather than Statute Cloud answering).
     */
    constructor(message, { code = 'stream_error', status = 0, refunded = false, network = false } = {}) {
        super(message)
        this.name = 'StreamError'
        this.code = code
        this.status = status
        this.refunded = refunded
        this.network = network
    }
}

/**
 * Map a Statute Cloud error code to the plugin's.
 *
 * @since 1.0.0
 *
 * @param {*} code Code Statute Cloud sent.
 * @returns {string} Plugin code, or the code unchanged.
 */
export function mapCloudCode(code) {
    return typeof code === 'string' ? CLOUD_ERROR_CODES[code] || code : 'stream_error'
}

/**
 * Turn a parsed event into the shape the run state machine reads.
 *
 * @since 1.0.0
 *
 * @param {{event: string, data: string}} raw Event from the parser.
 * @returns {Object|null} Event with a `type`, or null for an event name this client does not know.
 * @throws {StreamError} With code `bad_event` when the data is not a JSON object.
 */
export function normalizeEvent(raw) {
    if (!STREAM_EVENTS.includes(raw.event)) return null

    let data
    try {
        data = JSON.parse(raw.data)
    } catch (e) {
        data = null
    }
    if (!data || typeof data !== 'object' || Array.isArray(data)) {
        throw new StreamError(__( 'The stream sent an event that could not be read.', 'statute-seo' ), { code: 'bad_event' })
    }

    const number = (value) => (typeof value === 'number' && Number.isFinite(value) ? value : 0)
    const strings = (value) => (Array.isArray(value) ? value.filter((item) => typeof item === 'string') : [])

    switch (raw.event) {
        case 'meta':
            return { type: 'meta', runId: String(data.run_id || ''), tier: String(data.tier || ''), modelFamily: String(data.model_family || '') }
        case 'sources':
            return {
                type: 'sources',
                sources: (Array.isArray(data.sources) ? data.sources : [])
                    // Only web addresses: a source becomes a link on the site.
                    .filter((source) => source && typeof source.url === 'string' && /^https?:\/\//i.test(source.url))
                    .map((source) => ({
                        url: source.url,
                        title: typeof source.title === 'string' ? source.title : '',
                        id: number(source.id),
                        domain: typeof source.domain === 'string' ? source.domain : '',
                        description: typeof source.description === 'string' ? source.description : '',
                    })),
                questions: strings(data.questions),
                typicalWords: number(data.typical_words),
            }
        case 'section':
            return {
                type: 'section',
                id: String(data.id ?? data.index ?? ''),
                index: number(data.index),
                total: number(data.total),
                title: String(data.title || data.heading || ''),
                subheadings: strings(data.subheadings),
                brief: data.brief === true,
            }
        case 'delta':
            return { type: 'delta', text: typeof data.text === 'string' ? data.text : '' }
        case 'usage':
            return { type: 'usage', words: number(data.words), credits: number(data.credits) }
        case 'done':
            return {
                type: 'done',
                words: number(data.words),
                credits: number(data.credits_charged),
                balance: typeof data.credit_balance === 'number' ? data.credit_balance : null,
                stopped: typeof data.stopped === 'string' ? data.stopped : null,
                reply: data.reply && typeof data.reply === 'object'
                    ? { characters: number(data.reply.characters), fitsSeoTitle: data.reply.fits_seo_title === true, fitsMetaDescription: data.reply.fits_meta_description === true }
                    : null,
            }
        default:
            return {
                type: 'error',
                code: mapCloudCode(data.code),
                cloudCode: String(data.code || ''),
                message: String(data.message || ''),
                refunded: data.refunded === true,
                words: number(data.words),
                credits: number(data.credits_charged),
            }
    }
}

/**
 * Read the error body of a failed stream request.
 *
 * @param {Response} response Non-2xx response.
 * @returns {Promise<StreamError>} Error with Statute Cloud's code and message when the body has them.
 */
async function responseError(response) {
    const body = await response.json().catch(() => ({}))
    const nested = body && typeof body.error === 'object' && body.error ? body.error : {}
    const code = nested.code || body.code || (typeof body.error === 'string' ? body.error : '')
    const message = nested.message || body.message || ''
    return new StreamError(message || sprintf( __( 'The stream request failed (%d).', 'statute-seo' ), response.status ), {
        code: code ? mapCloudCode(code) : 'stream_error',
        status: response.status,
    })
}

/**
 * Stream a ticket's text.
 *
 * Calls `onEvent` for every event as it arrives and resolves when the stream
 * ends with a `done` or `error` event.
 *
 * @since 1.0.0
 *
 * @param {Object}   options
 * @param {string}   options.streamUrl URL from the ticket response.
 * @param {string}   options.ticket    The single-use ticket.
 * @param {AbortSignal} [options.signal] Aborts the request.
 * @param {function(Object): void} options.onEvent Receives each normalized event.
 * @param {function} [options.fetchImpl] `fetch`, replaceable for tests.
 * @returns {Promise<void>}
 * @throws {StreamError} When the connection fails (`network`), Statute Cloud refuses the ticket (`status` set) or the stream ends without a `done` or `error` event (`stream_ended`).
 * @throws {DOMException} `AbortError` when the signal aborts.
 */
export async function readStream({ streamUrl, ticket, signal, onEvent, fetchImpl = (...args) => fetch(...args) }) {
    let response
    try {
        response = await fetchImpl(streamUrl, {
            method: 'POST',
            credentials: 'omit',
            signal,
            headers: { 'Content-Type': 'application/json', Accept: 'text/event-stream' },
            body: JSON.stringify({ ticket }),
        })
    } catch (error) {
        if (error && error.name === 'AbortError') throw error
        throw new StreamError(__( 'Could not reach Statute Cloud.', 'statute-seo' ), { code: 'network_error', network: true })
    }

    if (!response.ok) throw await responseError(response)
    if (!response.body) throw new StreamError(__( 'The stream had no body.', 'statute-seo' ), { code: 'stream_ended' })

    const parser = createSseParser()
    const reader = response.body.getReader()
    let finished = false

    /**
     * Pass events on, and remember when the stream said it is over.
     *
     * @param {Array} raws Events from the parser.
     * @returns {void}
     */
    const emit = (raws) => {
        for (const raw of raws) {
            const event = normalizeEvent(raw)
            if (!event) continue
            if (event.type === 'done' || event.type === 'error') finished = true
            onEvent(event)
        }
    }

    try {
        for (;;) {
            const { done, value } = await reader.read()
            if (done) break
            emit(parser.push(value))
            // Statute Cloud may keep the connection open after the last event.
            if (finished) {
                await reader.cancel().catch(() => {})
                break
            }
        }
    } catch (error) {
        reader.cancel().catch(() => {})
        if (error && (error.name === 'AbortError' || error instanceof StreamError)) throw error
        throw new StreamError(__( 'The connection to Statute Cloud broke.', 'statute-seo' ), { code: 'network_error', network: true })
    }
    emit(parser.flush())

    if (!finished) throw new StreamError(__( 'The stream ended early.', 'statute-seo' ), { code: 'stream_ended' })
}
