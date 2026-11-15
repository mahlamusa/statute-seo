<template>
    <div v-if="launcher.open && wizard" class="awz-root">
        <div class="awz-scrim" />
        <section
            ref="dialog"
            class="awz"
            tabindex="-1"
            role="dialog"
            aria-modal="true"
            aria-labelledby="statute-seo-awz-title"
            @keydown="onKeydown"
        >
            <header class="awz__head">
                <div>
                    <div class="eyebrow">{{ __( 'Content AI', 'statute-seo' ) }}</div>
                    <h2 id="statute-seo-awz-title" ref="heading" class="awz__title" tabindex="-1">{{ TITLES[wizard.step] }}</h2>
                </div>
                <button type="button" class="drawer__close" :aria-label="__( 'Close the article wizard', 'statute-seo' )" @click="requestClose">✕</button>
            </header>
            <ol class="awz__steps" :aria-label="__( 'Wizard steps', 'statute-seo' )">
                <li v-for="step in shownSteps" :key="step" :class="{ 'is-active': step === wizard.step }" :aria-current="step === wizard.step ? 'step' : undefined">
                    {{ STEP_LABELS[step] }}
                </li>
            </ol>

            <div class="awz__body">
                <div v-if="wizard.step === 'place'" class="awz-step">
                    <p>{{ wizard.canAppend ? __( 'This post already has content. Where should the article go?', 'statute-seo' ) : __( 'This post is not a draft, so the wizard writes the article in a new draft. Nothing is published.', 'statute-seo' ) }}</p>
                    <div class="row awz-row">
                        <button v-if="wizard.canAppend" type="button" class="btn btn--accent" @click="appendToPost(wizard)">{{ __( 'Append below the content', 'statute-seo' ) }}</button>
                        <a class="btn" :href="newDraftUrl(launcher.post.postType)">{{ __( 'Open in a new draft', 'statute-seo' ) }}</a>
                    </div>
                </div>
                <WizardBrief v-else-if="wizard.step === 'brief'" :state="wizard" :research="researchPlan === null" />
                <WizardResearch v-else-if="wizard.step === 'research'" :state="wizard" :busy="busy" :run="runState" :can-retry="researchPlan === null" @retry="startResearch" />
                <WizardTitle v-else-if="wizard.step === 'title'" :state="wizard" :busy="busy" :run="runState" @regenerate="perform(controller.titles)" />
                <WizardOutline v-else-if="wizard.step === 'outline'" :state="wizard" :busy="busy" :run="runState" @regenerate="perform(controller.outline)" />
                <WizardWrite v-else-if="wizard.step === 'write'" :state="wizard" :live="live" @continue="write(true)" @retry="write(false)" />
                <WizardExtras v-else-if="wizard.step === 'extras'" :state="wizard" :post-id="launcher.post.postId" :busy="busy || linksBusy" @retry="runExtra" @links-changed="perform(reloadAfterLinks)" @links-requested="addLinkCredits" @links-busy="(writing) => (linksBusy = writing)" @use-image="(key, id) => perform(() => controller.useImage(key, id))" @skip-image="(key) => controller.skipImage(key)" @another-image="(key) => perform(() => controller.anotherImage(key))" />
                <WizardSummary v-else :state="wizard" :busy="busy" @insert-sources="perform(controller.insertSources)" />

                <p v-if="error" class="awz-error" role="alert">{{ error }}</p>
            </div>

            <footer class="awz__foot">
                <button v-if="canGoBack(wizard) && !busy" type="button" class="btn btn--ghost" @click="goBack(wizard)">{{ __( 'Back', 'statute-seo' ) }}</button>
                <span class="dim awz__credits">
                    {{ wizard.credits > 0 ? sprintf( /* translators: %d: credits */ __( 'Credits used so far: %d', 'statute-seo' ), wizard.credits ) : '' }}
                </span>
                <button v-if="running" type="button" class="btn" @click="controller.stop()">{{ __( 'Stop', 'statute-seo' ) }}</button>
                <button v-if="primaryLabel" type="button" class="btn btn--accent" :disabled="busy || linksBusy || stepProblem(wizard) !== ''" @click="next">
                    {{ primaryLabel }}
                </button>
                <button v-else-if="wizard.step === 'summary'" type="button" class="btn btn--accent" @click="close">{{ __( 'Open in editor', 'statute-seo' ) }}</button>
            </footer>
        </section>
    </div>
