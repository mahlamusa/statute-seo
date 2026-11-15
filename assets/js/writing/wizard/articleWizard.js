/**
 * Statute SEO - The article wizard's state machine.
 *
 * Framework-free, so it is tested on its own and the Vue modal only renders
 * it. Steps, in order: `place` (only when the post already has content or is
 * not a draft: append below, or start a new draft), `brief`, `research`,
 * `title`, `outline`, `write`, `extras`, `summary`.
 *
 * The Extras step is left out when the brief chose no extras. Moving on is
 * allowed when the current step is complete; moving back is
 * allowed until writing starts, after which the article is in the post and
 * the earlier steps no longer apply. Research may be skipped with a reason
 * (not available on the plan or not set up on Statute Cloud), and the later
 * steps then work from the brief alone.
 *
 * @since 1.0.0
 */
import { briefProblem, initialBrief } from './articleRequests'
import { outlineProblem } from './outline'

/**
 * The steps, in order.
 *
 * @since 1.0.0
 */
export const STEPS = ['place', 'brief', 'research', 'title', 'outline', 'write', 'extras', 'summary']

/**
 * The extras, in the order they run. Internal links change the saved post
 * on the server, so they start once SEO set-up and the FAQ are saved, and
 * wait for the user's review. Images follow the links: they start when the
 * user is done with the links, so an image placed in the editor never
 * races a link written on the server.
 *
 * @since 1.0.0
 */
export const EXTRAS = ['seo', 'faq', 'links', 'images']

/**
 * Longest title Statute Cloud accepts.
 *
 * @since 1.0.0
 */
export const MAX_TITLE_LENGTH = 300

/**
 * The state of a wizard that has not started.
 *
 * @since 1.0.0
 *
 * @param {Object}  post
 * @param {boolean} post.hasContent Whether the post already has content.
 * @param {boolean} post.isDraft    Whether the post is a draft the wizard may save.
 * @param {boolean} post.canLink    Whether internal links can be inserted into the post.
 * @returns {Object} Fresh state.
 */
export function initialWizardState({ hasContent = false, isDraft = true, canLink = true } = {}) {
    const brief = initialBrief()
    if (!canLink) brief.extras.links = false
    return {
        step: hasContent || !isDraft ? 'place' : 'brief',
        // Append below the content when the post is a draft; otherwise only a new draft is possible.
        canAppend: isDraft,
        // Appending keeps the post's own title.
        keepsTitle: hasContent,
        canLink,
        brief,
        // The brief the research, titles and outline were made for.
        briefKey: '',
        research: null,
        researchSkipped: '',
        excludedSources: [],
        titles: [],
        title: '',
        outline: [],
        // Sections written so far: `{ index, heading, html }`.
        written: [],
        writeStatus: 'idle',
        extras: Object.fromEntries(EXTRAS.map((extra) => [extra, 'pending'])),
        words: 0,
        credits: 0,
        score: null,
        sourcesInserted: false,
        // Featured and section images: slots from `imageSlots()`.
        images: [],
    }
}

/**
 * Why the current step is not complete.
 *
 * @since 1.0.0
 *
 * @param {Object} state Wizard state.
 * @returns {string} A problem code, or an empty string when the wizard may move on.
 */
export function stepProblem(state) {
    switch (state.step) {
        case 'place':
            return 'choose_place'
        case 'brief':
            return briefProblem(state.brief)
        case 'research':
            return state.research || state.researchSkipped ? '' : 'research'
        case 'title': {
            const title = state.title.trim()
            if (title === '') return 'title'
            return title.length > MAX_TITLE_LENGTH ? 'title_length' : ''
        }
        case 'outline':
            return outlineProblem(state.outline)
        case 'write':
            return state.written.length > 0 && ['done', 'stopped', 'interrupted'].includes(state.writeStatus) ? '' : 'write'
        case 'extras':
            return EXTRAS.some((extra) => state.extras[extra] === 'running') ? 'extras' : ''
        default:
            return 'last'
    }
}

/**
 * The step after the current one.
 *
 * @since 1.0.0
 *
 * @param {Object} state Wizard state.
 * @returns {string} Next step, or the current one when it is not complete.
 */
export function nextStep(state) {
    if (stepProblem(state) !== '') return state.step
    const next = STEPS[STEPS.indexOf(state.step) + 1] || state.step
    return next === 'extras' && chosenExtras(state).length === 0 ? 'summary' : next
}

