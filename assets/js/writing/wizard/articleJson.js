/**
 * Statute SEO - Read the JSON answers of the article wizard's steps.
 *
 * Research, titles, outline, SEO set-up and FAQ stream a JSON object as
 * plain text. The whole text is read once the run is done, after removing a
 * code fence the model may have put around it. Every reader checks the
 * shape and keeps only well-formed items, so a model that strays from the
 * format gives an empty result instead of a broken screen.
 *
 * @since 1.0.0
 */

/**
 * Parse the JSON object a step wrote.
 *
 * @since 1.0.0
 *
 * @param {string} text Streamed text.
 * @returns {Object} The object.
 * @throws {Error} When the text holds no JSON object.
 */
export function parseJsonOutput(text) {
    let body = String(text || '').trim()
    const fence = body.match(/^```[a-z]*\s*\n?([\s\S]*?)\n?```\s*$/i)
    if (fence) body = fence[1].trim()
    // A stray sentence before or after the object is ignored.
    const start = body.indexOf('{')
    const end = body.lastIndexOf('}')
    if (start === -1 || end <= start) throw new Error('The answer is not JSON.')

    const value = JSON.parse(body.slice(start, end + 1))
    if (!value || typeof value !== 'object' || Array.isArray(value)) throw new Error('The answer is not a JSON object.')
    return value
}

/**
 * Trimmed, non-empty strings of a list.
 *
 * @since 1.0.0
 *
 * @param {*}      value List.
 * @param {number} max   Most items to keep.
 * @returns {string[]} Strings.
 */
export function stringList(value, max) {
    return (Array.isArray(value) ? value : [])
        .filter((item) => typeof item === 'string' && item.trim() !== '')
        .map((item) => item.trim())
        .slice(0, max)
}

/**
 * The research summary: topics with their source numbers, gaps and questions.
 *
 * @since 1.0.0
 *
 * @param {string} text Streamed text.
 * @returns {{topics: Array<{topic: string, sources: number[]}>, gaps: string[], questions: string[]}} Summary.
 */
export function readResearch(text) {
    const value = parseJsonOutput(text)
    return {
        topics: (Array.isArray(value.topics) ? value.topics : [])
            .filter((item) => item && typeof item.topic === 'string' && item.topic.trim() !== '')
            .map((item) => ({ topic: item.topic.trim(), sources: (Array.isArray(item.sources) ? item.sources : []).filter((id) => Number.isInteger(id)) })),
        gaps: stringList(value.gaps, 20),
        questions: stringList(value.questions, 20),
    }
}

/**
 * The title options.
 *
 * @since 1.0.0
 *
 * @param {string} text Streamed text.
 * @returns {string[]} Up to five titles.
 */
export function readTitles(text) {
    return stringList(parseJsonOutput(text).titles, 5)
}

/**
 * The outline sections.
 *
 * @since 1.0.0
 *
 * @param {string} text Streamed text.
 * @returns {Array<{heading: string, subheadings: string[]}>} Sections.
 */
export function readOutline(text) {
    const sections = parseJsonOutput(text).sections
    return (Array.isArray(sections) ? sections : [])
        .filter((item) => item && typeof item.heading === 'string' && item.heading.trim() !== '')
        .map((item) => ({ heading: item.heading.trim(), subheadings: stringList(item.subheadings, 10) }))
}

/**
 * The SEO set-up.
 *
 * @since 1.0.0
 *
 * @param {string} text Streamed text.
 * @returns {{title: string, description: string, focusKeyword: string, keywords: string[], slug: string}} SEO fields; empty strings for missing ones.
 */
export function readSeo(text) {
    const value = parseJsonOutput(text)
    const string = (field) => (typeof value[field] === 'string' ? value[field].trim() : '')
    return {
        title: string('title'),
        description: string('description'),
        focusKeyword: string('focus_keyword'),
        keywords: stringList(value.keywords, 10),
        slug: string('slug'),
    }
}

/**
 * The FAQ pairs, in the FAQ generator's format.
 *
 * @since 1.0.0
 *
 * @param {string} text Streamed text.
 * @returns {Array<{question: string, answer: string}>} Pairs.
 */
export function readFaqs(text) {
    const faqs = parseJsonOutput(text).faqs
    return (Array.isArray(faqs) ? faqs : [])
        .filter((item) => item && typeof item.question === 'string' && typeof item.answer === 'string')
        .map((item) => ({ question: item.question.trim(), answer: item.answer.trim() }))
        .filter((item) => item.question !== '' && item.answer !== '')
        .slice(0, 10)
}
