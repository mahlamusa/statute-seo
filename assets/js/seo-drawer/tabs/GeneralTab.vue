<template>
    <div class="dtab">

        <!-- SERP preview hero card -->
        <section class="dcard dcard--lg">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Search preview', 'statute-seo' ) }}</div>
                    <h2 class="dh2">{{ __( 'How this page appears on Google', 'statute-seo' ) }}</h2>
                </div>
            </div>
            <div class="serp">
                <div class="serp__url mono">{{ previewUrl }}</div>
                <div class="serp__title">{{ previewTitle }}</div>
                <div class="serp__desc">{{ previewDesc }}</div>
            </div>
        </section>

        <!-- SEO title -->
        <section class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Title tag', 'statute-seo' ) }}</div>
                    <h2 class="dh2">{{ __( 'SEO title', 'statute-seo' ) }}</h2>
                </div>
                <div style="display: flex; align-items: center; gap: 8px;">
                    <!-- Suggestions already fetched: show them again without asking Statute Cloud. -->
                    <button
                        v-if="isPost && canShow('_statute_seo_title')"
                        type="button"
                        class="btn btn--sm"
                        :disabled="ai.state.polling"
                        @click="show('_statute_seo_title')"
                    >
                        {{ __( 'Show AI suggestions', 'statute-seo' ) }}
                    </button>
                    <!-- Generate with AI: suggestions to pick from, never applied silently. -->
                    <AiActionButton
                        v-else-if="isPost"
                        small
                        :label="decks._statute_seo_title.open ? __( 'Regenerate', 'statute-seo' ) : __( 'Generate with AI', 'statute-seo' )"
                        :busy-label="__( 'Generating…', 'statute-seo' )"
                        action="generate_meta"
                        server-checks-credits
                        :run="() => generate('_statute_seo_title')"
                        :loading="generating('_statute_seo_title')"
                        :disabled="ai.state.polling"
                        @error="ai.fail"
                    />
                    <!-- Counter -->
                    <div :class="['counter', `counter--${titleState}`]">
                        <span class="mono">{{ titleLen }}</span>
                        <small>/ {{ titleMax }}</small>
                    </div>
                </div>
            </div>
            <VariableInput
                :model-value="store.fields._statute_seo_title || ''"
                :variables="TEMPLATE_VARIABLES"
                :placeholder="titleTemplate"
                @update:model-value="store.update('_statute_seo_title', $event)"
            />
            <div class="hint">{{ __( 'Type @ to insert a variable, or click the × on a chip to remove it.', 'statute-seo' ) }}</div>
            <div v-if="ai.state.error && aiField === '_statute_seo_title'" class="dim" role="alert" style="font-size: 11px; margin-top: 4px; color: var(--red);">
                {{ ai.state.error }}
            </div>
            <AiSuggestionPicker
                v-if="isPost"
                :suggestions="decks._statute_seo_title.open ? suggestionsFor('_statute_seo_title') : []"
                :can-undo="decks._statute_seo_title.previous !== null"
                @pick="pick('_statute_seo_title', $event)"
                @undo="undo('_statute_seo_title')"
                @close="decks._statute_seo_title.open = false"
            />
            <Bar :value="titleBarValue" :tone="titleTone" />
            <div class="hint">
                {{ titleHint }}
            </div>
        </section>

        <!-- Meta description -->
        <section class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Meta description', 'statute-seo' ) }}</div>
                    <h2 class="dh2">{{ __( 'Snippet copy', 'statute-seo' ) }}</h2>
                </div>
                <div style="display: flex; align-items: center; gap: 8px;">
                    <!-- Suggestions already fetched: show them again without asking Statute Cloud. -->
                    <button
                        v-if="isPost && canShow('_statute_seo_meta_description')"
                        type="button"
                        class="btn btn--sm"
                        :disabled="ai.state.polling"
                        @click="show('_statute_seo_meta_description')"
                    >
                        {{ __( 'Show AI suggestions', 'statute-seo' ) }}
                    </button>
                    <!-- Generate with AI: suggestions to pick from, never applied silently. -->
                    <AiActionButton
                        v-else-if="isPost"
                        small
                        :label="decks._statute_seo_meta_description.open ? __( 'Regenerate', 'statute-seo' ) : __( 'Generate with AI', 'statute-seo' )"
                        :busy-label="__( 'Generating…', 'statute-seo' )"
                        action="generate_meta"
                        server-checks-credits
                        :run="() => generate('_statute_seo_meta_description')"
                        :loading="generating('_statute_seo_meta_description')"
                        :disabled="ai.state.polling"
                        @error="ai.fail"
                    />
                    <!-- Counter -->
                    <div :class="['counter', `counter--${descState}`]">
                        <span class="mono">{{ descLen }}</span>
                        <small>/ {{ descMax }}</small>
                    </div>
                </div>
            </div>
            <VariableInput
                :model-value="store.fields._statute_seo_meta_description || ''"
                :variables="TEMPLATE_VARIABLES"
                :placeholder="descTemplate"
                :single-line="false"
                @update:model-value="store.update('_statute_seo_meta_description', $event)"
            />
            <div class="hint">{{ __( 'Type @ to insert a variable, or click the × on a chip to remove it.', 'statute-seo' ) }}</div>
            <div v-if="ai.state.error && aiField === '_statute_seo_meta_description'" class="dim" role="alert" style="font-size: 11px; margin-top: 4px; color: var(--red);">
                {{ ai.state.error }}
            </div>
            <AiSuggestionPicker
                v-if="isPost"
                :suggestions="decks._statute_seo_meta_description.open ? suggestionsFor('_statute_seo_meta_description') : []"
                :can-undo="decks._statute_seo_meta_description.previous !== null"
                @pick="pick('_statute_seo_meta_description', $event)"
                @undo="undo('_statute_seo_meta_description')"
                @close="decks._statute_seo_meta_description.open = false"
            />
            <Bar :value="descBarValue" :tone="descTone" />
        </section>

        <!-- Focus keywords -->
        <section class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Focus keywords', 'statute-seo' ) }}</div>
                    <h2 class="dh2">{{ __( 'What this page should rank for', 'statute-seo' ) }}</h2>
                </div>
                <span class="mono dim">{{ committedKeywords.length }} / 5</span>
            </div>

            <div class="kw-input">
                <Tag
                    v-for="(kw, i) in committedKeywords"
                    :key="i"
                    :removable="true"
                    @remove="removeKeyword(i)"
                >{{ kw }}</Tag>
                <input
                    v-if="committedKeywords.length < 5"
                    class="kw-input__field"
                    type="text"
                    :placeholder="__( 'Type a keyword and press Enter (or tab away)…', 'statute-seo' )"
                    :value="draftKeyword"
                    @input="onKeywordInput"
                    @keydown="onKeywordKeydown"
                    @blur="onKeywordBlur"
                />
            </div>

            <div v-if="committedKeywords.length > 0" class="kw-stats">
                <div
                    v-for="(kw, i) in committedKeywords"
                    :key="i"
                    class="kw-stat"
                >
                    <span class="kw-stat__name">{{ kw }}</span>
                    <span :class="['kw-stat__sig', inTitle(kw) && 'is-on']">
                        <Icon :name="inTitle(kw) ? 'check' : 'x'" :size="10" />
                        {{ __( 'Title', 'statute-seo' ) }}
                    </span>
                    <span :class="['kw-stat__sig', inDesc(kw) && 'is-on']">
                        <Icon :name="inDesc(kw) ? 'check' : 'x'" :size="10" />
                        {{ __( 'Description', 'statute-seo' ) }}
                    </span>
                    <span v-if="bodyText !== null" :class="['kw-stat__sig', inBody(kw) && 'is-on']">
                        <Icon :name="inBody(kw) ? 'check' : 'x'" :size="10" />
                        {{ __( 'Body', 'statute-seo' ) }}
                    </span>
                </div>
            </div>
        </section>

        <!-- Live audit checklist — updates in real time as fields above change. -->
        <AuditChecklist v-if="isPost" />
    </div>
