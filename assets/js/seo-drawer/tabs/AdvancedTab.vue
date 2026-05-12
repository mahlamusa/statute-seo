<template>
    <div>
        <div class="sm-field">
            <label class="sm-field__label">{{ t('Canonical URL') }}</label>
            <a-input
                :value="store.fields._seo_maestro_canonical_url"
                :placeholder="store.objectUrl || t('Defaults to permalink')"
                :status="canonicalError ? 'error' : ''"
                @update:value="onCanonical"
            />
            <div v-if="canonicalError" class="sm-field__help" style="color: #d4380d">
                {{ canonicalError }}
            </div>
        </div>

        <div class="sm-field">
            <a-checkbox
                :checked="store.fields._seo_maestro_robots_noindex"
                @update:checked="store.update('_seo_maestro_robots_noindex', $event)"
            >
                {{ t('noindex — hide from search engines') }}
            </a-checkbox>
        </div>
        <a-alert
            v-if="store.fields._seo_maestro_robots_noindex"
            :message="t('This page will not appear in search results.')"
            type="warning"
            show-icon
            style="margin-bottom: 12px"
        />

        <div class="sm-field">
            <a-checkbox
                :checked="store.fields._seo_maestro_robots_nofollow"
                @update:checked="store.update('_seo_maestro_robots_nofollow', $event)"
            >
                {{ t('nofollow — don\'t follow links on this page') }}
            </a-checkbox>
        </div>

        <div v-if="isPost" class="sm-field">
            <label class="sm-field__label">{{ t('H1 Tag') }}</label>
            <a-input
                :value="store.fields._seo_maestro_h1_tag"
                :placeholder="t('Override the H1 (optional)')"
                @update:value="store.update('_seo_maestro_h1_tag', $event)"
            />
        </div>

        <div v-if="isPost" class="sm-field">
            <label class="sm-field__label">{{ t('Geo Target') }}</label>
            <a-input
                :value="store.fields._seo_maestro_geo_target"
                :placeholder="t('e.g. United States, California')"
                @update:value="store.update('_seo_maestro_geo_target', $event)"
            />
        </div>

        <div v-if="isPost" class="sm-field">
            <a-checkbox
                :checked="store.fields._seo_maestro_pillar_content"
                @update:checked="store.update('_seo_maestro_pillar_content', $event)"
            >
                {{ t('Mark as pillar content') }}
            </a-checkbox>
        </div>
    </div>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useDrawerStore } from '../store'
import { OBJECT_TYPES } from '../constants'
import { t } from '../i18n'

const store = useDrawerStore()
const canonicalError = ref('')

const isPost = computed(() => store.activeObject?.type === OBJECT_TYPES.POST)

function onCanonical(value) {
    store.update('_seo_maestro_canonical_url', value)
    if (!value) {
        canonicalError.value = ''
        return
    }
    try {
        new URL(value)
        canonicalError.value = ''
    } catch (_) {
        canonicalError.value = t('Please enter a valid URL.')
    }
}
</script>
