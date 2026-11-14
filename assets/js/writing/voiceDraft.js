/**
 * Statute SEO - Voice profile fields and the draft Learn from my posts returns.
 *
 * The limits mirror `VoiceProfileSanitizer` in PHP, which has the last word
 * when a profile is saved; the form uses them to stop input early and to
 * cut a draft from Statute Cloud to what the profile accepts.
 *
 * @since 1.0.0
 */

export const VOICE_LIMITS = {
    name: 80,
    tone: 32,
    audience: 300,
    styleNotes: 500,
    term: 100,
    wordsUse: 10,
    wordsAvoid: 20,
    sampleWords: 1500,
}

export const READING_LEVELS = ['simple', 'general', 'expert']

// Same pattern as the PHP sanitizer and Statute Cloud: a letter or digit, then letters, digits, spaces, underscores or hyphens.
const TONE_PATTERN = /^[\p{L}\p{N}][\p{L}\p{N} _-]*$/u

/**
 * A profile with every field empty.
 *
 * @since 1.0.0
 *
 * @returns {Object} Profile fields.
 */
export function emptyVoice() {
    return { name: '', tone: 'professional', audience: '', style_notes: '', words_use: [], words_avoid: [], reading_level: 'general', sample: '', is_default: false }
}

/**
 * Whether a tone is one Statute Cloud accepts.
 *
 * @since 1.0.0
 *
 * @param {string} tone Tone.
 * @returns {boolean} True for an empty tone or one that matches the pattern.
 */
export function isValidTone(tone) {
    return tone === '' || (tone.length <= VOICE_LIMITS.tone && TONE_PATTERN.test(tone))
}

/**
 * A text value cut to a length, or an empty string when it is not text.
 *
 * @since 1.0.0
 *
 * @param {*} value Value.
 * @param {number} max Most characters.
 * @returns {string} Text.
 */
function text(value, max) {
    return typeof value === 'string' ? value.trim().slice(0, max) : ''
}

/**
 * A list of terms, trimmed, cut to the term limit, without empties or duplicates.
 *
 * @since 1.0.0
 *
 * @param {*} value List, or a comma separated string.
 * @param {number} limit Most terms kept.
 * @returns {string[]} Terms.
 */
export function cleanTerms(value, limit) {
    const list = Array.isArray(value) ? value : typeof value === 'string' ? value.split(',') : []
    const terms = []
    list.forEach((term) => {
        const clean = text(term, VOICE_LIMITS.term)
        if (clean !== '' && !terms.includes(clean)) terms.push(clean)
    })
    return terms.slice(0, limit)
}

/**
 * Read the draft profile Statute Cloud wrote.
 *
 * The draft is JSON with `tone`, `audience`, `style_notes`, `words_use`,
 * `words_avoid` and `reading_level`. A model may wrap it in a code fence or
 * a sentence, so the first JSON object in the text is read. Fields are cut
 * to the profile limits; a tone the profile would refuse is dropped.
 *
 * @since 1.0.0
 *
 * @param {string} output Text of the run.
 * @returns {Object|null} Profile fields to merge into the form, or null when there is no JSON object to read.
 */
export function parseVoiceDraft(output) {
    if (typeof output !== 'string') return null
    const start = output.indexOf('{')
    const end = output.lastIndexOf('}')
    if (start === -1 || end <= start) return null
    let draft
    try {
        draft = JSON.parse(output.slice(start, end + 1))
    } catch (error) {
        return null
    }
    if (!draft || typeof draft !== 'object' || Array.isArray(draft)) return null

    const tone = text(draft.tone, VOICE_LIMITS.tone)
    const level = text(draft.reading_level, 16).toLowerCase()
    return {
        tone: isValidTone(tone) ? tone : '',
        audience: text(draft.audience, VOICE_LIMITS.audience),
        style_notes: text(draft.style_notes, VOICE_LIMITS.styleNotes),
        words_use: cleanTerms(draft.words_use, VOICE_LIMITS.wordsUse),
        words_avoid: cleanTerms(draft.words_avoid, VOICE_LIMITS.wordsAvoid),
        reading_level: READING_LEVELS.includes(level) ? level : 'general',
    }
}
