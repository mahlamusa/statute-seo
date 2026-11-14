/**
 * Statute SEO - Put the article into the editor section by section.
 *
 * The article run sends a `section` event when a section starts, then the
 * section's body as text deltas; the H2 comes from the event. This writer
 * watches the events with the run's text so far: when the next section
 * starts (or the run ends, including a stop) the section before is complete
 * and goes into the editor as its heading and body. Inserting whole sections
 * keeps every insert one undo step of valid blocks, while the modal shows
 * the section being written live.
 *
 * @since 1.0.0
 */
import { escapeHtml } from '../outputHtml'

/**
 * The HTML of a section.
 *
 * @since 1.0.0
 *
 * @param {string} heading Section heading, plain text.
 * @param {string} body    Section body HTML as streamed.
 * @returns {string} The H2 and the body.
 */
export function sectionHtml(heading, body) {
    return `<h2>${escapeHtml(heading)}</h2>\n${body.trim()}`
}

/**
 * Create a section writer.
 *
 * @since 1.0.0
 *
 * @param {Object}   deps
 * @param {function(Object): void} deps.insert Receives each complete section, `{ index, heading, html }`, to put into the editor.
 * @returns {{observe: function, finish: function, current: function}} Writer.
 */
export function createSectionWriter({ insert }) {
    let current = null

    /**
     * Hand the open section to the editor.
     *
     * @param {string} text The run's text so far.
     * @returns {void}
     */
    function close(text) {
        if (!current) return
        const body = text.slice(current.start)
        const section = current
        current = null
        // A section stopped before any of its text arrived is left for a continued run to write.
        if (body.trim() === '') return
        insert({ index: section.index, heading: section.heading, html: sectionHtml(section.heading, body) })
    }

    return {
        /**
         * Watch a stream event, before the run adds it to its text.
         *
         * @param {Object} event Normalized stream event.
         * @param {string} text  The run's text before this event.
         * @returns {void}
         */
        observe(event, text) {
            if (event.type !== 'section') return
            close(text)
            current = { index: event.index, heading: event.title, start: text.length }
        },

        /**
         * The run ended: hand over the last section, complete or not.
         *
         * @param {string} text The run's final text.
         * @returns {void}
         */
        finish(text) {
            close(text)
        },

        /**
         * The section being written.
         *
         * @param {string} text The run's text so far.
         * @returns {{index: number, heading: string, body: string}|null} Section, or null between sections.
         */
        current(text) {
            return current ? { index: current.index, heading: current.heading, body: text.slice(current.start) } : null
        },
    }
}
