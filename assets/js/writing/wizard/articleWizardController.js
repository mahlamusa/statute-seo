/**
 * Statute SEO - Runs the article wizard's steps.
 *
 * Framework-free, like `createWritingRun`: the Vue modal passes a reactive
 * state and renders it. Each step is one writing run on the same run
 * controller; the JSON steps read the whole text once the run is done. The
 * article run puts each section into the editor as it completes (see
 * `sectionWriter.js`) and saves its history entry with the article HTML and
 * the sources the user kept. The post is saved as a draft after writing and
 * after each extra.
 *
 * Research that cannot run (not on the plan, not set up on Statute Cloud,
 * or no usable results) never blocks the wizard: the user is told why and
 * goes on without it.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'
import { createWritingRun } from '../createWritingRun'
import { escapeHtml } from '../outputHtml'
import { readFaqs, readOutline, readResearch, readSeo, readTitles } from './articleJson'
import { MAX_IMAGES, faqRun, outlineRun, researchRun, researchText, sectionRun, seoRun, titlesRun } from './articleRequests'
import {
    addUsage,
    addWrittenSection,
    articleHtml,
    continueAt,
    keptSources,
    researchQuestions,
    setExtra,
    setResearch,
    skipResearch,
} from './articleWizard'
import { outlineFrom } from './outline'
import { createSectionWriter } from './sectionWriter'
import { IMAGE_OPTIONS, imageSlots } from './wizardImages'
import { imageFigureHtml, retryRequest } from '../images/imageOptions'

/**
 * Research error codes that mean research is not available, so the wizard goes on without it.
 *
 * @since 1.0.0
 */
export const RESEARCH_UNAVAILABLE = ['serp_not_configured', 'research_failed', 'research_empty', 'plan_required', 'not_available']

/**
 * Why research did not run, in words.
 *
 * @since 1.0.0
 *
 * @param {string} code Error code.
 * @returns {string} Notice for the user.
 */
export function researchNotice(code) {
    switch (code) {
        case 'serp_not_configured':
            return __( 'Live search research is not available on Statute Cloud yet. You can write the article from your brief without it.', 'statute-seo' )
        case 'plan_required':
            return __( 'Live search research needs the Solo plan or higher. You can write the article from your brief without it.', 'statute-seo' )
        case 'research_empty':
            return __( 'The search found no pages to learn from for this keyword. You can write the article from your brief without research.', 'statute-seo' )
        default:
            return __( 'The research could not be finished. You can try again, or write the article from your brief without it.', 'statute-seo' )
    }
}

/**
 * An error for a step that ended without a usable answer.
 *
 * @param {Object} runState The run's state.
 * @returns {Error} Error with the run's `code`, and its message when there is one.
 */
function stepError(runState) {
    const error = new Error((runState.error && runState.error.message) || __( 'The AI could not finish this step. Try again.', 'statute-seo' ))
    error.code = (runState.error && runState.error.code) || (runState.status === 'stopped' ? 'stopped' : 'step_failed')
    return error
}

/**
 * Where writing stands after a run of the article.
 *
 * A run that ended `done` before the last section (Statute Cloud stopped at
 * the word limit or a time limit) is stopped, so the user can continue it.
 * A stop the user chose before any text is not a failure.
 *
 * @since 1.0.0
 *
 * @param {string}  status   The run's status.
 * @param {number}  written  Sections written so far.
 * @param {boolean} sectionsLeft Whether sections of the outline are left.
 * @returns {string} `done`, `stopped`, `interrupted`, `idle` or `failed`.
 */
export function writeStatusAfter(status, written, sectionsLeft) {
    if (written === 0) return status === 'stopped' ? 'idle' : 'failed'
    if (status === 'done') return sectionsLeft ? 'stopped' : 'done'
    return status === 'interrupted' ? 'interrupted' : 'stopped'
}

/**
 * Create the wizard controller.
 *
 * @since 1.0.0
 *
 * @param {Object}   deps
 * @param {Object}   deps.state      Wizard state from `initialWizardState()`; pass a Vue `reactive()`.
 * @param {Object}   deps.runState   State for the run, from `initialRunState()`; pass a Vue `reactive()`.
 * @param {Object}   deps.api        Writing REST client, as `writingApi.js`.
 * @param {function} deps.readStream `readStream()` of `streamClient.js`.
 * @param {function} [deps.handleError] Opens the Connect or credits dialog; returns true when it did.
 * @param {function} [deps.afterRun]   Called when a run ends.
 * @param {Object}   deps.editor     `appendHtml(html)`, `setTitle(title)`, `setSlug(slug)`, `saveDraft({ slug })`, `insertFaq(pairs)`, `saveSeo(fields)` (resolves with the SEO score or null), `setFeaturedImage(id)` and `insertAfterHeading(heading, html)` (both return whether it worked).
 * @param {Object}   deps.post       `{ postId }`.
 * @param {function} deps.generateImages Image client's `generateImages()`.
 * @param {function} deps.sideloadImage  Image client's `sideloadImage()`.
 * @returns {Object} Controller.
 */
