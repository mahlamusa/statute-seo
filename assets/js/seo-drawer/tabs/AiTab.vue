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
                <button
                    type="button"
                    class="btn btn--accent"
                    :disabled="optimize.busy || optimize.polling || !postId"
                    :aria-busy="optimize.polling ? 'true' : 'false'"
                    @click="onOptimize"
                >
                    <Icon v-if="optimize.polling" name="refresh" :size="12" class="is-spinning" />
                    <Icon v-else name="wand" :size="12" />
                    {{ optimize.polling ? __( 'Optimizing…', 'statute-seo' ) : __( 'Optimize with AI', 'statute-seo' ) }}
                </button>
                <button
                    v-if="optimize.canRevert"
                    type="button"
                    class="btn"
                    :disabled="optimize.busy || optimize.polling || !postId"
                    @click="onRevert"
                >
                    <Icon :name="optimize.busy ? 'refresh' : 'arrow-right'" :size="12" />
                    {{ __( 'Revert last optimization', 'statute-seo' ) }}
                </button>
            </div>
            <div v-if="optimize.message && !optimize.polling" class="dim" role="status" style="font-size: 12px; margin-top: 8px;">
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

        <!-- Content AI tools: only with the Content AI module, like their REST routes. -->
        <template v-if="contentAiEnabled">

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
                <button
                    type="button"
                    class="btn btn--accent"
                    :disabled="meta.busy || !postId"
                    @click="onGenerateMeta"
                >
                    <Icon :name="meta.busy ? 'refresh' : 'bolt'" :size="12" />
                    {{ meta.busy ? __( 'Generating…', 'statute-seo' ) : __( 'Generate meta', 'statute-seo' ) }}
                </button>
                <DotPill v-if="meta.queued" tone="neutral">
                    <Icon name="refresh" :size="10" />
                    {{ __( 'Queued — re-click in a few seconds', 'statute-seo' ) }}
                </DotPill>
                <DotPill v-else-if="meta.cached" tone="green">
                    <Icon name="check" :size="10" />
                    {{ __( 'Cached', 'statute-seo' ) }}
                </DotPill>
            </div>
            <div v-if="meta.error" class="dim" style="font-size: 12px; margin-top: 8px; color: var(--red);">
                {{ meta.error }}
            </div>

            <div v-if="meta.data" style="margin-top: 14px;">
                <Field :label="__( 'Suggested titles', 'statute-seo' )">
                    <ul class="ai-list">
                        <li
                            v-for="(title, i) in meta.data.titles"
                            :key="`t-${i}`"
                            class="ai-list__row"
                        >
                            <span class="ai-list__text">{{ title }}</span>
                            <button type="button" class="btn btn--sm" @click="applyTitle(title)">
                                <Icon name="check" :size="11" />
                                {{ __( 'Apply', 'statute-seo' ) }}
                            </button>
                        </li>
                    </ul>
                </Field>

                <Field :label="__( 'Suggested descriptions', 'statute-seo' )">
                    <ul class="ai-list">
                        <li
                            v-for="(desc, i) in meta.data.descriptions"
                            :key="`d-${i}`"
                            class="ai-list__row"
                        >
                            <span class="ai-list__text">{{ desc }}</span>
                            <button type="button" class="btn btn--sm" @click="applyDescription(desc)">
                                <Icon name="check" :size="11" />
                                {{ __( 'Apply', 'statute-seo' ) }}
                            </button>
                        </li>
                    </ul>
                </Field>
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
                <button
                    type="button"
                    class="btn btn--accent"
                    :disabled="keywords.busy || !postId"
                    @click="onSuggestKeywords"
                >
                    <Icon :name="keywords.busy ? 'refresh' : 'bolt'" :size="12" />
                    {{ keywords.busy ? __( 'Suggesting…', 'statute-seo' ) : __( 'Suggest keywords', 'statute-seo' ) }}
                </button>
                <DotPill v-if="keywords.queued" tone="neutral">
                    <Icon name="refresh" :size="10" />
                    {{ __( 'Queued — re-click in a few seconds', 'statute-seo' ) }}
                </DotPill>
                <DotPill v-else-if="keywords.cached" tone="green">
                    <Icon name="check" :size="10" />
                    {{ __( 'Cached', 'statute-seo' ) }}
                </DotPill>
            </div>
            <div v-if="keywords.error" class="dim" style="font-size: 12px; margin-top: 8px; color: var(--red);">
                {{ keywords.error }}
            </div>

            <div v-if="keywords.data" style="margin-top: 14px;">
                <Field
                    v-if="keywords.data.related_keywords && keywords.data.related_keywords.length"
                    :label="__( 'Related', 'statute-seo' )"
                >
                    <div class="row" style="flex-wrap: wrap; gap: 6px;">
                        <button
                            v-for="(kw, i) in keywords.data.related_keywords"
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
                    v-if="keywords.data.lsi_keywords && keywords.data.lsi_keywords.length"
                    :label="__( 'LSI', 'statute-seo' )"
                >
                    <div class="row" style="flex-wrap: wrap; gap: 6px;">
                        <button
                            v-for="(kw, i) in keywords.data.lsi_keywords"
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
                    v-if="keywords.data.questions && keywords.data.questions.length"
                    :label="__( 'Questions', 'statute-seo' )"
                >
                    <ul class="ai-list">
                        <li
                            v-for="(q, i) in keywords.data.questions"
                            :key="`q-${i}`"
                            class="ai-list__row"
                        >
                            <span class="ai-list__text">{{ q }}</span>
                        </li>
                    </ul>
                </Field>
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
                <ScoreChip v-if="readability.data && readability.data.score !== null" :score="readability.data.score" />
            </div>
            <div class="row" style="gap: 8px; flex-wrap: wrap;">
                <button
                    type="button"
                    class="btn btn--accent"
                    :disabled="readability.busy || !postId"
                    @click="onAnalyzeReadability"
                >
                    <Icon :name="readability.busy ? 'refresh' : 'bolt'" :size="12" />
                    {{ readability.busy ? __( 'Analyzing…', 'statute-seo' ) : __( 'Analyze readability', 'statute-seo' ) }}
                </button>
                <DotPill v-if="readability.queued" tone="neutral">
                    <Icon name="refresh" :size="10" />
                    {{ __( 'Queued — re-click in a few seconds', 'statute-seo' ) }}
                </DotPill>
                <DotPill v-else-if="readability.cached" tone="green">
                    <Icon name="check" :size="10" />
                    {{ __( 'Cached', 'statute-seo' ) }}
                </DotPill>
            </div>
            <div v-if="readability.error" class="dim" style="font-size: 12px; margin-top: 8px; color: var(--red);">
                {{ readability.error }}
            </div>

            <div v-if="readability.data" style="margin-top: 14px;">
                <p v-if="readability.data.summary" class="dim" style="font-size: 13px; line-height: 1.5;">
                    {{ readability.data.summary }}
                </p>

                <ul v-if="readability.data.paragraphs && readability.data.paragraphs.length" class="ai-log" style="margin-top: 10px;">
                    <li
                        v-for="(p, i) in readability.data.paragraphs"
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
        </section>

        </template>

    </div>
