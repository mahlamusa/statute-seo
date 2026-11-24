/**
 * Statute SEO - The runs the article wizard asks Statute Cloud for.
 *
 * Every step is its own writing run (`POST /write/ticket`, then the stream)
 * with the same brief: `keyword`, `secondary_keywords`, `audience` and
 * `point_of_view`. This module builds those requests, the research text the
 * later steps read, and the credit estimate for the whole article.
 *
 * @since 1.0.0
 */
import { htmlToText } from '../editorAdapter'
import { estimateCredits } from '../estimate'
import { outlineForRequest } from './outline'
import { IMAGE_OPTIONS } from './wizardImages'
import { houseStyle } from '../images/imageOptions'

/**
 * Target lengths in words.
 *
 * @since 1.0.0
 */
export const LENGTHS = { short: 800, medium: 1500, long: 2500 }

/**
 * Shortest and longest custom length. The plugin caps a run at 4,000 words.
 *
 * @since 1.0.0
 */
export const CUSTOM_WORDS = { min: 300, max: 4000 }

/**
 * Most characters of research text sent to a step (Statute Cloud's limit).
 *
 * @since 1.0.0
 */
export const RESEARCH_MAX_CHARS = 20000

/**
 * Most characters of article text sent to the SEO and FAQ steps.
 *
 * @since 1.0.0
 */
const CONTENT_MAX_CHARS = 100000

/**
 * Most words each JSON step may write.
 *
 * @since 1.0.0
 */
const STEP_WORDS = { research: 700, titles: 150, outline: 500, seo: 150 }

/**
 * Words a FAQ answer may take.
 *
 * @since 1.0.0
 */
const FAQ_WORDS_PER_PAIR = 90

/**
 * FAQ pairs the wizard asks for.
 *
 * @since 1.0.0
 */
export const FAQ_COUNT = 5

/**
 * Most generated images the wizard asks for, besides the featured image.
 *
 * @since 1.0.0
 */
export const MAX_IMAGES = 6

/**
 * A new brief.
 *
 * @since 1.0.0
 *
 * @returns {Object} Brief with the defaults.
 */
export function initialBrief() {
    return {
        keyword: '',
        secondaryKeywords: '',
        language: 'auto',
        voiceId: '',
        tier: 'standard',
        length: 'medium',
        customWords: LENGTHS.medium,
        audience: '',
        pointOfView: '',
        extras: { seo: true, faq: true, links: true, images: false },
        imageCount: 0,
        featuredImage: true,
        imageStyle: houseStyle(),
        imageAspectRatio: '16:9',
        imageMode: 'scene',
    }
}

/**
 * The secondary keywords of a brief: comma separated, at most 10 of up to 100 characters.
 *
 * @since 1.0.0
 *
 * @param {string} text Keywords as typed.
 * @returns {string[]} Keywords.
 */
export function secondaryKeywords(text) {
    return String(text || '')
        .split(',')
        .map((item) => item.trim().slice(0, 100))
        .filter(Boolean)
        .slice(0, 10)
}

/**
 * The words the article should have.
 *
 * @since 1.0.0
 *
 * @param {Object} brief Brief.
 * @returns {number} Target words.
 */
export function targetWords(brief) {
    if (brief.length !== 'custom') return LENGTHS[brief.length] || LENGTHS.medium
    const words = Math.round(Number(brief.customWords) || 0)
    return Math.min(CUSTOM_WORDS.max, Math.max(CUSTOM_WORDS.min, words))
}

/**
 * Why a brief cannot start the wizard yet.
 *
 * @since 1.0.0
 *
 * @param {Object} brief Brief.
 * @returns {string} `keyword`, `keyword_length`, `audience_length` or `custom_words`, or an empty string when it is ready.
 */
export function briefProblem(brief) {
    const keyword = brief.keyword.trim()
    if (keyword === '') return 'keyword'
    if (keyword.length > 200) return 'keyword_length'
    if (brief.audience.trim().length > 500) return 'audience_length'
    if (brief.length === 'custom') {
        const words = Number(brief.customWords)
        if (!(words >= CUSTOM_WORDS.min && words <= CUSTOM_WORDS.max)) return 'custom_words'
    }
    return ''
}

/**
 * The brief fields every action takes.
 *
 * @since 1.0.0
 *
 * @param {Object} brief Brief.
 * @returns {Object} `keyword`, `secondary_keywords`, and `audience` and `point_of_view` when set.
 */