export function createArticleWizardController({ state, runState, api, readStream, handleError = () => false, afterRun = () => {}, editor, post, generateImages, sideloadImage }) {
    let observer = null
    let writer = null

    const run = createWritingRun({
        state: runState,
        api: {
            ...api,
            completeRun(saved) {
                if (saved.tool !== 'article-section') return api.completeRun(saved)
                // The run's text is the section bodies; the history keeps the article with its headings, and the sources it was written from.
                if (writer) writer.finish(runState.text)
                return api.completeRun({ ...saved, output: articleHtml(state), sources: keptSources(state).map((source) => ({ url: source.url, title: source.title })) })
            },
        },
        readStream: (options) => readStream({
            ...options,
            onEvent(event) {
                if (observer) observer(event, runState.text)
                options.onEvent(event)
            },
        }),
        handleError,
        afterRun,
    })

    /**
     * Run a step and keep its usage.
     *
     * @param {Object} request Run.
     * @param {boolean} [article] Whether the run writes the article.
     * @returns {Promise<void>}
     */
    async function runStep(request, article = false) {
        await run.start(request)
        addUsage(state, runState, article)
    }

    /**
     * Run a JSON step and read its answer.
     *
     * @param {Object}   request Run.
     * @param {function(string): *} read Reads the text.
     * @returns {Promise<*>} The answer.
     * @throws {Error} When the run did not finish, or its answer could not be read.
     */
    async function jsonStep(request, read) {
        await runStep(request)
        if (runState.status !== 'done') throw stepError(runState)
        try {
            return read(runState.text)
        } catch (error) {
            const unreadable = new Error(__( 'The AI answered in a form the wizard could not read. Try again.', 'statute-seo' ))
            unreadable.code = 'unreadable'
            throw unreadable
        }
    }

    /**
     * The research text the later steps read.
     *
     * @returns {string} Text.
     */
    function research() {
        return researchText(state.research, state.excludedSources)
    }

    /**
     * Save the draft after a change.
     *
     * @param {Object} [options] `{ slug }`.
     * @returns {Promise<void>}
     */
    function save(options = {}) {
        return editor.saveDraft(options)
    }

    /**
     * Generate an option for an image slot and add it to the slot's options.
     *
     * The image is made from the slot's context. When the user edited the
     * prompt used, the edited prompt is drawn exactly as written.
     *
     * @param {Object} slot Image slot; changed in place.
     * @returns {Promise<string>} `ok`, `failed`, `handled` (a dialog said why) or `unavailable` (Statute Cloud has no AI images).
     */
    async function generateFor(slot) {
        slot.message = ''
        try {
            const request = retryRequest({
                post_id: post.postId,
                context: slot.context,
                mode: slot.mode,
                style: state.brief.imageStyle,
                aspect_ratio: state.brief.imageAspectRatio,
                count: IMAGE_OPTIONS,
            }, slot.promptUsed, slot.editedPrompt)
            const result = await generateImages(request)
            addUsage(state, { credits: result && result.credits_charged })
            const promptUsed = result && typeof result.prompt_used === 'string' && result.prompt_used !== '' ? result.prompt_used : (request.prompt || '')
            const made = result && Array.isArray(result.images) ? result.images.map((image) => ({ ...image, promptUsed })) : []
            slot.options = [...slot.options, ...made]
            if (made.length > 0) {
                slot.promptUsed = promptUsed
                slot.editedPrompt = promptUsed
            }
            slot.status = slot.options.length > 0 ? 'ready' : 'failed'
            return slot.status === 'ready' ? 'ok' : 'failed'
        } catch (error) {
            slot.status = 'failed'
            if (error && error.status === 501) return 'unavailable'
            // Credits, plan or connection: the dialog says why, and the rest would fail the same way.
            if (handleError(error)) return 'handled'
            slot.message = (error && error.message) || __( 'The images could not be made this time. Try again.', 'statute-seo' )
            return 'failed'
        }
    }

    return {
        run,

        /**
         * Research the keyword. When research cannot run, the wizard goes on without it.
         *
         * @returns {Promise<void>}
         * @throws {Error} For a failure the user may retry (the notice is set as well).
         */
        async research() {
            const sources = { sources: [], questions: [], typicalWords: 0 }
            observer = (event) => {
                if (event.type === 'sources') Object.assign(sources, { sources: event.sources, questions: event.questions, typicalWords: event.typicalWords })
            }
            try {
                let summary = { topics: [], gaps: [], questions: [] }
                try {
                    summary = await jsonStep(researchRun(state.brief, post.postId), readResearch)
                } catch (error) {
                    // The sources are paid for once they arrive: keep them even when the summary cannot be read.
                    if (error.code !== 'unreadable' || sources.sources.length === 0) throw error
                }
                if (sources.sources.length === 0) {
                    skipResearch(state, researchNotice('research_empty'))
                    return
                }
                setResearch(state, { ...sources, summary })
            } catch (error) {
                skipResearch(state, researchNotice(error.code))
                if (!RESEARCH_UNAVAILABLE.includes(error.code)) throw error
            } finally {
                observer = null
            }
        },

        /**
         * Go on without research.
         *
         * @param {string} reason Why, shown to the user.
         * @returns {void}
         */
        skip(reason) {
            skipResearch(state, reason)
        },

        /**
         * The section being written.
         *
         * @param {string} text The run's text so far.
         * @returns {{index: number, heading: string, body: string}|null} Section, or null when no section is being written.
         */
        liveSection(text) {
            return writer ? writer.current(text) : null
        },

        /**
         * Ask for title options.
         *
         * @returns {Promise<void>}
         */
        async titles() {
            state.titles = await jsonStep(titlesRun(state.brief, post.postId, research()), readTitles)
            if (state.title === '' && state.titles.length > 0) state.title = state.titles[0]
        },

        /**
         * Ask for an outline; it replaces the one being edited.
         *
         * @returns {Promise<void>}
         */
        async outline() {
            const sections = await jsonStep(outlineRun(state.brief, post.postId, state.title.trim(), research()), readOutline)
            if (sections.length === 0) throw stepError({ status: 'done', error: { code: 'empty_outline', message: __( 'The AI suggested no sections. Try again, or add them yourself.', 'statute-seo' ) } })
            state.outline = outlineFrom(sections)
        },

        /**
         * Write the article from a section to the end, putting each section into the editor, then save the draft.
         *
         * @param {boolean} [resume] Continue after the last written section instead of starting over.
         * @returns {Promise<void>}
         */
        async write(resume = false) {
            const startAt = resume ? continueAt(state) : 0
            if (!resume) {
                state.written = []
                editor.setTitle(state.title.trim())
            }
            writer = createSectionWriter({
                insert(section) {
                    editor.appendHtml(section.html)
                    addWrittenSection(state, section)
                },
            })
            observer = (event, text) => writer.observe(event, text)
            state.writeStatus = 'writing'
            try {
                await runStep(sectionRun(state.brief, post.postId, state.title.trim(), state.outline, research(), startAt, resume ? articleHtml(state) : ''), true)
                writer.finish(runState.text)
            } finally {
                observer = null
                writer = null
            }
            state.writeStatus = writeStatusAfter(runState.status, state.written.length, continueAt(state) < state.outline.length)
            if (state.written.length > 0) await save()
        },

        /**
         * Stop the run in progress. Text already written stays.
         *
         * @returns {void}
         */
        stop() {
            run.stop()
        },

        /**
         * Fill the SEO title, meta description, keywords and slug, save them, and read the SEO score.
         *
         * @returns {Promise<void>}
         */
        async seo() {
            setExtra(state, 'seo', 'running')
            try {
                const seo = await jsonStep(seoRun(state.brief, post.postId, state.title.trim(), articleHtml(state)), readSeo)
                const focus = seo.focusKeyword || state.brief.keyword.trim()
                const keywords = [focus, ...seo.keywords.filter((keyword) => keyword.toLowerCase() !== focus.toLowerCase())].slice(0, 10)
                if (seo.slug) editor.setSlug(seo.slug)
                await save({ slug: seo.slug })
                state.score = await editor.saveSeo({ title: seo.title, description: seo.description, keywords })
                setExtra(state, 'seo', 'done')
            } catch (error) {
                setExtra(state, 'seo', 'failed')
                throw error
            }
        },

        /**
         * Write a FAQ from the questions searchers ask, add it with its FAQPage markup, and save.
         *
         * @returns {Promise<void>}
         */
        async faq() {
            setExtra(state, 'faq', 'running')
            try {
                const pairs = await jsonStep(faqRun(state.brief, post.postId, state.title.trim(), articleHtml(state), researchQuestions(state)), readFaqs)
                if (pairs.length === 0 || !editor.insertFaq(pairs)) throw stepError({ status: 'done', error: { code: 'faq_not_inserted', message: __( 'The FAQ could not be added to the post. Try again.', 'statute-seo' ) } })
                await save()
                setExtra(state, 'faq', 'done')
            } catch (error) {
                setExtra(state, 'faq', 'failed')
                throw error
            }
        },

        /**
         * Generate an option for each featured and section image chosen in the brief.
         *
         * Each image gets one option; the user then adds it with
         * `useImage()`, asks for another with `anotherImage()`, or skips it.
         * Try again generates only the images that failed. A Statute Cloud
         * without AI images answers 501, and the step is skipped with a
         * notice. The credits charged count towards the wizard's total.
         *
         * @returns {Promise<void>}
         */
        async images() {
            setExtra(state, 'images', 'running')
            if (state.images.length === 0) state.images = imageSlots(state, MAX_IMAGES)
            for (const slot of state.images.filter((item) => ['pending', 'failed'].includes(item.status))) {
                slot.status = 'generating'
                const outcome = await generateFor(slot)
                if (outcome === 'unavailable') {
                    state.images = []
                    setExtra(state, 'images', 'unavailable')
                    return
                }
                if (outcome === 'handled') {
                    setExtra(state, 'images', 'failed')
                    return
                }
            }
            setExtra(state, 'images', state.images.some((slot) => slot.status === 'failed') ? 'failed' : 'done')
        },

        /**
         * Generate one more option for an image the user did not pick yet.
         *
         * Made again from the article, or from the prompt used exactly as
         * the user edited it.
         *
         * @param {string} key Image slot key.
         * @returns {Promise<void>}
         */
        async anotherImage(key) {
            const slot = state.images.find((item) => item.key === key)
            if (!slot || slot.status !== 'ready') return
            slot.status = 'generating'
            await generateFor(slot)
            // A failed extra option keeps the ones already made.
            if (slot.status === 'failed' && slot.options.length > 0) slot.status = 'ready'
        },

        /**
         * Add the picked option of an image to the Media Library and place it.
         *
         * The featured image becomes the post's featured image; a section
         * image goes right after its heading. The draft is then saved.
         *
         * @param {string} key      Image slot key.
         * @param {string} optionId ID of the picked option.
         * @returns {Promise<void>}
         */
        async useImage(key, optionId) {
            const slot = state.images.find((item) => item.key === key)
            const option = slot ? slot.options.find((item) => item.id === optionId) : null
            if (!option || slot.status !== 'ready') return
            slot.status = 'adding'
            slot.message = ''
            try {
                const attachment = await sideloadImage({ url: option.url, alt: option.alt || '', title: slot.title, prompt: option.promptUsed || slot.title, post_id: post.postId })
                slot.attachment = attachment
                slot.options = []
                slot.status = 'added'
                const placed = slot.featured ? editor.setFeaturedImage(attachment.id) : editor.insertAfterHeading(slot.heading, imageFigureHtml(attachment))
                if (!placed) slot.message = __( 'The image is in the Media Library, but it could not be placed in the post. Add it from the Media Library.', 'statute-seo' )
                await save()
            } catch (error) {
                if (slot.status === 'adding') slot.status = 'ready'
                if (!handleError(error)) slot.message = (error && error.message) || __( 'The image could not be added. Try again.', 'statute-seo' )
            }
        },

        /**
         * Leave an image out.
         *
         * @param {string} key Image slot key.
         * @returns {void}
         */
        skipImage(key) {
            const slot = state.images.find((item) => item.key === key)
            if (!slot || slot.status === 'adding' || slot.status === 'added') return
            slot.status = 'skipped'
            slot.options = []
        },

        /**
         * Add a Sources section listing the sources the user kept, and save.
         *
         * @returns {Promise<void>}
         */
        async insertSources() {
            const sources = keptSources(state)
            if (sources.length === 0 || state.sourcesInserted) return
            const items = sources.map((source) => `<li><a href="${escapeHtml(source.url)}">${escapeHtml(source.title || source.url)}</a></li>`).join('')
            editor.appendHtml(`<h2>${escapeHtml(__( 'Sources', 'statute-seo' ))}</h2>\n<ul>${items}</ul>`)
            state.sourcesInserted = true
            await save()
        },
    }
}