</template>

<script setup>
import { computed, onUnmounted, reactive, watch } from 'vue'
import { __ } from '@wordpress/i18n'
import { useDrawerStore } from '../store'
import { generateMeta, suggestKeywords, analyzeReadability, optimizePost, revertOptimization, fetchOptimizeStatus } from '../api'
import { openOptimizeScope } from '../optimize/useOptimizeScope'
import DotPill   from '@/js/components/ui/DotPill.vue'
import Field     from '@/js/components/ui/Field.vue'
import Icon      from '@/js/components/ui/Icon.vue'
import Tag       from '@/js/components/ui/Tag.vue'
import ScoreChip from '@/js/components/ui/ScoreChip.vue'

const store = useDrawerStore()
const contentAiEnabled = Boolean(window.statuteSeoDrawer && window.statuteSeoDrawer.modules && window.statuteSeoDrawer.modules.contentAi)
const postId = computed(() => store.activeObject?.id || 0)

const meta        = reactive({ busy: false, error: '', queued: false, cached: false, data: null })
const keywords    = reactive({ busy: false, error: '', queued: false, cached: false, data: null })
const readability = reactive({ busy: false, error: '', queued: false, cached: false, data: null })
const optimize    = reactive({ busy: false, error: '', message: '', reload: false, polling: false, canRevert: false })

const STATUS_POLL_MS  = 5000
const STATUS_POLL_MAX = 120
let statusTimer = null

const RELOAD_HINT = __( 'Reload this page before you keep editing, otherwise saving the post would overwrite the changes.', 'statute-seo' )

/**
 * Whether this page has an editor open on the given post.
 *
 * The post edit screen holds its own copy of the content, which goes stale
 * when the AI changes the post on the server. Other screens (the posts
 * list) only show the drawer, which refreshes itself.
 *
 * @param {number} id Post ID.
 * @returns {{ blockEditor: boolean, dirty: boolean }|null} Editor state, or null when no editor shows this post.
 */
function editorFor(id) {
    if (window.pagenow !== 'post' && window.pagenow !== 'page' && !document.body.classList.contains('post-php')) {
        return null
    }
    const data = window.wp && window.wp.data
    const editor = data && typeof data.select === 'function' ? data.select('core/editor') : null
    if (editor && typeof editor.getCurrentPostId === 'function' && editor.getCurrentPostId()) {
        if (editor.getCurrentPostId() !== id) return null
        return { blockEditor: true, dirty: Boolean(editor.isEditedPostDirty()) }
    }
    return { blockEditor: false, dirty: true }
}

/**
 * Bring the page up to date after the server changed the post.
 *
 * The drawer refreshes in place. An editor open on the post reloads
 * automatically when it has no unsaved edits; otherwise the user is asked
 * to reload, so their edits are not thrown away silently.
 *
 * @param {number} id      Post ID.
 * @param {string} message Outcome message.
 * @returns {void}
 */