/**
 * Move to the next step.
 *
 * @since 1.0.0
 *
 * @param {Object} state Wizard state; changed in place.
 * @returns {boolean} True when the step changed.
 */
export function goNext(state) {
    const next = nextStep(state)
    if (next === state.step) return false
    state.step = next
    return true
}

/**
 * Whether the wizard may go back from the current step.
 *
 * @since 1.0.0
 *
 * @param {Object} state Wizard state.
 * @returns {boolean} True from research, title and outline; never back to the place choice or once writing started.
 */
export function canGoBack(state) {
    return ['research', 'title', 'outline'].includes(state.step) && state.writeStatus === 'idle'
}

/**
 * Move to the previous step.
 *
 * @since 1.0.0
 *
 * @param {Object} state Wizard state; changed in place.
 * @returns {boolean} True when the step changed.
 */
export function goBack(state) {
    if (!canGoBack(state)) return false
    state.step = STEPS[STEPS.indexOf(state.step) - 1]
    return true
}

/**
 * Choose to append the article below the post's content.
 *
 * @since 1.0.0
 *
 * @param {Object} state Wizard state; changed in place.
 * @returns {boolean} True when the wizard moved to the brief; false when the post cannot take the article.
 */
export function appendToPost(state) {
    if (state.step !== 'place' || !state.canAppend) return false
    state.step = 'brief'
    return true
}

/**
 * Forget what an earlier brief produced when the brief changed.
 *
 * Going back to the brief and changing it would otherwise carry the old
 * research, titles and outline into the article.
 *
 * @since 1.0.0
 *
 * @param {Object} state Wizard state; changed in place.
 * @param {string} key   What the research depends on in the brief, such as its JSON.
 * @returns {boolean} True when the earlier results were cleared.
 */
export function applyBrief(state, key) {
    if (state.briefKey === key) return false
    const cleared = state.briefKey !== ''
    state.briefKey = key
    state.research = null
    state.researchSkipped = ''
    state.excludedSources = []
    state.titles = []
    state.title = ''
    state.outline = []
    return cleared
}

/**
 * Whether the wizard made anything that closing it would lose.
 *
 * @since 1.0.0
 *
 * @param {Object} state Wizard state.
 * @returns {boolean} True once research, titles, an outline or a section exist, or credits were spent.
 */
export function hasProgress(state) {
    return Boolean(state.research) || state.titles.length > 0 || state.outline.length > 0 || state.written.length > 0 || state.credits > 0
}

/**
 * Keep the research Statute Cloud found.
 *
 * @since 1.0.0
 *
 * @param {Object} state    Wizard state; changed in place.
 * @param {Object} research `{ sources, questions, typicalWords, summary }`.
 * @returns {void}
 */
export function setResearch(state, research) {
    state.research = research
    state.researchSkipped = ''
    state.excludedSources = []
}

/**
 * Go on without research.
 *
 * @since 1.0.0
 *
 * @param {Object} state  Wizard state; changed in place.
 * @param {string} reason Why research did not run, shown to the user.
 * @returns {void}
 */
export function skipResearch(state, reason) {
    state.research = null
    state.researchSkipped = reason
    state.excludedSources = []
}

/**
 * Tick or untick a source.
 *
 * @since 1.0.0
 *
 * @param {Object} state Wizard state; changed in place.
 * @param {number} id    Source ID.
 * @returns {void}
 */
export function toggleSource(state, id) {
    state.excludedSources = state.excludedSources.includes(id)
        ? state.excludedSources.filter((item) => item !== id)
        : [...state.excludedSources, id]
}

/**
 * The sources the user kept.
 *
 * @since 1.0.0
 *
 * @param {Object} state Wizard state.
 * @returns {Object[]} Sources.
 */
export function keptSources(state) {
    return state.research ? state.research.sources.filter((source) => !state.excludedSources.includes(source.id)) : []
}

/**
 * The questions searchers ask: People Also Ask and the research summary's.
 *
 * @since 1.0.0
 *
 * @param {Object} state Wizard state.
 * @returns {string[]} Questions, without duplicates.
 */
export function researchQuestions(state) {
    if (!state.research) return []
    const summary = state.research.summary ? state.research.summary.questions : []
    return [...new Set([...(state.research.questions || []), ...summary])]
}

