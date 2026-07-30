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
                    <!-- Magic Deck Indicator -->
                    <span v-if="decks._statute_seo_title.suggestions.length > 0" class="ai-deck-indicator">
                        <Icon name="check" :size="10" />
                        {{ decks._statute_seo_title.currentIndex + 1 }}/{{ decks._statute_seo_title.suggestions.length }}
                    </span>
                    <!-- Generate with AI button -->
                    <button
                        v-if="isContentAiEnabled"
                        type="button"
                        class="btn-ai-gen"
                        :disabled="decks._statute_seo_title.busy"
                        @click="handleGenerate('_statute_seo_title')"
                    >
                        <Icon :name="decks._statute_seo_title.busy ? 'refresh' : 'bolt'" :size="10" />
                        {{ decks._statute_seo_title.busy ? __( 'Generating…', 'statute-seo' ) : (decks._statute_seo_title.suggestions.length > 0 && decks._statute_seo_title.currentIndex >= decks._statute_seo_title.suggestions.length - 1 ? __( 'Regenerate', 'statute-seo' ) : __( 'Generate with AI', 'statute-seo' )) }}
                    </button>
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
            <div v-if="decks._statute_seo_title.error" class="dim" style="font-size: 11px; margin-top: 4px; color: var(--red);">
                {{ decks._statute_seo_title.error }}
            </div>
            <Bar :value="titleBarValue" :tone="titleTone" />
            <div class="hint">
                {{ __( 'Use the focus keyword early. Aim for 40–60 characters.', 'statute-seo' ) }}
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
                    <!-- Magic Deck Indicator -->
                    <span v-if="decks._statute_seo_meta_description.suggestions.length > 0" class="ai-deck-indicator">
                        <Icon name="check" :size="10" />
                        {{ decks._statute_seo_meta_description.currentIndex + 1 }}/{{ decks._statute_seo_meta_description.suggestions.length }}
                    </span>
                    <!-- Generate with AI button -->
                    <button
                        v-if="isContentAiEnabled"
                        type="button"
                        class="btn-ai-gen"
                        :disabled="decks._statute_seo_meta_description.busy"
                        @click="handleGenerate('_statute_seo_meta_description')"
                    >
                        <Icon :name="decks._statute_seo_meta_description.busy ? 'refresh' : 'bolt'" :size="10" />
                        {{ decks._statute_seo_meta_description.busy ? __( 'Generating…', 'statute-seo' ) : (decks._statute_seo_meta_description.suggestions.length > 0 && decks._statute_seo_meta_description.currentIndex >= decks._statute_seo_meta_description.suggestions.length - 1 ? __( 'Regenerate', 'statute-seo' ) : __( 'Generate with AI', 'statute-seo' )) }}
                    </button>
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
            <div v-if="decks._statute_seo_meta_description.error" class="dim" style="font-size: 11px; margin-top: 4px; color: var(--red);">
                {{ decks._statute_seo_meta_description.error }}
            </div>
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
                    <span class="kw-stat__sig is-on">
                        <Icon name="check" :size="10" />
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
import { computed, ref, reactive } from 'vue'
import { __ } from '@wordpress/i18n'
import { useDrawerStore } from '../store'
import { generateMeta } from '../api'
import { TEMPLATE_VARIABLES } from '../constants'
import { useTemplateResolver, getGutenbergDraft } from '../useTemplateResolver'
import AuditChecklist from '../components/AuditChecklist.vue'
import VariableInput from '../components/VariableInput.vue'
import Bar  from '@/js/components/ui/Bar.vue'
import Icon from '@/js/components/ui/Icon.vue'
import Tag  from '@/js/components/ui/Tag.vue'

const enabledModules = (window.statuteSeoDrawer && window.statuteSeoDrawer.modules) || {}
const isContentAiEnabled = computed(() => isPost.value && !!enabledModules['contentAi'])
const postId = computed(() => store.activeObject?.id || 0)