export function briefInput(brief) {
    const input = { keyword: brief.keyword.trim(), secondary_keywords: secondaryKeywords(brief.secondaryKeywords) }
    if (brief.audience.trim() !== '') input.audience = brief.audience.trim()
    if (brief.pointOfView) input.point_of_view = brief.pointOfView
    return input
}

/**
 * A run of one wizard step.
 *
 * @since 1.0.0
 *
 * @param {string} action   Statute Cloud action, such as `article.titles`.
 * @param {Object} brief    Brief.
 * @param {number} postId   Post the article is for.
 * @param {number} maxWords Most words the step may write.
 * @param {Object} input    Fields of the action besides the brief.
 * @returns {Object} Run for `createWritingRun().start()`.
 */
function stepRun(action, brief, postId, maxWords, input) {
    return {
        action,
        kind: 'article',
        // The history's tool key allows letters, digits, `_` and `-`.
        tool: action.replace('.', '-'),
        tier: brief.tier,
        language: brief.language,
        max_words: maxWords,
        post_id: postId,
        voice_id: brief.voiceId,
        input: { ...briefInput(brief), ...input },
    }
}

/**
 * The research run. Research always runs on the Standard tier for a fixed price.
 *
 * @since 1.0.0
 *
 * @param {Object} brief  Brief.
 * @param {number} postId Post ID.
 * @returns {Object} Run.
 */
export function researchRun(brief, postId) {
    return { ...stepRun('article.research', brief, postId, STEP_WORDS.research, {}), tier: 'standard' }
}

/**
 * The research as text for the later steps: topics, gaps and questions, and the sources the user kept.
 *
 * Unticked sources are left out, along with the topics only they covered,
 * so nothing the user rejected reaches the writer. Sources are sent by
 * title and snippet only: their addresses can be search engine redirect
 * links with session parameters, which the writer must not see or cite.
 *
 * @since 1.0.0
 *
 * @param {Object|null} research `{ sources, summary: { topics, gaps, questions }, questions }`, or null without research.
 * @param {number[]}    excluded IDs of the sources the user unticked.
 * @returns {string} Research text, at most {@see RESEARCH_MAX_CHARS} characters; empty without research.
 */
export function researchText(research, excluded = []) {
    if (!research) return ''
    const kept = research.sources.filter((source) => !excluded.includes(source.id))
    const keptIds = kept.map((source) => source.id)
    const summary = research.summary || { topics: [], gaps: [], questions: [] }
    const topics = summary.topics.filter((item) => item.sources.length === 0 || item.sources.some((id) => keptIds.includes(id)))
    const questions = [...new Set([...summary.questions, ...(research.questions || [])])]

    const lines = []
    if (kept.length > 0) {
        lines.push('Sources:')
        kept.forEach((source) => lines.push(`[${source.id}] ${source.title}${source.description ? ': ' + source.description : ''}`))
    }
    if (topics.length > 0) {
        lines.push('', 'Topics the search results cover:')
        topics.forEach((item) => {
            const ids = item.sources.filter((id) => keptIds.includes(id))
            lines.push(`- ${item.topic}${ids.length ? ' [' + ids.join(', ') + ']' : ''}`)
        })
    }
    if (summary.gaps.length > 0) {
        lines.push('', 'Gaps no page covers well:')
        summary.gaps.forEach((gap) => lines.push(`- ${gap}`))
    }
    if (questions.length > 0) {
        lines.push('', 'Questions searchers ask:')
        questions.forEach((question) => lines.push(`- ${question}`))
    }
    return lines.join('\n').slice(0, RESEARCH_MAX_CHARS)
}

/**
 * The titles run.
 *
 * @since 1.0.0
 *
 * @param {Object} brief    Brief.
 * @param {number} postId   Post ID.
 * @param {string} research Research text.
 * @returns {Object} Run.
 */
export function titlesRun(brief, postId, research) {
    return stepRun('article.titles', brief, postId, STEP_WORDS.titles, research ? { research } : {})
}

/**
 * The outline run.
 *
 * @since 1.0.0
 *
 * @param {Object} brief    Brief.
 * @param {number} postId   Post ID.
 * @param {string} title    Chosen title.
 * @param {string} research Research text.
 * @returns {Object} Run.
 */