</template>

<script setup>
/**
 * Statute SEO - The article wizard modal.
 *
 * Renders the wizard state machine (`articleWizard.js`) and runs its steps
 * through the controller (`articleWizardController.js`), writing into the
 * post open in the block or classic editor through the editor adapter. Each
 * step runs when the user moves to it: research, titles, outline, the
 * article itself, then the extras in order. Opened from the drawer Write
 * tab, or by the edit screen that **Add new with AI** opens.
 *
 * Focus stays in the dialog: it starts on the keyword field, moves to the
 * step heading when the step changes or a step starts working, and goes
 * back to the opener on close. Closing after something was made asks
 * first, and opening the wizard again on the same post, until the page is
 * left, picks up where it stopped.
 *
 * @since 1.0.0
 */
import './articleWizard.css'
import { computed, nextTick, onBeforeUnmount, reactive, ref, shallowRef, watch } from 'vue'
import { __, sprintf } from '@wordpress/i18n'
import { actionCost, refreshCloudContext, requiredPlan, useCloudContext } from '@/js/cloud/cloudContext'
import { handleCloudError } from '@/js/cloud/handleCloudError'
import { saveObject } from '@/js/seo-drawer/api'
import { insertFaq } from '@/js/seo-drawer/faq/faqBlocks'
import { initialRunState } from '../createWritingRun'
import { generateImages, sideloadImage } from '../imagesApi'
import { setFeaturedImage } from '../images/imageOptions'
import { insertAfterHeading } from './wizardImages'
import { pickEditorAdapter } from '../pickEditorAdapter'
import { sanitizeHtml } from '../sanitizeHtml'
import { readStream } from '../streamClient'
import writingApi from '../writingApi'
import { newDraftUrl, reloadContent, saveDraft, setPostSlug, setPostTitle } from './articleDraft'
import {
    STEPS,
    addUsage,
    applyBrief,
    appendToPost,
    canGoBack,
    chosenExtras,
    extrasToRun,
    finishLinks,
    goBack,
    goNext,
    hasProgress,
    imagesWaitForLinks,
    initialWizardState,
    setExtra,
    stepProblem,
} from './articleWizard'
import { createArticleWizardController, researchNotice } from './articleWizardController'
import { briefInput } from './articleRequests'
import { closeArticleWizard, useArticleWizardLauncher } from './wizardLauncher'
import WizardBrief from './WizardBrief.vue'
import WizardResearch from './WizardResearch.vue'
import WizardTitle from './WizardTitle.vue'
import WizardOutline from './WizardOutline.vue'
import WizardWrite from './WizardWrite.vue'
import WizardExtras from './WizardExtras.vue'
import WizardSummary from './WizardSummary.vue'

const STEP_LABELS = {
    place: __( 'Place', 'statute-seo' ),
    brief: __( 'Brief', 'statute-seo' ),
    research: __( 'Research', 'statute-seo' ),
    title: __( 'Title', 'statute-seo' ),
    outline: __( 'Outline', 'statute-seo' ),
    write: __( 'Write', 'statute-seo' ),
    extras: __( 'Extras', 'statute-seo' ),
    summary: __( 'Summary', 'statute-seo' ),
}

const TITLES = {
    place: __( 'Write an article', 'statute-seo' ),
    brief: __( 'What should the article be about?', 'statute-seo' ),
    research: __( 'What ranks for this keyword', 'statute-seo' ),
    title: __( 'Choose a title', 'statute-seo' ),
    outline: __( 'Shape the outline', 'statute-seo' ),
    write: __( 'Writing the article', 'statute-seo' ),
    extras: __( 'Finishing touches', 'statute-seo' ),
    summary: __( 'Your draft is ready', 'statute-seo' ),
}

const launcher = useArticleWizardLauncher()
const cloud = useCloudContext()