function afterServerChange(id, message) {
    store.refresh()
    refreshCanRevert(id)

    const editor = editorFor(id)
    if (!editor) {
        optimize.message = message
        optimize.reload = false
        return
    }
    if (editor.blockEditor && !editor.dirty) {
        optimize.message = message + ' ' + __( 'Reloading the editor…', 'statute-seo' )
        optimize.reload = false
        window.location.reload()
        return
    }
    optimize.message = message + ' ' + RELOAD_HINT
    optimize.reload = true
}

/**
 * Ask the server whether the post's last optimization can be reverted.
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
        if (id === postId.value) optimize.canRevert = Boolean(status && status.can_revert)
    } catch (err) {
        optimize.canRevert = false
    }
}

watch(postId, (id) => refreshCanRevert(id), { immediate: true })

/**
 * Stop polling the optimize status.
 *
 * @returns {void}
 */
function stopStatusPolling() {
    if (statusTimer) {
        window.clearTimeout(statusTimer)
        statusTimer = null
    }
    optimize.polling = false
}

/**
 * Poll the post's optimize status until the result is applied or fails.
 *
 * @param {number} id       Post ID.
 * @param {number} attempts Polls so far.
 * @returns {void}
 */
function pollStatus(id, attempts = 0) {
    optimize.polling = true
    statusTimer = window.setTimeout(async () => {
        let status = null
        try {
            status = await fetchOptimizeStatus(id)
        } catch (err) {
            status = null
        }
        if (id !== postId.value) {
            stopStatusPolling()
            return
        }
        if (status && status.status === 'completed') {
            stopStatusPolling()
            afterServerChange(id, __( 'The AI changes were applied.', 'statute-seo' ))
            return
        }
        if (status && status.status === 'failed') {
            stopStatusPolling()
            optimize.message = ''
            optimize.error = status.message || __( 'The optimization failed.', 'statute-seo' )
            return
        }
        if (attempts + 1 >= STATUS_POLL_MAX) {
            stopStatusPolling()
            optimize.message = __( 'The optimization is still running. Check back in a few minutes.', 'statute-seo' )
            return
        }
        pollStatus(id, attempts + 1)
    }, STATUS_POLL_MS)
}

/**
 * Open the scope modal and queue a single-post optimize for the chosen groups.
 *
 * Errors are shown inside the modal (it stays open); the outcome is then
 * polled and shown here.
 *
 * @returns {void}
 */
function onOptimize() {
    const id = postId.value
    stopStatusPolling()
    optimize.error = ''
    optimize.message = ''
    optimize.reload = false
    openOptimizeScope({
        postIds: [id],
        onConfirm: async (groups, options) => {
            const result = await optimizePost(id, groups, Boolean(options && options.featuredImage))
            optimize.message = result.queued ? '' : (result.message || '')
            if (result.queued) {
                pollStatus(id)
            }
        },
    })
}

/**
 * Revert the last AI optimize of this post, after the user confirms.
 *
 * @returns {Promise<void>}
 */
async function onRevert() {
    if (!window.confirm(__( 'Revert the last AI optimization? The post content, SEO fields and featured image go back to how they were before it.', 'statute-seo' ))) {
        return
    }
    stopStatusPolling()
    optimize.busy = true
    optimize.error = ''
    optimize.message = ''
    optimize.reload = false
    try {
        const result = await revertOptimization(postId.value)
        optimize.canRevert = false
        afterServerChange(postId.value, result.message || __( 'Optimization reverted.', 'statute-seo' ))
    } catch (err) {
        optimize.error = err.message || __( 'Request failed.', 'statute-seo' )
    } finally {
        optimize.busy = false
    }
}

/**
 * Reload the page so the editor shows the saved content.
 *
 * @returns {void}
 */
function reloadPage() {
    window.location.reload()
}

onUnmounted(stopStatusPolling)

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

async function runSection(section, fn) {
    section.busy   = true
    section.error  = ''
    section.queued = false
    section.cached = false
    try {
        const result = await fn(postId.value)
        if (result.cached) {
            section.cached = true
            section.data   = result.data || null
        } else {
            section.queued = true
        }
    } catch (err) {
        section.error = err.message || __( 'Request failed.', 'statute-seo' )
    } finally {
        section.busy = false
    }
}

function onGenerateMeta() {
    return runSection(meta, generateMeta)
}

function onSuggestKeywords() {
    return runSection(keywords, suggestKeywords)
}

function onAnalyzeReadability() {
    return runSection(readability, analyzeReadability)
}

function applyTitle(title) {
    if (title) store.update('_statute_seo_title', title)
}

function applyDescription(desc) {
    if (desc) store.update('_statute_seo_meta_description', desc)
}

function addFocusKeyword(keyword) {
    if (!keyword) return
    const current = Array.isArray(store.fields._statute_seo_focus_keywords)
        ? store.fields._statute_seo_focus_keywords.slice()
        : []
    if (current.includes(keyword)) return
    if (current.length >= 5) return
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