const decks = reactive({
    _statute_seo_title: {
        suggestions: [],
        currentIndex: -1,
        busy: false,
        error: '',
    },
    _statute_seo_meta_description: {
        suggestions: [],
        currentIndex: -1,
        busy: false,
        error: '',
    }
})

async function handleGenerate(field) {
    const deck = decks[field]
    const isTitle = field === '_statute_seo_title'
    
    const draft = getGutenbergDraft()
    const focusKws = keywords.value.join(', ')
    
    const overrides = {
        post_title: draft.post_title,
        post_content: draft.post_content,
        post_slug: draft.post_slug,
        focus_keywords: focusKws,
    }

    // Check if we need to call the API
    const needsApiCall = deck.suggestions.length === 0 || deck.currentIndex >= deck.suggestions.length - 1
    
    if (needsApiCall) {
        deck.busy = true
        deck.error = ''
        try {
            const useForce = deck.suggestions.length > 0 // Force if we are regenerating/cycling again
            if (useForce) {
                overrides.force = true
            }
            
            const result = await generateMeta(postId.value, overrides)
            
            // Populating both if they are empty, otherwise update the specific one or both
            if (result && result.data) {
                decks._statute_seo_title.suggestions = result.data.titles || []
                decks._statute_seo_meta_description.suggestions = result.data.descriptions || []
                
                decks._statute_seo_title.currentIndex = 0
                decks._statute_seo_meta_description.currentIndex = 0
                
                // Apply the first suggestion to the active field
                const currentSuggestions = isTitle ? result.data.titles : result.data.descriptions
                if (currentSuggestions && currentSuggestions.length > 0) {
                    store.update(field, currentSuggestions[0])
                }
            } else if (result && result.queued) {
                deck.error = __( 'Generation queued. Please try again in a few seconds.', 'statute-seo' )
            }
        } catch (err) {
            deck.error = err.message || __( 'Failed to generate.', 'statute-seo' )
        } finally {
            deck.busy = false
        }
    } else {
        // We have remaining suggestions in the pool, just cycle to the next one!
        deck.currentIndex++
        const nextVal = deck.suggestions[deck.currentIndex]
        if (nextVal) {
            store.update(field, nextVal)
        }
    }
}

const store  = useDrawerStore()
const config = window.statuteSeoDrawer || {}

const titleMax = config.titleMax || 60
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
const descLen  = computed(() => resolveTemplate(store.fields._statute_seo_meta_description || descTemplate.value).length)

// good = 40-60, over = >60, low = <40
const titleState = computed(() => {
    if (titleLen.value > titleMax) return 'over'
    if (titleLen.value >= 40) return 'good'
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

const previewTitle = computed(() => {
    const raw = store.fields._statute_seo_title || titleTemplate.value || defaultTitle.value || store.objectLabel || ''
    return resolveTemplate( raw ) || __( '(no title)', 'statute-seo' )
})
const previewDesc = computed(() => {
    const raw = store.fields._statute_seo_meta_description || descTemplate.value || defaultDesc.value || ''
    return resolveTemplate( raw ) || __( 'No meta description set.', 'statute-seo' )
})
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
</script>

<style scoped>
.btn-ai-gen {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 5px 10px;
    font-size: 13.5px;
    font-weight: 600;
    color: var(--gold);
    background: var(--accent);
    border: 1px solid var(--accent);
    border-radius: var(--radius-sm);
    cursor: pointer;
    transition: all 0.2s ease;
    box-shadow: var(--shadow-sm);
    line-height: 1.4;
}
.btn-ai-gen:hover:not(:disabled) {
    transform: translateY(-1px);
    filter: brightness(1.12);
    box-shadow: var(--shadow);
}
.btn-ai-gen:disabled {
    opacity: 0.45;
    cursor: not-allowed;
    box-shadow: none;
}
.ai-deck-indicator {
    font-size: 13.5px;
    font-weight: 600;
    color: var(--accent);
    background: var(--gold-soft);
    border: 1px solid var(--line-2);
    padding: 5px 10px;
    border-radius: var(--radius-sm);
    display: inline-flex;
    align-items: center;
    gap: 2px;
    line-height: 1.4;
}
</style>
