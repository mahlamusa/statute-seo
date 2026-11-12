<template>
    <div class="dtab">

        <!-- Section 0: Optimize with AI -->
        <section class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'AI optimize', 'statute-seo' ) }}</div>
                    <h2 class="dh2">{{ __( 'Fix failing checks with AI', 'statute-seo' ) }}</h2>
                    <p class="dim" style="margin-top: 6px; font-size: 13px; line-height: 1.5;">
                        {{ __( 'Pick which areas the AI may change. A revision is saved first, so you can revert.', 'statute-seo' ) }}
                    </p>
                </div>
            </div>
            <div class="row" style="gap: 8px; flex-wrap: wrap;">
                <AiActionButton
                    :label="__( 'Optimize with AI', 'statute-seo' )"
                    :busy-label="__( 'Optimizing…', 'statute-seo' )"
                    icon="wand"
                    :run="onOptimize"
                    :loading="optimizeJob.polling.value"
                    :disabled="optimize.reverting || !postId"
                    @error="onOptimizeError"
                />
                <!-- Revert restores a local snapshot: no Statute Cloud call, so no credit cost. -->
                <button
                    v-if="optimize.canRevert"
                    type="button"
                    class="btn"
                    :disabled="optimize.reverting || optimizeJob.polling.value || !postId"
                    :aria-busy="optimize.reverting ? 'true' : 'false'"
                    @click="onRevert"
                >
                    <Icon v-if="optimize.reverting" name="refresh" :size="12" class="is-spinning" />
                    <Icon v-else name="arrow-right" :size="12" />
                    {{ optimize.reverting ? __( 'Reverting…', 'statute-seo' ) : __( 'Revert last AI change', 'statute-seo' ) }}
                </button>
            </div>
            <div v-if="optimize.saveFirst" class="dim" role="status" style="font-size: 12px; margin-top: 8px;">
                {{ optimize.saveFirst === 'manual' ? SAVE_FIRST_MANUAL : SAVE_FIRST }}
            </div>
            <button
                v-if="optimize.saveFirst === 'save'"
                type="button"
                class="btn btn--sm"
                style="margin-top: 8px;"
                :disabled="optimize.saving || store.saving"
                :aria-busy="optimize.saving ? 'true' : 'false'"
                @click="onSaveAndOptimize"
            >
                {{ optimize.saving ? __( 'Saving…', 'statute-seo' ) : __( 'Save and continue', 'statute-seo' ) }}
            </button>
            <div v-if="optimize.message && !optimizeJob.polling.value" class="dim" role="status" style="font-size: 12px; margin-top: 8px;">
                {{ optimize.message }}
            </div>
            <button
                v-if="optimize.reload"
                type="button"
                class="btn btn--sm"
                style="margin-top: 8px;"
                @click="reloadPage"
            >
                {{ __( 'Reload now', 'statute-seo' ) }}
            </button>
            <div v-if="optimize.error" class="dim" role="alert" style="font-size: 12px; margin-top: 8px; color: var(--red);">
                {{ optimize.error }}
            </div>
        </section>

        <!-- Keyword research: a cloud tool; only for users who may spend credits on it. -->
        <section v-if="keywordResearchEnabled" class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Keyword research', 'statute-seo' ) }}</div>
                    <h2 class="dh2">{{ __( 'Find keywords worth targeting', 'statute-seo' ) }}</h2>
                    <p class="dim" style="margin-top: 6px; font-size: 13px; line-height: 1.5;">
                        {{ __( 'Search volume, difficulty and intent for ideas around a seed keyword. Add the best ones to this post with one click, then save.', 'statute-seo' ) }}
                    </p>
                </div>
            </div>
            <KeywordResearchPanel
                :initial-seed="firstFocusKeyword"
                :focus-keywords="focusKeywordList"
                @add="addFocusKeyword"
            />
        </section>

        <!-- Content brief: a cloud tool; only for users who may spend credits on it. -->
        <section v-if="contentBriefEnabled" class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Content brief', 'statute-seo' ) }}</div>
                    <h2 class="dh2">{{ __( 'Plan a post from the search results', 'statute-seo' ) }}</h2>
                    <p class="dim" style="margin-top: 6px; font-size: 13px; line-height: 1.5;">
                        {{ __( 'An outline, questions to answer, a target length and related terms for a keyword, from the pages that rank for it. Turn the brief into a new draft post in one click.', 'statute-seo' ) }}
                    </p>
                </div>
            </div>
            <ContentBriefPanel :initial-keyword="firstFocusKeyword" />
        </section>

        <!-- Section 1: Generate meta -->
        <section class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Content AI', 'statute-seo' ) }}</div>
                    <h2 class="dh2">{{ __( 'Generate meta title and description', 'statute-seo' ) }}</h2>
                    <p class="dim" style="margin-top: 6px; font-size: 13px; line-height: 1.5;">
                        {{ __( 'Ask Statute Cloud for a few candidate SEO titles and meta descriptions. Results are cached against the current content.', 'statute-seo' ) }}
                    </p>
                </div>
            </div>
            <div class="row" style="gap: 8px; flex-wrap: wrap;">
                <AiActionButton
                    :label="meta.state.data ? __( 'Regenerate', 'statute-seo' ) : __( 'Generate meta', 'statute-seo' )"
                    :busy-label="__( 'Generating…', 'statute-seo' )"
                    action="generate_meta"
                    server-checks-credits
                    :run="() => runTool(meta)"
                    :loading="meta.state.polling"
                    :disabled="!postId"
                    @error="meta.fail"
                />
            </div>
            <div v-if="meta.state.error" class="dim" role="alert" style="font-size: 12px; margin-top: 8px; color: var(--red);">
                {{ meta.state.error }}
            </div>

            <div aria-live="polite">
                <div v-if="meta.state.data" style="margin-top: 14px;">
                    <Field :label="__( 'Suggested titles', 'statute-seo' )">
                        <ul class="ai-list">
                            <li
                                v-for="(title, i) in meta.state.data.titles"
                                :key="`t-${i}`"
                                class="ai-list__row"
                            >
                                <span class="ai-list__text">{{ title }}</span>
                                <button type="button" class="btn btn--sm" @click="applyMeta(TITLE_FIELD, title)">
                                    <Icon name="check" :size="11" />
                                    {{ __( 'Apply', 'statute-seo' ) }}
                                </button>
                            </li>
                        </ul>
                        <button v-if="metaUndo[TITLE_FIELD] !== null" type="button" class="btn btn--sm ai-undo" @click="undoMeta(TITLE_FIELD)">
                            <Icon name="refresh" :size="11" />
                            {{ __( 'Undo title', 'statute-seo' ) }}
                        </button>
                    </Field>

                    <Field :label="__( 'Suggested descriptions', 'statute-seo' )">
                        <ul class="ai-list">
                            <li
                                v-for="(desc, i) in meta.state.data.descriptions"
                                :key="`d-${i}`"
                                class="ai-list__row"
                            >
                                <span class="ai-list__text">{{ desc }}</span>
                                <button type="button" class="btn btn--sm" @click="applyMeta(DESCRIPTION_FIELD, desc)">
                                    <Icon name="check" :size="11" />
                                    {{ __( 'Apply', 'statute-seo' ) }}
                                </button>
                            </li>
                        </ul>
                        <button v-if="metaUndo[DESCRIPTION_FIELD] !== null" type="button" class="btn btn--sm ai-undo" @click="undoMeta(DESCRIPTION_FIELD)">
                            <Icon name="refresh" :size="11" />
                            {{ __( 'Undo description', 'statute-seo' ) }}
                        </button>
                    </Field>
                </div>
            </div>
        </section>

        <!-- Section 2: Related keywords -->
        <section class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Keywords', 'statute-seo' ) }}</div>
                    <h2 class="dh2">{{ __( 'Related, LSI, and question keywords', 'statute-seo' ) }}</h2>
                    <p class="dim" style="margin-top: 6px; font-size: 13px; line-height: 1.5;">
                        {{ __( 'Find semantically related terms, LSI keywords, and question-format queries to broaden coverage.', 'statute-seo' ) }}
                    </p>
                </div>
            </div>
            <div class="row" style="gap: 8px; flex-wrap: wrap;">
                <AiActionButton
                    :label="keywords.state.data ? __( 'Regenerate', 'statute-seo' ) : __( 'Suggest keywords', 'statute-seo' )"
                    :busy-label="__( 'Suggesting…', 'statute-seo' )"
                    action="suggest_keywords"
                    server-checks-credits
                    :run="() => runTool(keywords)"
                    :loading="keywords.state.polling"
                    :disabled="!postId"
                    @error="keywords.fail"
                />
            </div>
            <div v-if="keywords.state.error" class="dim" role="alert" style="font-size: 12px; margin-top: 8px; color: var(--red);">
                {{ keywords.state.error }}
            </div>
            <div v-if="keywords.state.data && focusKeywordsFull" class="dim" role="status" style="font-size: 12px; margin-top: 8px;">
                {{ focusKeywordsFullHint }}
            </div>

            <div aria-live="polite">
                <div v-if="keywords.state.data" style="margin-top: 14px;">
                    <Field
                        v-if="keywords.state.data.related_keywords && keywords.state.data.related_keywords.length"
                        :label="__( 'Related', 'statute-seo' )"
                    >
                        <div class="row" style="flex-wrap: wrap; gap: 6px;">
                            <button
                                v-for="(kw, i) in keywords.state.data.related_keywords"
                                :key="`r-${i}`"
                                type="button"
                                class="tag-action"
                                @click="addFocusKeyword(kw)"
                            >
                                <Tag>{{ kw }}</Tag>
                                <Icon name="check" :size="10" />
                            </button>
                        </div>
                    </Field>

                    <Field
                        v-if="keywords.state.data.lsi_keywords && keywords.state.data.lsi_keywords.length"
                        :label="__( 'LSI', 'statute-seo' )"
                    >
                        <div class="row" style="flex-wrap: wrap; gap: 6px;">
                            <button
                                v-for="(kw, i) in keywords.state.data.lsi_keywords"
                                :key="`l-${i}`"
                                type="button"
                                class="tag-action"
                                @click="addFocusKeyword(kw)"
                            >
                                <Tag>{{ kw }}</Tag>
                                <Icon name="check" :size="10" />
                            </button>
                        </div>
                    </Field>

                    <Field
                        v-if="keywords.state.data.questions && keywords.state.data.questions.length"
                        :label="__( 'Questions', 'statute-seo' )"
                    >
                        <ul class="ai-list">
                            <li
                                v-for="(q, i) in keywords.state.data.questions"
                                :key="`q-${i}`"
                                class="ai-list__row"
                            >
                                <span class="ai-list__text">{{ q }}</span>
                            </li>
                        </ul>
                    </Field>
                </div>
            </div>
        </section>

        <!-- Section 3: Readability -->
        <section class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Readability', 'statute-seo' ) }}</div>
                    <h2 class="dh2">{{ __( 'Paragraph-level analysis', 'statute-seo' ) }}</h2>
                    <p class="dim" style="margin-top: 6px; font-size: 13px; line-height: 1.5;">
                        {{ __( 'Spot long sentences, passive voice, and missed keyword placements — with rewrite suggestions where possible.', 'statute-seo' ) }}
                    </p>
                </div>
                <ScoreChip v-if="readability.state.data && readability.state.data.score !== null" :value="readability.state.data.score" />
            </div>
            <div class="row" style="gap: 8px; flex-wrap: wrap;">
                <AiActionButton
                    :label="readability.state.data ? __( 'Analyze again', 'statute-seo' ) : __( 'Analyze readability', 'statute-seo' )"
                    :busy-label="__( 'Analyzing…', 'statute-seo' )"
                    action="analyze_readability"
                    server-checks-credits
                    :run="() => runTool(readability)"
                    :loading="readability.state.polling"
                    :disabled="!postId"
                    @error="readability.fail"
                />
            </div>
            <div v-if="readability.state.error" class="dim" role="alert" style="font-size: 12px; margin-top: 8px; color: var(--red);">
                {{ readability.state.error }}
            </div>

            <div aria-live="polite">
                <div v-if="readability.state.data" style="margin-top: 14px;">
                    <p v-if="readability.state.data.summary" class="dim" style="font-size: 13px; line-height: 1.5;">
                        {{ readability.state.data.summary }}
                    </p>

                    <ul v-if="readability.state.data.paragraphs && readability.state.data.paragraphs.length" class="ai-log" style="margin-top: 10px;">
                        <li
                            v-for="(p, i) in readability.state.data.paragraphs"
                            :key="`p-${i}`"
                            class="ai-log__row"
                            style="flex-direction: column; align-items: stretch; gap: 6px;"
                        >
                            <div class="row" style="justify-content: space-between; gap: 8px;">
                                <DotPill :tone="severityTone(p.severity)">
                                    {{ severityLabel(p.severity) }}
                                </DotPill>
                                <span class="dim" style="font-size: 11.5px;">¶ {{ p.index + 1 }}</span>
                            </div>
                            <div style="font-size: 13px;">{{ p.issue }}</div>
                            <div v-if="p.excerpt" class="dim" style="font-size: 12px; font-style: italic;">
                                “{{ p.excerpt }}”
                            </div>
                            <div v-if="p.suggestion" style="font-size: 12.5px;">
                                <strong>{{ __( 'Try:', 'statute-seo' ) }}</strong> {{ p.suggestion }}
                            </div>
                        </li>
                    </ul>
                </div>
            </div>
        </section>

        <!-- Section 4: FAQ generator -->
        <FaqGenerator :post-id="postId" />

        <!-- Section 5: Google positions of the post's tracked keywords -->
        <PostRankings :post-id="postId" />

    </div>