</template>

<script setup>
import { computed, ref, reactive, watch } from 'vue'
import { __, sprintf } from '@wordpress/i18n'
import { useDrawerStore } from '../store'
import { generateMeta } from '../api'
import { TEMPLATE_VARIABLES } from '../constants'
import { useTemplateResolver, contentAiOverrides, getEditorDraft, snippetText } from '../useTemplateResolver'
import { decodeEntities } from '../../internal-links/api'
import { containsKeyword, htmlToText } from '../keywordSignals'
import { useContentAi } from '../useContentAi'
import AiSuggestionPicker from '../components/AiSuggestionPicker.vue'
import AiActionButton from '@/js/components/ai/AiActionButton.vue'
import AuditChecklist from '../components/AuditChecklist.vue'
import VariableInput from '../components/VariableInput.vue'
import Bar  from '@/js/components/ui/Bar.vue'
import Icon from '@/js/components/ui/Icon.vue'
import Tag  from '@/js/components/ui/Tag.vue'

const postId = computed(() => store.activeObject?.id || 0)

// Response key of the suggestions for each field.
const SUGGESTION_KEYS = {
    _statute_seo_title: 'titles',
    _statute_seo_meta_description: 'descriptions',
}

// One request suggests both titles and descriptions.
const ai = useContentAi('generate-meta', generateMeta)
// Field whose Generate with AI button ran last; its errors show under it.
const aiField = ref('')