/**
 * Record the section the article run is writing, and the text of the one before.
 *
 * @since 1.0.0
 *
 * @param {Object} state   Wizard state; changed in place.
 * @param {Object} section `{ index, heading, html }`.
 * @returns {void}
 */
export function addWrittenSection(state, section) {
    state.written = [...state.written.filter((item) => item.index !== section.index), section].sort((a, b) => a.index - b.index)
}

/**
 * The section a continued run starts at: the one after the last written.
 *
 * @since 1.0.0
 *
 * @param {Object} state Wizard state.
 * @returns {number} Section index; the outline length when every section is written.
 */
export function continueAt(state) {
    return state.written.length === 0 ? 0 : state.written[state.written.length - 1].index + 1
}

/**
 * Whether there are sections left to write after a stop.
 *
 * @since 1.0.0
 *
 * @param {Object} state Wizard state.
 * @returns {boolean} True when stopped or interrupted before the last section.
 */
export function canContinueWriting(state) {
    return ['stopped', 'interrupted'].includes(state.writeStatus) && continueAt(state) < state.outline.length
}

/**
 * The article written so far as HTML, one H2 per section.
 *
 * @since 1.0.0
 *
 * @param {Object} state Wizard state.
 * @returns {string} HTML.
 */
export function articleHtml(state) {
    return state.written.map((section) => section.html).join('\n')
}

/**
 * Add a finished run's words and credits to the totals.
 *
 * @since 1.0.0
 *
 * @param {Object} state Wizard state; changed in place.
 * @param {Object} run   `{ words, credits }` of the run.
 * @param {boolean} [article] Whether the run wrote the article, whose words count as the article's.
 * @returns {void}
 */
export function addUsage(state, run, article = false) {
    state.credits += Number(run.credits) || 0
    if (article) state.words += Number(run.words) || 0
}

/**
 * Set where an extra stands.
 *
 * @since 1.0.0
 *
 * @param {Object} state  Wizard state; changed in place.
 * @param {string} extra  One of {@see EXTRAS}.
 * @param {string} status `pending`, `running`, `done`, `skipped` or `failed`.
 * @returns {void}
 */
export function setExtra(state, extra, status) {
    state.extras = { ...state.extras, [extra]: status }
}

/**
 * The extras the brief asked for, in the order they run.
 *
 * @since 1.0.0
 *
 * @param {Object} state Wizard state.
 * @returns {string[]} Extras.
 */
export function chosenExtras(state) {
    return EXTRAS.filter((extra) => state.brief.extras[extra])
}

/**
 * The extras that run one after another without the user: those before the
 * internal links review that have not run yet (all of them without links).
 *
 * @since 1.0.0
 *
 * @param {Object} state Wizard state.
 * @returns {string[]} Extras, in order.
 */
export function extrasToRun(state) {
    const extras = chosenExtras(state)
    const until = extras.indexOf('links')
    return (until === -1 ? extras : extras.slice(0, until)).filter((extra) => state.extras[extra] === 'pending')
}

/**
 * Whether the internal links review is open: the extras before it are
 * finished and saved, and the images after it have not started.
 *
 * @since 1.0.0
 *
 * @param {Object} state Wizard state.
 * @returns {boolean} True while the user may insert links.
 */
export function linksOpen(state) {
    const extras = chosenExtras(state)
    if (!extras.includes('links')) return false
    const before = extras.slice(0, extras.indexOf('links'))
    if (state.extras.links === 'skipped') return false
    if (before.some((extra) => ['pending', 'running'].includes(state.extras[extra]))) return false
    return !extras.includes('images') || state.extras.images === 'pending'
}

/**
 * Whether the images wait for the user to finish the links review.
 *
 * @since 1.0.0
 *
 * @param {Object} state Wizard state.
 * @returns {boolean} True when the next action is to go on to the images.
 */
export function imagesWaitForLinks(state) {
    return linksOpen(state) && chosenExtras(state).includes('images')
}

/**
 * End the internal links review: `done` when a link changed the post, otherwise `skipped`.
 *
 * @since 1.0.0
 *
 * @param {Object} state Wizard state; changed in place.
 * @returns {void}
 */
export function finishLinks(state) {
    if (state.extras.links !== 'done') setExtra(state, 'links', 'skipped')
}