const wizard = ref(null)
const runState = reactive(initialRunState())
const controller = shallowRef(null)
const busy = ref(false)
// Whether the links panel is writing a link into the saved post.
const linksBusy = ref(false)
const error = ref('')
const dialog = ref(null)
const heading = ref(null)
// Where focus was before the wizard opened, to return it on close.
let opener = null
// The wizard closed before it finished, kept so opening it again on the same post resumes it.
let paused = null
// Steps still running, also after a close: a resumed wizard stays busy until they end.
let pending = 0
// Bumped by the run's text, so the live section re-renders as text arrives.
const live = computed(() => (controller.value && wizard.value && wizard.value.writeStatus === 'writing' ? controller.value.liveSection(runState.text) : null))

const running = computed(() => runState.status === 'preparing' || runState.status === 'streaming')
const shownSteps = computed(() => STEPS.filter((step) => {
    if (step === 'place') return wizard.value && wizard.value.step === 'place'
    return step !== 'extras' || (wizard.value && chosenExtras(wizard.value).length > 0)
}))
// The plan research needs, when the current plan is known to be too low.
const researchPlan = computed(() => requiredPlan(cloud, 'write.research'))

const primaryLabel = computed(() => {
    if (!wizard.value) return ''
    switch (wizard.value.step) {
        case 'brief':
            return researchPlan.value === null ? __( 'Research the keyword', 'statute-seo' ) : __( 'Continue', 'statute-seo' )
        case 'research':
        case 'title':
            return __( 'Continue', 'statute-seo' )
        case 'outline':
            return __( 'Write the article', 'statute-seo' )
        case 'write':
            return chosenExtras(wizard.value).length > 0 ? __( 'Continue to extras', 'statute-seo' ) : __( 'Finish', 'statute-seo' )
        case 'extras':
            if (extrasToRun(wizard.value).length > 0) return __( 'Continue', 'statute-seo' )
            return imagesWaitForLinks(wizard.value) ? __( 'Continue to images', 'statute-seo' ) : __( 'Finish', 'statute-seo' )
        default:
            return ''
    }
})

/**
 * The editor operations the controller uses, for the post being edited.
 *
 * @since 1.0.0
 *
 * @param {Object} post Edited post, from `editedPost()`.
 * @returns {Object} Editor operations.
 */
function editorFor(post) {
    // One adapter for the whole run, so in Elementor every section goes into the same new Text Editor.
    let adapter = null
    return {
        appendHtml(html) {
            adapter = adapter || pickEditorAdapter()
            if (!adapter) throw new Error(__( 'There is no editor open to write into.', 'statute-seo' ))
            adapter.appendBlocks(sanitizeHtml(html))
        },
        // A post that had content keeps its title.
        setTitle: (title) => {
            if (!post.hasContent) setPostTitle(title)
        },
        setSlug: (slug) => setPostSlug(slug),
        setFeaturedImage: (id) => setFeaturedImage(id),
        // The image block is built from the attachment with every value escaped; the sanitizer would drop the image.
        insertAfterHeading: (heading, html) => insertAfterHeading(heading, html),
        saveDraft: ({ slug = '' } = {}) => saveDraft({ postId: post.postId, slug }),
        insertFaq: (pairs) => insertFaq(post.postId, pairs, __( 'Frequently asked questions', 'statute-seo' )) !== '',
        async saveSeo({ title, description, keywords }) {
            // A field the AI left empty keeps what the post has.
            const fields = { _statute_seo_focus_keywords: keywords }
            if (title) fields._statute_seo_title = title
            if (description) fields._statute_seo_meta_description = description
            const saved = await saveObject('post', post.postId, fields)
            const score = saved && typeof saved.score === 'number' ? saved.score : null
            // An open drawer and the editor's score badge refresh from this.
            window.dispatchEvent(new CustomEvent('statute-seo:saved', { detail: { id: post.postId, type: 'post', score } }))
            return score
        },
    }
}