// Per field: whether its suggestions are shown, and the value before a pick (null: nothing to undo).
const decks = reactive({
    _statute_seo_title: { open: false, previous: null },
    _statute_seo_meta_description: { open: false, previous: null },
})

/**
 * AI suggestions for a field.
 *
 * @param {string} field Field key.
 * @returns {string[]} Suggestions, empty until a result arrives.
 */
function suggestionsFor(field) {
    const list = ai.state.data && ai.state.data[SUGGESTION_KEYS[field]]
    return Array.isArray(list) ? list : []
}

/**
 * Whether a field's Generate with AI button shows as running.
 *
 * A job picked up again after a tab switch or drawer reopen has no field
 * that started it in this view, and one request answers both fields, so
 * both buttons show it as running.
 *
 * @since 1.0.0
 *
 * @param {string} field Field key.
 * @returns {boolean} True while the field's request runs.
 */
function generating(field) {
    return ai.state.polling && (aiField.value === field || aiField.value === '')
}

/**
 * Whether a field's suggestions are already fetched but hidden.
 *
 * @param {string} field Field key.
 * @returns {boolean} True when they can be shown without a new request.
 */
function canShow(field) {
    return !decks[field].open && suggestionsFor(field).length > 0
}

/**
 * Show suggestions that are already fetched, without asking Statute Cloud.
 *
 * @param {string} field Field key.
 * @returns {void}
 */
function show(field) {
    aiField.value = field
    decks[field].open = true
}

/**
 * Ask Statute Cloud for suggestions for a field.
 *
 * Regenerate (suggestions already shown) asks for fresh ones. Nothing is
 * applied until the user picks a suggestion.
 *
 * @param {string} field Field key.
 * @returns {Promise<Object|null>} The cached or queued response.
 * @throws {Error} When the request fails.
 */
function generate(field) {
    aiField.value = field
    const deck = decks[field]
    const overrides = contentAiOverrides(keywords.value, deck.open)
    deck.open = true
    return ai.run(postId.value, overrides)
}

/**
 * Apply a suggestion, remembering the value it replaces for Undo.
 *
 * @param {string} field Field key.
 * @param {string} value Suggestion.
 * @returns {void}
 */
function pick(field, value) {
    const deck = decks[field]
    if (deck.previous === null) {
        deck.previous = store.fields[field] || ''
    }
    store.update(field, value)
}