</template>

<script setup>
/**
 * Statute SEO - Editor drawer AI tab.
 *
 * Optimize with AI (scope picker, live status, revert) and the Content AI
 * tools (meta, keywords, readability). Every action is an AiActionButton, so
 * it shows its cost and opens the Connect or credits dialog when needed, and
 * every result shows up on its own. The Content AI tools can answer from a
 * cached result for free, so Statute Cloud decides whether the balance
 * covers them. An applied title or description can be undone. It ends with
 * the FAQ generator and the Google positions of the post's tracked keywords.
 *
 * @since 1.0.0
 */
import { computed, defineAsyncComponent, onUnmounted, reactive, watch } from 'vue'
import { __, sprintf } from '@wordpress/i18n'
import { useDrawerStore } from '../store'
import { generateMeta, suggestKeywords, analyzeReadability, optimizePost, revertOptimization, fetchOptimizeStatus } from '../api'
import { openOptimizeScope } from '../optimize/useOptimizeScope'
import { useContentAi } from '../useContentAi'
import { contentAiOverrides } from '../useTemplateResolver'
import { handleCloudError } from '@/js/cloud/handleCloudError'
import { refreshCloudContext } from '@/js/cloud/cloudContext'
import AiActionButton from '@/js/components/ai/AiActionButton.vue'
import DotPill   from '@/js/components/ui/DotPill.vue'
import Field     from '@/js/components/ui/Field.vue'
import Icon      from '@/js/components/ui/Icon.vue'
import Tag       from '@/js/components/ui/Tag.vue'
import ScoreChip from '@/js/components/ui/ScoreChip.vue'
import KeywordResearchPanel from '@/js/components/keyword-research/KeywordResearchPanel.vue'
import { keywordResearchAvailable, MAX_FOCUS_KEYWORDS } from '@/js/cloud/keywordResearch'
import FaqGenerator from '../faq/FaqGenerator.vue'
import { contentBriefAvailable } from '@/js/cloud/contentBrief'
import PostRankings from '../rankings/PostRankings.vue'
import { editorReloadAction, saveFirstAction, saveBlockEditorPost } from '../editorReload'
import { completionAction, optimizeWatch, optimizeDoneMessage, RELOAD_HINT } from '../optimizeWatch'

