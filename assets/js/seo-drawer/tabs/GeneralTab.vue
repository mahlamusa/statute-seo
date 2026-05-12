<template>
    <div>
        <div class="sm-preview">
            <div class="sm-preview__url">{{ previewUrl }}</div>
            <div class="sm-preview__title">{{ previewTitle }}</div>
            <div class="sm-preview__desc">{{ previewDesc }}</div>
        </div>

        <div class="sm-field">
            <label class="sm-field__label">{{ t('SEO Title') }}</label>
            <a-input
                :value="store.fields._seo_maestro_title"
                :placeholder="store.objectLabel"
                @update:value="store.update('_seo_maestro_title', $event)"
            />
            <div
                class="sm-field__count"
                :class="{ 'sm-field__count--over': titleLen > titleMax }"
            >
                {{ titleLen }} / {{ titleMax }}
            </div>
        </div>

        <div class="sm-field">
            <label class="sm-field__label">{{ t('Meta Description') }}</label>
            <a-textarea
                :value="store.fields._seo_maestro_meta_description"
                :rows="3"
                @update:value="store.update('_seo_maestro_meta_description', $event)"
            />
            <div
                class="sm-field__count"
                :class="{ 'sm-field__count--over': descLen > descMax }"
            >
                {{ descLen }} / {{ descMax }}
            </div>
        </div>

        <div class="sm-field">
            <label class="sm-field__label">{{ t('Focus Keywords') }}</label>
            <a-select
                mode="tags"
                style="width: 100%"
                :value="keywordsArray"
                :placeholder="t('Add keywords (max 5)')"
                :max-tag-count="5"
                @update:value="onKeywordsChange"
            />
            <div class="sm-field__help">{{ t('Press Enter after each keyword. Max 5.') }}</div>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { useDrawerStore } from '../store'
import { t } from '../i18n'

const store = useDrawerStore()
const config = window.seoMaestroDrawer || {}
const titleMax = config.titleMax || 60
const descMax = config.descriptionMax || 160

const titleLen = computed(() => (store.fields._seo_maestro_title || '').length)
const descLen = computed(() => (store.fields._seo_maestro_meta_description || '').length)

const previewTitle = computed(
    () => store.fields._seo_maestro_title || store.objectLabel || t('(no title)'),
)
const previewDesc = computed(
    () => store.fields._seo_maestro_meta_description || t('(no description)'),
)
const previewUrl = computed(() => store.objectUrl || config.homeUrl || '')

const keywordsArray = computed(() => {
    const v = store.fields._seo_maestro_focus_keywords
    if (Array.isArray(v)) return v
    if (typeof v === 'string' && v) {
        return v.split(',').map((s) => s.trim()).filter(Boolean)
    }
    return []
})

function onKeywordsChange(value) {
    const limited = Array.isArray(value) ? value.slice(0, 5) : []
    store.update('_seo_maestro_focus_keywords', limited)
}
</script>
