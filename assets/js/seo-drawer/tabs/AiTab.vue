<template>
    <div class="dtab">

        <!-- Feature / hero card -->
        <section class="dcard dcard--feature">
            <div class="dcard__feature-icon">
                <Icon name="wand" :size="20" />
            </div>
            <div class="dcard__feature-body">
                <div class="eyebrow">{{ __( 'Content AI', 'seo-maestro' ) }}</div>
                <h2 class="dh2">{{ __( 'Write SEO copy from the post', 'seo-maestro' ) }}</h2>
                <p class="dim" style="margin-top: 6px; font-size: 13.5px; line-height: 1.5;">
                    {{ __( "We'll read the post body and suggest a focus keyword, an SEO title, and a meta description that match the page intent.", 'seo-maestro' ) }}
                </p>
            </div>
            <div class="dcard__feature-cta">
                <button
                    type="button"
                    class="btn btn--accent"
                    :disabled="busy || !postId"
                    @click="onGenerate"
                >
                    <Icon :name="busy ? 'refresh' : 'bolt'" :size="12" />
                    {{ busy ? __( 'Generating…', 'seo-maestro' ) : __( 'Generate SEO copy', 'seo-maestro' ) }}
                </button>
                <div v-if="errorMsg" class="dim" style="font-size: 11.5px; margin-top: 8px; color: var(--red);">
                    {{ errorMsg }}
                </div>
            </div>
        </section>

        <!-- Suggestion card — shown when we have a result -->
        <section v-if="hasPreview" class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ suggestionEyebrow }}</div>
                    <h2 class="dh2">{{ __( 'Apply the suggestion?', 'seo-maestro' ) }}</h2>
                </div>
                <DotPill tone="green">
                    <Icon name="check" :size="10" />
                    {{ __( 'Ready', 'seo-maestro' ) }}
                </DotPill>
            </div>
            <Field :label="__( 'Suggested title', 'seo-maestro' )">
                <input
                    class="input"
                    type="text"
                    :value="afterPreview.title"
                    @input="afterPreview.title = $event.target.value"
                />
            </Field>
            <Field :label="__( 'Suggested description', 'seo-maestro' )">
                <textarea
                    class="input"
                    rows="3"
                    :value="afterPreview.meta_description"
                    @input="afterPreview.meta_description = $event.target.value"
                />
            </Field>
            <Field v-if="suggestedKeywords.length > 0" :label="__( 'Suggested keywords', 'seo-maestro' )">
                <div class="row" style="flex-wrap: wrap; gap: 6px;">
                    <Tag v-for="(kw, i) in suggestedKeywords" :key="i">{{ kw }}</Tag>
                </div>
            </Field>
            <div class="row" style="justify-content: flex-end; margin-top: 12px; padding-top: 12px; border-top: 1px solid var(--line);">
                <button type="button" class="btn btn--sm" @click="discardSuggestion">
                    {{ __( 'Discard', 'seo-maestro' ) }}
                </button>
                <button type="button" class="btn btn--sm btn--accent" @click="applySuggestion">
                    <Icon name="check" :size="11" />
                    {{ __( 'Apply to fields', 'seo-maestro' ) }}
                </button>
            </div>
        </section>

        <!-- Recent activity log -->
        <section class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Recent', 'seo-maestro' ) }}</div>
                    <h2 class="dh2">{{ __( 'Activity', 'seo-maestro' ) }}</h2>
                </div>
            </div>
            <div class="ai-log">
                <div
                    v-for="(entry, i) in activityLog"
                    :key="i"
                    class="ai-log__row"
                >
                    <DotPill :tone="entry.tone">{{ entry.when }}</DotPill>
                    <span>{{ entry.what }}</span>
                </div>
            </div>
        </section>
    </div>
</template>

<script setup>
import { computed, reactive, ref } from 'vue'
import { __ } from '@wordpress/i18n'
import { useDrawerStore } from '../store'
import { optimizePost } from '../api'
import DotPill from '@/js/components/ui/DotPill.vue'
import Field   from '@/js/components/ui/Field.vue'
import Icon    from '@/js/components/ui/Icon.vue'
import Tag     from '@/js/components/ui/Tag.vue'

const store = useDrawerStore()

const busy        = ref(false)
const errorMsg    = ref('')
const afterPreview = reactive({ title: '', meta_description: '', keywords: [] })
const hasPreview  = ref(false)

const postId = computed(() => store.activeObject?.id || 0)

const suggestionEyebrow = computed(() => {
    /* translators: time label shown in suggestion card eyebrow, e.g. "Suggestion · 2:30 PM" */
    const time = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
    return `${__( 'Suggestion', 'seo-maestro' )} · ${time}`
})

const suggestedKeywords = computed(() => {
    const kws = afterPreview.keywords
    if (Array.isArray(kws)) return kws
    if (typeof kws === 'string' && kws) return kws.split(',').map((s) => s.trim()).filter(Boolean)
    return []
})

async function onGenerate() {
    busy.value    = true
    errorMsg.value = ''
    hasPreview.value = false
    try {
        const result = await optimizePost(postId.value)
        if (result && result.after) {
            afterPreview.title            = result.after.title || ''
            afterPreview.meta_description = result.after.meta_description || ''
            afterPreview.keywords         = result.after.focus_keywords || []
            hasPreview.value = true
        }
    } catch (err) {
        errorMsg.value = err.message || __( 'Optimization failed.', 'seo-maestro' )
    } finally {
        busy.value = false
    }
}

function applySuggestion() {
    if (afterPreview.title) store.update('_seo_maestro_title', afterPreview.title)
    if (afterPreview.meta_description) store.update('_seo_maestro_meta_description', afterPreview.meta_description)
    if (suggestedKeywords.value.length > 0) {
        store.update('_seo_maestro_focus_keywords', suggestedKeywords.value.slice(0, 5))
    }
    discardSuggestion()
}

function discardSuggestion() {
    hasPreview.value = false
    afterPreview.title = ''
    afterPreview.meta_description = ''
    afterPreview.keywords = []
}

// Placeholder activity log — shown when no live log is available.
const activityLog = [
    { when: __( '2m ago', 'seo-maestro' ),    what: __( 'Generated title + description', 'seo-maestro' ), tone: 'green' },
    { when: __( '1h ago', 'seo-maestro' ),    what: __( 'Suggested 3 focus keywords', 'seo-maestro' ),    tone: 'green' },
    { when: __( 'yesterday', 'seo-maestro' ), what: __( 'Optimised internal links', 'seo-maestro' ),       tone: 'neutral' },
]
</script>