const store = useDrawerStore()
const keywordResearchEnabled = keywordResearchAvailable()
const contentBriefEnabled = contentBriefAvailable()
// Loaded when the section first shows, to keep the drawer bundle small.
const ContentBriefPanel = defineAsyncComponent(() => import('@/js/components/content-brief/ContentBriefPanel.vue'))
const postId = computed(() => store.activeObject?.id || 0)
const focusKeywordList = computed(() => (Array.isArray(store.fields._statute_seo_focus_keywords) ? store.fields._statute_seo_focus_keywords : []))
const firstFocusKeyword = computed(() => String(focusKeywordList.value[0] || ''))
const focusKeywordsFull = computed(() => focusKeywordList.value.length >= MAX_FOCUS_KEYWORDS)
/* translators: %d: most focus keywords a post can have */
const focusKeywordsFullHint = sprintf( __( 'A post can have up to %d focus keywords.', 'statute-seo' ), MAX_FOCUS_KEYWORDS )

const TITLE_FIELD = '_statute_seo_title'
const DESCRIPTION_FIELD = '_statute_seo_meta_description'
// Per field, the value before the first Apply, for Undo (null: nothing to undo).
const metaUndo = reactive({ [TITLE_FIELD]: null, [DESCRIPTION_FIELD]: null })

