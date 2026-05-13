<template>
    <div class="dtab">

        <!-- SERP preview hero card -->
        <section class="dcard dcard--lg">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Search preview', 'seo-maestro' ) }}</div>
                    <h2 class="dh2">{{ __( 'How this page appears on Google', 'seo-maestro' ) }}</h2>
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
                    <div class="eyebrow">{{ __( 'Title tag', 'seo-maestro' ) }}</div>
                    <h2 class="dh2">{{ __( 'SEO title', 'seo-maestro' ) }}</h2>
                </div>
                <div :class="['counter', `counter--${titleState}`]">
                    <span class="mono">{{ titleLen }}</span>
                    <small>/ {{ titleMax }}</small>
                </div>
            </div>
            <input
                class="input"
                type="text"
                :value="store.fields._seo_maestro_title"
                :placeholder="store.objectLabel"
                @input="store.update('_seo_maestro_title', $event.target.value)"
            />
            <Bar :value="titleBarValue" :tone="titleTone" />
            <div class="hint">
                {{ __( 'Use the focus keyword early. Aim for 40–60 characters.', 'seo-maestro' ) }}
            </div>
        </section>

        <!-- Meta description -->
        <section class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Meta description', 'seo-maestro' ) }}</div>
                    <h2 class="dh2">{{ __( 'Snippet copy', 'seo-maestro' ) }}</h2>
                </div>
                <div :class="['counter', `counter--${descState}`]">
                    <span class="mono">{{ descLen }}</span>
                    <small>/ {{ descMax }}</small>
                </div>
            </div>
            <textarea
                class="input"
                rows="3"
                :value="store.fields._seo_maestro_meta_description"
                @input="store.update('_seo_maestro_meta_description', $event.target.value)"
            />
            <Bar :value="descBarValue" :tone="descTone" />
        </section>

        <!-- Focus keywords -->
        <section class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Focus keywords', 'seo-maestro' ) }}</div>
                    <h2 class="dh2">{{ __( 'What this page should rank for', 'seo-maestro' ) }}</h2>
                </div>
                <span class="mono dim">{{ keywords.length }} / 5</span>
            </div>

            <div class="kw-input">
                <Tag
                    v-for="(kw, i) in keywords"
                    :key="i"
                    :removable="true"
                    @remove="removeKeyword(i)"
                >{{ kw }}</Tag>
                <input
                    v-if="keywords.length < 5"
                    class="kw-input__field"
                    type="text"
                    :placeholder="__( 'Add keyword + Enter…', 'seo-maestro' )"
                    @keydown="onKeywordKeydown"
                />
            </div>

            <div v-if="keywords.length > 0" class="kw-stats">
                <div
                    v-for="(kw, i) in keywords"
                    :key="i"
                    class="kw-stat"
                >
                    <span class="kw-stat__name">{{ kw }}</span>
                    <span :class="['kw-stat__sig', inTitle(kw) && 'is-on']">
                        <Icon :name="inTitle(kw) ? 'check' : 'x'" :size="10" />
                        {{ __( 'Title', 'seo-maestro' ) }}
                    </span>
                    <span :class="['kw-stat__sig', inDesc(kw) && 'is-on']">
                        <Icon :name="inDesc(kw) ? 'check' : 'x'" :size="10" />
                        {{ __( 'Description', 'seo-maestro' ) }}
                    </span>
                    <span class="kw-stat__sig is-on">
                        <Icon name="check" :size="10" />
                        {{ __( 'Body', 'seo-maestro' ) }}
                    </span>
                </div>
            </div>
        </section>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { __ } from '@wordpress/i18n'
import { useDrawerStore } from '../store'
import Bar  from '@/js/components/ui/Bar.vue'
import Icon from '@/js/components/ui/Icon.vue'
import Tag  from '@/js/components/ui/Tag.vue'

const store  = useDrawerStore()
const config = window.seoMaestroDrawer || {}

const titleMax = config.titleMax || 60
const descMax  = config.descriptionMax || 160

const titleLen = computed(() => (store.fields._seo_maestro_title || '').length)
const descLen  = computed(() => (store.fields._seo_maestro_meta_description || '').length)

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

const previewTitle = computed(
    () => store.fields._seo_maestro_title || store.objectLabel || __( '(no title)', 'seo-maestro' ),
)
const previewDesc = computed(
    () => store.fields._seo_maestro_meta_description || __( 'No meta description set.', 'seo-maestro' ),
)
const previewUrl = computed(() => store.objectUrl || config.homeUrl || '')

const keywords = computed(() => {
    const v = store.fields._seo_maestro_focus_keywords
    if (Array.isArray(v)) return v
    if (typeof v === 'string' && v) return v.split(',').map((s) => s.trim()).filter(Boolean)
    return []
})

function inTitle(kw) {
    return (store.fields._seo_maestro_title || '').toLowerCase().includes(kw.toLowerCase())
}

function inDesc(kw) {
    return (store.fields._seo_maestro_meta_description || '').toLowerCase().includes(kw.toLowerCase())
}

function removeKeyword(index) {
    const updated = keywords.value.filter((_, i) => i !== index)
    store.update('_seo_maestro_focus_keywords', updated)
}

function onKeywordKeydown(e) {
    if (e.key !== 'Enter') return
    const val = e.target.value.trim()
    if (!val || keywords.value.length >= 5) return
    store.update('_seo_maestro_focus_keywords', [...keywords.value, val])
    e.target.value = ''
}
</script>
