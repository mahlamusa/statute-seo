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
                <div :class="['counter', `counter--${titleState}`]">
                    <span class="mono">{{ titleLen }}</span>
                    <small>/ {{ titleMax }}</small>
                </div>
            </div>
            <input
                class="input"
                type="text"
                :value="store.fields._statute_seo_title"
                :placeholder="titlePlaceholder"
                @input="store.update('_statute_seo_title', $event.target.value)"
            />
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
                <div :class="['counter', `counter--${descState}`]">
                    <span class="mono">{{ descLen }}</span>
                    <small>/ {{ descMax }}</small>
                </div>
            </div>
            <textarea
                class="input"
                rows="3"
                :value="store.fields._statute_seo_meta_description"
                :placeholder="descPlaceholder"
                @input="store.update('_statute_seo_meta_description', $event.target.value)"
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
import { computed, ref } from 'vue'
import { __ } from '@wordpress/i18n'
import { useDrawerStore } from '../store'
import AuditChecklist from '../components/AuditChecklist.vue'
import Bar  from '@/js/components/ui/Bar.vue'
import Icon from '@/js/components/ui/Icon.vue'
import Tag  from '@/js/components/ui/Tag.vue'

const store  = useDrawerStore()
const config = window.statuteSeoDrawer || {}

const titleMax = config.titleMax || 60
const descMax  = config.descriptionMax || 160

const titleLen = computed(() => (store.fields._statute_seo_title || '').length)
const descLen  = computed(() => (store.fields._statute_seo_meta_description || '').length)
const isPost   = computed(() => store.activeObject && store.activeObject.type === 'post')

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

const titlePlaceholder = computed(() => defaultTitle.value || store.objectLabel || '')
const descPlaceholder  = computed(() => defaultDesc.value || '')

const previewTitle = computed(
    () => store.fields._statute_seo_title
        || defaultTitle.value
        || store.objectLabel
        || __( '(no title)', 'statute-seo' ),
)
const previewDesc = computed(
    () => store.fields._statute_seo_meta_description
        || defaultDesc.value
        || __( 'No meta description set.', 'statute-seo' ),
)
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