const meta        = useContentAi('generate-meta', generateMeta)
const keywords    = useContentAi('keywords', suggestKeywords)
const readability = useContentAi('readability', analyzeReadability)
const optimize    = reactive({ reverting: false, error: '', message: '', reload: false, canRevert: false, saveFirst: '', saving: false })
// Shared by the page, so an optimize keeps being watched after this tab unmounts.
const optimizeWatcher = optimizeWatch()
const optimizeJob = optimizeWatcher.job

const SAVE_FIRST  = __( 'Save your changes first; the AI works on the saved post.', 'statute-seo' )
const SAVE_FIRST_MANUAL = __( 'Save your changes first; the AI works on the saved post. Save any SEO field changes here, click Update to save the post, then run Optimize with AI again.', 'statute-seo' )

/**
 * Bring the page up to date after the server changed the post.
 *
 * The drawer refreshes in place, keeping unsaved SEO field edits. An
 * editor open on the post reloads automatically when neither it nor the
 * drawer holds unsaved edits; otherwise the user is asked to reload, so
 * their edits are not thrown away silently. A change that left the post
 * content as it was only shows its message.
 *
 * @since 1.0.0
 *
 * @param {number} id      Post ID.
 * @param {string} message Outcome message.
 * @param {string} action  How to catch up: notice, reload, hint, or an empty string when no editor shows the post.
 * @returns {void}
 */
