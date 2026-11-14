/**
 * Statute SEO - Server-sent events parser.
 *
 * Turns the bytes of a `text/event-stream` response into events, however the
 * network cuts them: a multi-byte character may be split across two chunks, a
 * line across two chunks, and one chunk may hold several events. Bytes are
 * decoded with a streaming UTF-8 decoder, which keeps the first bytes of a
 * split character until the rest arrives, and lines are assembled in a buffer
 * before they are read. Follows the SSE format: `event:` and `data:` lines
 * (several `data:` lines join with a newline), `:` comment lines, `id:` and
 * `retry:` ignored, CRLF, CR or LF line ends, and a blank line ends an event.
 *
 * @since 1.0.0
 */

/**
 * Create a parser.
 *
 * @since 1.0.0
 *
 * @returns {{push: function(Uint8Array): Array<{event: string, data: string}>, flush: function(): Array<{event: string, data: string}>}} `push()` takes the next chunk and returns the events it completed; `flush()` ends the stream and returns the event still waiting, if any.
 */
export function createSseParser() {
    const decoder = new TextDecoder('utf-8', { fatal: false })
    let buffer = ''
    let eventName = ''
    let dataLines = []

    /**
     * Read one line into the event being built.
     *
     * @param {string} line Line without its end.
     * @param {Array} events Events completed so far.
     * @returns {void}
     */
    function readLine(line, events) {
        if (line === '') {
            if (dataLines.length > 0) {
                events.push({ event: eventName || 'message', data: dataLines.join('\n') })
            }
            eventName = ''
            dataLines = []
            return
        }
        if (line.startsWith(':')) return

        const colon = line.indexOf(':')
        const field = colon === -1 ? line : line.slice(0, colon)
        let value = colon === -1 ? '' : line.slice(colon + 1)
        if (value.startsWith(' ')) value = value.slice(1)

        if (field === 'event') eventName = value
        else if (field === 'data') dataLines.push(value)
    }

    /**
     * Read every complete line in the buffer.
     *
     * A lone CR at the end of the buffer waits for the next chunk, because a
     * LF may follow it.
     *
     * @param {Array} events Events completed so far.
     * @returns {void}
     */
    function readLines(events) {
        let start = 0
        for (let i = 0; i < buffer.length; i++) {
            const char = buffer[i]
            if (char !== '\n' && char !== '\r') continue
            if (char === '\r' && i === buffer.length - 1) break
            readLine(buffer.slice(start, i), events)
            if (char === '\r' && buffer[i + 1] === '\n') i++
            start = i + 1
        }
        buffer = buffer.slice(start)
    }

    return {
        push(chunk) {
            const events = []
            buffer += decoder.decode(chunk, { stream: true })
            readLines(events)
            return events
        },
        flush() {
            const events = []
            buffer += decoder.decode()
            readLines(events)
            if (buffer !== '') {
                readLine(buffer.replace(/\r$/, ''), events)
                buffer = ''
            }
            readLine('', events)
            return events
        },
    }
}