// A fresh wizard each time it opens, unless it was closed on this post before it finished.
watch(
    () => launcher.open,
    (open) => {
        if (!open) return
        const post = launcher.post
        error.value = ''
        busy.value = pending > 0
        linksBusy.value = false
        opener = document.activeElement
        document.addEventListener('keydown', onStrayKeydown)
        if (paused && paused.postId === post.postId) {
            wizard.value = paused.wizard
            controller.value = paused.controller
            paused = null
            refreshCloudContext(true)
            focusLater(() => heading.value)
            return
        }
        paused = null
        Object.assign(runState, initialRunState())
        wizard.value = reactive(initialWizardState({ hasContent: post.hasContent, isDraft: post.isDraft, canLink: post.canLink }))
        controller.value = createArticleWizardController({
            state: wizard.value,
            runState,
            api: writingApi,
            readStream,
            handleError: handleCloudError,
            afterRun: () => refreshCloudContext(true),
            editor: editorFor(post),
            post,
            generateImages,
            sideloadImage,
        })
        refreshCloudContext(true)
        // The keyword field on the brief, or the first choice on the place step.
        focusLater(() => dialog.value && dialog.value.querySelector('.awz__body [data-autofocus], .awz__body button, .awz__body a[href]'))
    },
    { immediate: true },
)

// A new step starts with focus on its heading.
watch(
    () => (wizard.value ? wizard.value.step : null),
    (step, previous) => {
        if (step && previous) focusLater(() => heading.value)
    },
)

/**
 * Focus an element of the dialog once the DOM has updated, or the dialog itself.
 *
 * @since 1.0.0
 *
 * @param {function(): (HTMLElement|null)} find Finds the element to focus.
 * @returns {void}
 */
function focusLater(find) {
    nextTick(() => {
        const element = find() || dialog.value
        if (element) element.focus()
    })
}

/**
 * Add the credits of a new internal link suggestions job to the total.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function addLinkCredits() {
    if (wizard.value) addUsage(wizard.value, { credits: actionCost(cloud, 'internal_links') })
}

/**
 * Run a step, showing its error.
 *
 * @since 1.0.0
 *
 * @param {function(): Promise<void>} step Step.
 * @returns {Promise<boolean>} True when it finished without an error.
 */
async function perform(step) {
    pending++
    busy.value = true
    error.value = ''
    // The button that started the step is disabled or gone now; keep focus in the dialog.
    focusLater(() => (dialog.value && dialog.value.contains(document.activeElement) && !document.activeElement.disabled ? document.activeElement : heading.value))
    try {
        await step()
        return true
    } catch (caught) {
        // A stop is the user's choice, not an error.
        if (caught && caught.code !== 'stopped') error.value = (caught && caught.message) || __( 'Something went wrong. Try again.', 'statute-seo' )
        return false
    } finally {
        pending--
        busy.value = pending > 0
    }
}

/**
 * Run the research, or skip it when the plan does not include it.
 *
 * @since 1.0.0
 *
 * @returns {Promise<boolean>} True when it finished without an error.
 */
function startResearch() {
    if (researchPlan.value !== null) {
        controller.value.skip(researchNotice('plan_required'))
        return Promise.resolve(true)
    }
    return perform(controller.value.research)
}

/**
 * Write the article, from the start or after the last written section.
 *
 * @since 1.0.0
 *
 * @param {boolean} resume Whether to continue after a stop.
 * @returns {Promise<boolean>} True when it finished without an error.
 */
function write(resume) {
    const current = controller.value
    const state = wizard.value
    return perform(async () => {
        await current.write(resume)
        if (runState.error && state.writeStatus !== 'done') throw new Error(runState.error.message || __( 'Writing stopped before the end. Continue writing to finish the article.', 'statute-seo' ))
    })
}

/**
 * Run one extra.
 *
 * @since 1.0.0
 *
 * @param {string} extra `seo`, `faq` or `images`.
 * @returns {Promise<boolean>} True when it finished without an error.
 */
function runExtra(extra) {
    return controller.value ? perform(controller.value[extra]) : Promise.resolve(false)
}

