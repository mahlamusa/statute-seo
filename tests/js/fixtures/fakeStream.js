/**
 * Fake streams for the writing tests.
 *
 * Builds server-sent event bodies and delivers them as the chunks a network
 * would, including cuts through the middle of a multi-byte character, so the
 * parser, the stream client and the run state machine are tested the way they
 * run. Shared by the Content AI tests.
 *
 * @since 1.0.0
 */

const encoder = new TextEncoder()

/**
 * Encode events as an SSE body.
 *
 * @param {Array<{event: string, data: Object|string}>} events Events; object data is JSON encoded.
 * @param {string} eol Line end.
 * @returns {Uint8Array} UTF-8 bytes.
 */
export function sseBytes(events, eol = '\n') {
    const text = events
        .map(({ event, data }) => `event: ${event}${eol}data: ${typeof data === 'string' ? data : JSON.stringify(data)}${eol}${eol}`)
        .join('')
    return encoder.encode(text)
}

/**
 * Cut bytes into chunks.
 *
 * @param {Uint8Array} bytes Bytes.
 * @param {number|number[]} sizes One chunk size, or sizes to use in turn.
 * @returns {Uint8Array[]} Chunks.
 */
export function chunkBytes(bytes, sizes) {
    const list = Array.isArray(sizes) ? sizes : [sizes]
    const chunks = []
    let offset = 0
    let i = 0
    while (offset < bytes.length) {
        const size = list[i % list.length]
        chunks.push(bytes.slice(offset, offset + size))
        offset += size
        i++
    }
    return chunks
}

/**
 * A ReadableStream that delivers chunks one by one.
 *
 * @param {Uint8Array[]} chunks Chunks.
 * @param {Error|null} failAfter Error to raise after the last chunk, instead of ending.
 * @returns {ReadableStream} Stream.
 */
export function streamOf(chunks, failAfter = null) {
    let i = 0
    return new ReadableStream({
        pull(controller) {
            if (i < chunks.length) {
                controller.enqueue(chunks[i++])
            } else if (failAfter) {
                controller.error(failAfter)
            } else {
                controller.close()
            }
        },
    })
}

/**
 * A fetch that answers with a stream.
 *
 * @param {Uint8Array[]} chunks Body chunks.
 * @param {Object} options `status`, `json` (an error body, instead of a stream) and `failAfter`.
 * @returns {function} fetch replacement; its calls are in `.calls`.
 */
export function fakeFetch(chunks, { status = 200, json = null, failAfter = null } = {}) {
    const fetchImpl = async (url, init) => {
        fetchImpl.calls.push({ url, init })
        return {
            ok: status >= 200 && status < 300,
            status,
            json: async () => json,
            body: json ? null : streamOf(chunks, failAfter),
        }
    }
    fetchImpl.calls = []
    return fetchImpl
}

/**
 * The events of a normal run, with multi-byte text.
 *
 * Two-byte (é), three-byte (€, 日) and four-byte (😀) characters appear in the deltas.
 *
 * @returns {Array<{event: string, data: Object}>} Events.
 */
export function sampleEvents() {
    return [
        { event: 'meta', data: { run_id: 'run-1', action: 'freeform', tier: 'standard', model_family: 'gemini', max_words: 100 } },
        { event: 'delta', data: { text: 'Café ' } },
        { event: 'delta', data: { text: '€5 日本語 ' } },
        { event: 'usage', data: { words: 3, credits: 1 } },
        { event: 'delta', data: { text: 'Hi 😀.' } },
        { event: 'done', data: { words: 5, credits_charged: 1, credit_balance: 40, stopped: null } },
    ]
}