export function outlineRun(brief, postId, title, research) {
    return stepRun('article.outline', brief, postId, STEP_WORDS.outline, { title, target_words: targetWords(brief), ...(research ? { research } : {}) })
}

/**
 * The run that writes the article, from a section to the end.
 *
 * The whole article is one run: one reservation, settled after each
 * section. A run that continues after a stop starts at the next section,
 * with the text written so far, and may write the share of the target
 * that is left.
 *
 * @since 1.0.0
 *
 * @param {Object}   brief    Brief.
 * @param {number}   postId   Post ID.
 * @param {string}   title    Title.
 * @param {Object[]} outline  Outline.
 * @param {string}   research Research text.
 * @param {number}   [startAt] First section to write.
 * @param {string}   [written] HTML of the sections already written.
 * @returns {Object} Run.
 */
export function sectionRun(brief, postId, title, outline, research, startAt = 0, written = '') {
    const total = outline.length
    const words = Math.max(100, Math.round((targetWords(brief) * (total - startAt)) / Math.max(1, total)))
    const input = { title, outline: outlineForRequest(outline), start_at: startAt }
    if (research) input.research = research
    if (written) input.written = written
    return stepRun('article.section', brief, postId, words, input)
}

/**
 * Plain text of the article for the SEO and FAQ steps.
 *
 * @since 1.0.0
 *
 * @param {string} html Article HTML.
 * @returns {string} Text, trimmed to the length the steps accept.
 */
export function articleText(html) {
    return htmlToText(html).slice(0, CONTENT_MAX_CHARS)
}

/**
 * The SEO set-up run.
 *
 * @since 1.0.0
 *
 * @param {Object} brief  Brief.
 * @param {number} postId Post ID.
 * @param {string} title  Title.
 * @param {string} html   Article HTML.
 * @returns {Object} Run.
 */
export function seoRun(brief, postId, title, html) {
    return stepRun('article.seo', brief, postId, STEP_WORDS.seo, { title, content: articleText(html) })
}

/**
 * The FAQ run, seeded with the questions searchers ask.
 *
 * @since 1.0.0
 *
 * @param {Object}   brief     Brief.
 * @param {number}   postId    Post ID.
 * @param {string}   title     Title.
 * @param {string}   html      Article HTML.
 * @param {string[]} questions People Also Ask questions.
 * @returns {Object} Run.
 */
export function faqRun(brief, postId, title, html, questions) {
    return stepRun('article.faq', brief, postId, FAQ_COUNT * FAQ_WORDS_PER_PAIR, {
        title,
        questions: questions.map((question) => question.slice(0, 300)).slice(0, 10),
        content: articleText(html),
        count: FAQ_COUNT,
    })
}

/**
 * The credits the whole wizard may cost.
 *
 * Adds up research (a fixed price), titles, outline, the article, the SEO
 * set-up, the FAQ and the images chosen in the brief, each with its options.
 *
 * @since 1.0.0
 *
 * @param {Object|null} writing  The `pricing.writing` block, or null when unknown.
 * @param {Object}      brief    Brief.
 * @param {boolean}     research Whether the research step will run.
 * @returns {{min: number, max: number}|null} Credit range, or null when the price is unknown.
 */
export function estimateArticle(writing, brief, research) {
    const run = (tier, maxWords) => estimateCredits(writing, { tier, maxWords })
    const parts = [run(brief.tier, STEP_WORDS.titles), run(brief.tier, STEP_WORDS.outline), run(brief.tier, targetWords(brief))]
    if (brief.extras.seo) parts.push(run(brief.tier, STEP_WORDS.seo))
    if (brief.extras.faq) parts.push(run(brief.tier, FAQ_COUNT * FAQ_WORDS_PER_PAIR))
    if (parts.some((part) => part === null)) return null

    let fixed = 0
    if (research) {
        if (typeof writing.research_credits !== 'number') return null
        fixed += writing.research_credits
    }
    const images = brief.extras.images ? Math.min(MAX_IMAGES, Number(brief.imageCount) || 0) + (brief.featuredImage ? 1 : 0) : 0
    if (images > 0 && typeof writing.image_credits === 'number') fixed += images * IMAGE_OPTIONS * writing.image_credits

    return {
        min: parts.reduce((sum, part) => sum + part.min, fixed),
        max: parts.reduce((sum, part) => sum + part.max, fixed),
    }
}