/**
 * Put back the value from before the first pick.
 *
 * @param {string} field Field key.
 * @returns {void}
 */
function undo(field) {
    const deck = decks[field]
    if (deck.previous === null) return
    store.update(field, deck.previous)
    deck.previous = null
}

const store  = useDrawerStore()
const config = window.statuteSeoDrawer || {}

// Same bounds as the SEO title length audit check, so the bar and the score agree.
const titleMin = config.titleMin || 50
const titleMax = config.titleMax || 60
/* translators: 1: shortest recommended title length, 2: longest recommended title length. */
const titleHint = sprintf( __( 'Use the focus keyword early. Aim for %1$d–%2$d characters.', 'statute-seo' ), titleMin, titleMax )
const descMax  = config.descriptionMax || 160

const isPost   = computed(() => store.activeObject && store.activeObject.type === 'post')

/**
 * Raw %variable% templates the field falls back to when no per-object value is
 * set. Rendered as chips by VariableInput; this is the placeholder source.
 */
const titleTemplate = computed(() => store.templates?._statute_seo_title || '')
const descTemplate  = computed(() => store.templates?._statute_seo_meta_description || '')

// Resolve %variables% so the counter reflects the rendered length (what search
// engines display), not the raw template length. Shared with the Social tab.
const { resolveTemplate } = useTemplateResolver()

const titleLen = computed(() => resolveTemplate(store.fields._statute_seo_title || titleTemplate.value).length)
const descLen  = computed(() => descText.value.length)

// good = titleMin-titleMax, over = >titleMax, low = <titleMin
const titleState = computed(() => {
    if (titleLen.value > titleMax) return 'over'
    if (titleLen.value >= titleMin) return 'good'
    return 'low'
})

// good = 120-160, over = >160, low = <120
const descState = computed(() => {
    if (descLen.value > descMax) return 'over'
    if (descLen.value >= 120) return 'good'
    return 'low'
})

const TONE_MAP = { good: 'var(--green)', over: 'var(--red)', low: 'var(--gold)' }
const titleTone    = computed(() => TONE_MAP[titleState.value])
const descTone     = computed(() => TONE_MAP[descState.value])
const titleBarValue = computed(() => Math.min(100, (titleLen.value / titleMax) * 100))
const descBarValue  = computed(() => Math.min(100, (descLen.value / descMax) * 100))

/**
 * Resolved global title template (e.g. "Hello World - My Site"). Surfaced
 * by the server alongside the post settings so the drawer can show what the
 * frontend would emit when no per-post SEO title is set.
 */
const defaultTitle = computed(() => store.defaults?._statute_seo_title || '')
const defaultDesc  = computed(() => store.defaults?._statute_seo_meta_description || '')

/**
 * The description the front end prints: the object's own description, or
 * the description template resolved by the server exactly as the front end
 * resolves it, so the preview never shows the whole post body.
 */
const descText = computed(() => {
    const own = store.fields._statute_seo_meta_description
    if (own) return resolveTemplate(own)
    return decodeEntities(defaultDesc.value) || resolveTemplate(descTemplate.value)
})

const previewTitle = computed(() => {
    const raw = store.fields._statute_seo_title || titleTemplate.value || defaultTitle.value || store.objectLabel || ''
    return resolveTemplate( raw ) || __( '(no title)', 'statute-seo' )
})
const previewDesc = computed(() => snippetText(descText.value, descMax) || __( 'No meta description set.', 'statute-seo' ))
const previewUrl = computed(() => store.objectUrl || config.homeUrl || '')

/**
 * Local state for the in-progress keyword the user is typing. The store's
 * `_statute_seo_focus_keywords` is the source of truth for the persistent
 * array; this is purely for "the chip not yet committed". As the user types,
 * we splice the trimmed draft onto the end of the persisted array and call
 * `store.update()` — that flags the field dirty (Save activates) AND fires
 * the debounced audit-preview so the score + checklist update live.
 */
const draftKeyword = ref('')