function afterServerChange(id, message, action) {
    store.refresh()
    refreshCanRevert(id)

    if (!action || action === 'notice') {
        optimize.message = message
        optimize.reload = false
        return
    }
    if (action === 'reload') {
        optimize.message = message + ' ' + __( 'Reloading the editor…', 'statute-seo' )
        optimize.reload = false
        window.location.reload()
        return
    }
    optimize.message = message + ' ' + RELOAD_HINT
    optimize.reload = true
}

/**
 * Ask the server whether the post's last optimization can be reverted, and
 * resume polling an optimization that is still queued.
 *
 * An optimize this page was waiting for that completed after its polling
 * stopped, such as after a timeout, is handled as a live completion.
 *
 * @since 1.0.0
 *
 * @param {number} id Post ID.
 * @returns {Promise<void>}
 */
async function refreshCanRevert(id) {
    if (!id) {
        optimize.canRevert = false
        return
    }
    try {
        const status = await fetchOptimizeStatus(id)
        if (id !== postId.value) return
        optimize.canRevert = Boolean(status && status.can_revert)
        if (optimizeWatcher.catchUp(id, status)) return
        if (status && status.status === 'queued' && !optimizeJob.polling.value) {
            optimizeWatcher.start(id)
        }
    } catch (err) {
        optimize.canRevert = false
    }
}