/**
 * Run the extras that have not run yet, in order. Internal links wait for
 * the user's review, and the images after them start when the user goes on
 * from it. A stop or close ends the run; Continue picks up the rest.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function runExtras() {
    const current = controller.value
    for (const extra of extrasToRun(wizard.value)) {
        await runExtra(extra)
        // Stop or close ends the extras: the next one would start a new paid run.
        if (controller.value !== current || runState.status === 'stopped') return
    }
}

/**
 * Take back the content after a link was inserted or removed on the server.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function reloadAfterLinks() {
    await reloadContent(launcher.post.postId)
    setExtra(wizard.value, 'links', 'done')
}

/**
 * Move to the next step and run it. On the Extras step, run the extras a
 * stop left, or go from the links review on to the images, instead.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function next() {
    const state = wizard.value
    if (state.step === 'extras' && extrasToRun(state).length > 0) {
        await runExtras()
        return
    }
    if (state.step === 'extras' && imagesWaitForLinks(state)) {
        finishLinks(state)
        await runExtra('images')
        return
    }
    if (state.step === 'brief' && stepProblem(state) === '') {
        applyBrief(state, JSON.stringify([briefInput(state.brief), state.brief.language, state.brief.voiceId, state.brief.tier, state.brief.length, state.brief.customWords]))
        if (researchPlan.value !== null) controller.value.skip(researchNotice('plan_required'))
    }
    if (!goNext(state)) return

    switch (state.step) {
        case 'research':
            if (!state.research && !state.researchSkipped) await startResearch()
            break
        case 'title':
            if (state.titles.length === 0) await perform(controller.value.titles)
            break
        case 'outline':
            if (state.outline.length === 0) await perform(controller.value.outline)
            break
        case 'write':
            await write(false)
            break
        case 'extras':
            await runExtras()
            break
        default:
    }
}

/**
 * Keep the keyboard in the dialog: Tab cycles through its controls, and Esc closes it unless a run is in progress.
 *
 * @since 1.0.0
 *
 * @param {KeyboardEvent} event Key event.
 * @returns {void}
 */
function onKeydown(event) {
    if (event.key === 'Escape') {
        event.stopPropagation()
        if (!running.value) requestClose()
        return
    }
    if (event.key !== 'Tab' || !dialog.value) return
    const focusable = Array.from(dialog.value.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'))
    if (focusable.length === 0) return
    const first = focusable[0]
    const last = focusable[focusable.length - 1]
    const outside = !dialog.value.contains(document.activeElement)
    if (outside || (event.shiftKey && (document.activeElement === first || document.activeElement === dialog.value || document.activeElement === heading.value))) {
        event.preventDefault()
        if (outside && !event.shiftKey) first.focus()
        else last.focus()
    } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault()
        first.focus()
    }
}

onBeforeUnmount(() => document.removeEventListener('keydown', onStrayKeydown))

/**
 * Handle a key pressed while focus is on the page body, for example after the focused control was removed.
 *
 * @since 1.0.0
 *
 * @param {KeyboardEvent} event Key event.
 * @returns {void}
 */
function onStrayKeydown(event) {
    if (event.target === document.body && ['Escape', 'Tab'].includes(event.key)) onKeydown(event)
}

/**
 * Close the wizard, asking first when closing would leave work it made.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function requestClose() {
    const state = wizard.value
    // A link being written into the saved post must reach the editor before the wizard lets go.
    if (linksBusy.value) return
    if (state && state.step !== 'summary' && hasProgress(state)
        && !window.confirm(__( 'Close the article wizard? Until you leave this page, opening the wizard again on this post picks up where you stopped.', 'statute-seo' ))) {
        return
    }
    close()
}

/**
 * Close the wizard. A run in progress stops; what was written stays in the post.
 *
 * A wizard closed before the summary is kept, so opening it again on the
 * same post resumes it.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function close() {
    const state = wizard.value
    if (controller.value) controller.value.stop()
    paused = state && state.step !== 'summary' && hasProgress(state) ? { postId: launcher.post.postId, wizard: state, controller: controller.value } : null
    document.removeEventListener('keydown', onStrayKeydown)
    closeArticleWizard()
    wizard.value = null
    controller.value = null
    if (opener && typeof opener.focus === 'function') opener.focus()
    opener = null
}
</script>