const keywords = computed(() => {
    const v = store.fields._statute_seo_focus_keywords
    if (Array.isArray(v)) return v
    if (typeof v === 'string' && v) return v.split(',').map((s) => s.trim()).filter(Boolean)
    return []
})

/**
 * Chips shown above the input. When the user is mid-type the trailing entry
 * in `keywords` is the draft — we hide it from the chip list so it doesn't
 * appear duplicated alongside the input.
 */
const committedKeywords = computed(() => {
    const all = keywords.value
    const draft = draftKeyword.value.trim()
    if (draft && all.length > 0 && all[all.length - 1] === draft) {
        return all.slice(0, -1)
    }
    return all
})

function inTitle(kw) {
    return (store.fields._statute_seo_title || '').toLowerCase().includes(kw.toLowerCase())
}

function inDesc(kw) {
    return (store.fields._statute_seo_meta_description || '').toLowerCase().includes(kw.toLowerCase())
}

/**
 * Plain text of the post content in the open editor. Null outside a post
 * editor (posts list, terms, users), where the drawer has no content and the
 * Body flag is hidden. Read again each time the drawer opens on a post,
 * because the drawer covers the editor while it is open.
 *
 * @since 1.0.0
 */
const bodyText = ref(null)
watch(
    () => [store.isOpen, store.activeObject && store.activeObject.id, isPost.value],
    () => {
        const draft = isPost.value ? getEditorDraft() : null
        bodyText.value = draft ? htmlToText(draft.post_content) : null
    },
    { immediate: true },
)

/**
 * Whether a focus keyword appears in the post content.
 *
 * @since 1.0.0
 *
 * @param {string} kw Focus keyword.
 * @returns {boolean} True when the content contains the keyword.
 */
function inBody(kw) {
    return containsKeyword(bodyText.value, kw)
}

function removeKeyword(index) {
    const updated = committedKeywords.value.filter((_, i) => i !== index)
    if (draftKeyword.value.trim()) {
        updated.push(draftKeyword.value.trim())
    }
    store.update('_statute_seo_focus_keywords', updated)
}

/**
 * Splice the current draft onto the committed array and write it back to the
 * store. This is what makes each keystroke flag the field dirty (Save lights
 * up) and trigger the debounced audit-preview.
 */
function syncDraft(newDraft) {
    const trimmed = newDraft.trim()
    const next = [...committedKeywords.value]
    if (trimmed) next.push(trimmed)
    draftKeyword.value = newDraft
    store.update('_statute_seo_focus_keywords', next)
}

function onKeywordInput(e) {
    if (committedKeywords.value.length >= 5) return
    syncDraft(e.target.value)
}

/**
 * Promote the draft to a "permanent" chip. The store already has the value
 * (every keystroke synced it). Promoting is just clearing the input so the
 * next chip can be typed.
 */
function commitDraft() {
    if (!draftKeyword.value.trim()) return
    draftKeyword.value = ''
}

function onKeywordKeydown(e) {
    if (e.key === 'Enter') {
        e.preventDefault()
        commitDraft()
    } else if (e.key === 'Backspace' && '' === e.target.value && committedKeywords.value.length > 0) {
        // Empty input + Backspace → delete the most recent committed chip.
        removeKeyword(committedKeywords.value.length - 1)
    }
}

function onKeywordBlur() {
    commitDraft()
}

/**
 * Forget the previous post's suggestions and undo when another post opens,
 * then pick up the post's latest Generate with AI job.
 *
 * Also runs when the tab opens again, so a job started before a tab switch
 * or drawer reopen keeps showing as running and its result arrives without
 * another click.
 *
 * @since 1.0.0
 *
 * @param {number} id Post ID now shown.
 * @returns {void}
 */
function onPostChange(id) {
    ai.reset()
    aiField.value = ''
    Object.values(decks).forEach((deck) => {
        deck.open = false
        deck.previous = null
    })
    if (id && isPost.value) {
        ai.resume(id)
    }
}

watch(postId, onPostChange, { immediate: true })
</script>