/**
 * Forget the previous post's results and polling when another post opens,
 * then pick up the jobs of the post now shown.
 *
 * Also runs when the tab opens again, so a job started before a tab switch
 * keeps showing as running and its result arrives without another click.
 *
 * @param {number} id Post ID now shown.
 * @returns {void}
 */
function onPostChange(id) {
    if (optimizeWatcher.postId() !== id) {
        optimizeWatcher.stop()
    }
    optimize.error = ''
    optimize.message = ''
    optimize.reload = false
    optimize.saveFirst = ''
    metaUndo[TITLE_FIELD] = null
    metaUndo[DESCRIPTION_FIELD] = null
    meta.reset()
    keywords.reset()
    readability.reset()
    refreshCanRevert(id)
    if (id) {
        meta.resume(id)
        keywords.resume(id)
        readability.resume(id)
    }
}

onUnmounted(optimizeWatcher.attach((id, status) => {
    afterServerChange(id, optimizeDoneMessage(status), completionAction(id, status, store.dirty))
    refreshCloudContext(true)
}))

watch(postId, onPostChange, { immediate: true })

watch(optimizeJob.status, (status) => {
    if (status === 'failed') {
        optimize.message = ''
        optimize.error = optimizeJob.error.value || __( 'The optimization failed. Try again.', 'statute-seo' )
    } else if (status === 'timeout') {
        optimize.message = __( 'The optimization is still running. Check back in a few minutes.', 'statute-seo' )
    }
})

/**
 * Start a single-post optimize, once the post's edits are saved.
 *
 * The AI works on the saved post, so unsaved block editor or drawer edits
 * show a prompt to save first instead of the scope modal; unsaved classic
 * editor edits ask the user to click Update.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function onOptimize() {
    const id = postId.value
    optimizeWatcher.stop()
    optimize.error = ''
    optimize.message = ''
    optimize.reload = false
    optimize.saveFirst = saveFirstAction(id, store.dirty)
    if (!optimize.saveFirst) {
        openScope(id)
    }
}

/**
 * Save the block editor post and the drawer fields, then open the scope modal.
 *
 * The modal opens only when nothing is left unsaved afterwards, so a failed
 * or refused save keeps the prompt and shows an error instead.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function onSaveAndOptimize() {
    const id = postId.value
    optimize.saving = true
    optimize.error = ''
    try {
        await saveBlockEditorPost(id)
        await store.save()
    } catch (err) {
        // The check below finds what is still unsaved.
    } finally {
        optimize.saving = false
    }
    if (id !== postId.value) return
    optimize.saveFirst = saveFirstAction(id, store.dirty)
    if (optimize.saveFirst) {
        optimize.error = (store.dirty && store.error) || __( 'The changes could not be saved. Save the post, then try again.', 'statute-seo' )
        return
    }
    openScope(id)
}

/**
 * Open the scope modal and queue a single-post optimize for the chosen groups.
 *
 * The modal shows the cost estimate before anything runs. A cloud error
 * (not connected, out of credits, plan) closes the modal and opens the
 * matching dialog; any other error stays inside the modal. A queued job is
 * then polled and its outcome shown here.
 *
 * @since 1.0.0
 *
 * @param {number} id Post to optimize.
 * @returns {void}
 */
function openScope(id) {
    openOptimizeScope({
        postIds: [id],
        onConfirm: async (groups, options) => {
            let result
            try {
                result = await optimizePost(id, groups, Boolean(options && options.featuredImage))
            } catch (err) {
                if (handleCloudError(err)) return
                throw err
            }
            optimize.message = result.queued ? '' : (result.message || '')
            if (result.queued) {
                optimizeWatcher.start(id)
            }
        },
    })
}

/**
 * Revert the last AI optimize of this post, after the user confirms.
 *
 * Restores the local snapshot, so it needs no Statute Cloud connection; a
 * failure shows below the buttons and Revert stays clickable to retry.
 *
 * @returns {Promise<void>}
 */
async function onRevert() {
    if (!window.confirm(__( 'Revert the last AI change? This undoes the last AI optimization: the post content, SEO fields and featured image go back to how they were before it, so internal links inserted since are removed too. To remove only one inserted link, use Undo in the Links tab.', 'statute-seo' ))) {
        return
    }
    const id = postId.value
    optimizeWatcher.stop()
    optimize.reverting = true
    optimize.error = ''
    optimize.message = ''
    optimize.reload = false
    try {
        const result = await revertOptimization(id)
        optimize.canRevert = false
        afterServerChange(id, result.message || __( 'Optimization reverted.', 'statute-seo' ), editorReloadAction(id, store.dirty))
    } catch (err) {
        onOptimizeError(err)
    } finally {
        optimize.reverting = false
    }
}

/**
 * Run a Content AI tool with the editor draft and the drawer's focus keywords.
 *
 * Once a result shows, the button regenerates: it asks for a fresh result
 * instead of the cached one.
 *
 * @param {Object} tool Runner from useContentAi.
 * @returns {Promise<Object|null>} The cached or queued response.
 * @throws {Error} When the request fails.
 */
function runTool(tool) {
    return tool.run(postId.value, contentAiOverrides(focusKeywordList.value, Boolean(tool.state.data)))
}

/**
 * Show an optimize or revert error that no dialog handled.
 *
 * @param {Error} err Error from the request.
 * @returns {void}
 */
function onOptimizeError(err) {
    optimize.error = (err && err.message) || __( 'Request failed. Try again.', 'statute-seo' )
}

/**
 * Reload the page so the editor shows the saved content.
 *
 * @returns {void}
 */
function reloadPage() {
    window.location.reload()
}

function severityTone(severity) {
    if (severity === 'high' || severity === 'error') return 'red'
    if (severity === 'medium' || severity === 'warn') return 'amber'
    return 'neutral'
}

function severityLabel(severity) {
    switch (severity) {
        case 'high':   return __( 'High', 'statute-seo' )
        case 'medium': return __( 'Medium', 'statute-seo' )
        case 'low':    return __( 'Low', 'statute-seo' )
        case 'error':  return __( 'Error', 'statute-seo' )
        case 'warn':   return __( 'Warning', 'statute-seo' )
        default:       return __( 'Info', 'statute-seo' )
    }
}

/**
 * Apply a suggested title or description, remembering the value it replaces for Undo.
 *
 * @since 1.0.0
 *
 * @param {string} field Field key.
 * @param {string} value Suggestion.
 * @returns {void}
 */
function applyMeta(field, value) {
    if (!value) return
    if (metaUndo[field] === null) {
        metaUndo[field] = store.fields[field] || ''
    }
    store.update(field, value)
}

/**
 * Put back the value from before the first Apply.
 *
 * @since 1.0.0
 *
 * @param {string} field Field key.
 * @returns {void}
 */
function undoMeta(field) {
    if (metaUndo[field] === null) return
    store.update(field, metaUndo[field])
    metaUndo[field] = null
}

/**
 * Add a keyword to the post's focus keywords, up to the most a post can have.
 *
 * At the limit nothing is added and the Keywords section says why.
 *
 * @since 1.0.0
 *
 * @param {string} keyword Keyword to add.
 * @returns {void}
 */
function addFocusKeyword(keyword) {
    if (!keyword) return
    const current = Array.isArray(store.fields._statute_seo_focus_keywords)
        ? store.fields._statute_seo_focus_keywords.slice()
        : []
    if (current.includes(keyword)) return
    if (current.length >= MAX_FOCUS_KEYWORDS) return
    current.push(keyword)
    store.update('_statute_seo_focus_keywords', current)
}
</script>

<style scoped>
.ai-list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 6px;
}
.ai-list__row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding: 8px 10px;
    background: var(--bg-soft, #f7f7f8);
    border: 1px solid var(--line, #e4e4e7);
    border-radius: 6px;
    font-size: 13px;
}
.ai-list__text {
    flex: 1;
    line-height: 1.4;
}
.ai-undo {
    margin-top: 6px;
}
.tag-action {
    appearance: none;
    background: transparent;
    border: 0;
    padding: 0;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 4px;
}
</style>
