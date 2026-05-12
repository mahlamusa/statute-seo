<template>
    <div>
        <h4>{{ t('Facebook') }}</h4>
        <div class="sm-social-card">
            <div
                v-if="fbImage"
                class="sm-social-card__image"
                :style="{ backgroundImage: `url(${fbImage})` }"
            />
            <div v-else class="sm-social-card__image">{{ t('(no image)') }}</div>
            <div class="sm-social-card__text">
                <div class="sm-social-card__site">{{ siteName }}</div>
                <div class="sm-social-card__title">{{ fbDisplayTitle }}</div>
                <div class="sm-social-card__desc">{{ fbDisplayDesc }}</div>
            </div>
        </div>

        <div class="sm-field">
            <label class="sm-field__label">{{ t('OG Title') }}</label>
            <a-input
                :value="store.fields._seo_maestro_facebook_title"
                :placeholder="fallbackTitle"
                @update:value="store.update('_seo_maestro_facebook_title', $event)"
            />
        </div>
        <div class="sm-field">
            <label class="sm-field__label">{{ t('OG Description') }}</label>
            <a-textarea
                :value="store.fields._seo_maestro_facebook_description"
                :rows="2"
                :placeholder="fallbackDesc"
                @update:value="store.update('_seo_maestro_facebook_description', $event)"
            />
        </div>
        <div class="sm-field">
            <label class="sm-field__label">{{ t('OG Image URL') }}</label>
            <a-input
                :value="store.fields._seo_maestro_facebook_image"
                placeholder="https://"
                @update:value="store.update('_seo_maestro_facebook_image', $event)"
            />
        </div>

        <h4>{{ t('Twitter') }}</h4>
        <div class="sm-social-card">
            <div
                v-if="twImage"
                class="sm-social-card__image"
                :style="{ backgroundImage: `url(${twImage})` }"
            />
            <div v-else class="sm-social-card__image">{{ t('(no image)') }}</div>
            <div class="sm-social-card__text">
                <div class="sm-social-card__title">{{ twDisplayTitle }}</div>
                <div class="sm-social-card__desc">{{ twDisplayDesc }}</div>
            </div>
        </div>

        <div class="sm-field">
            <label class="sm-field__label">{{ t('Twitter Title') }}</label>
            <a-input
                :value="store.fields._seo_maestro_twitter_title"
                :placeholder="fallbackTitle"
                @update:value="store.update('_seo_maestro_twitter_title', $event)"
            />
        </div>
        <div class="sm-field">
            <label class="sm-field__label">{{ t('Twitter Description') }}</label>
            <a-textarea
                :value="store.fields._seo_maestro_twitter_description"
                :rows="2"
                :placeholder="fallbackDesc"
                @update:value="store.update('_seo_maestro_twitter_description', $event)"
            />
        </div>
        <div class="sm-field">
            <label class="sm-field__label">{{ t('Twitter Image URL') }}</label>
            <a-input
                :value="store.fields._seo_maestro_twitter_image"
                placeholder="https://"
                @update:value="store.update('_seo_maestro_twitter_image', $event)"
            />
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { useDrawerStore } from '../store'
import { t } from '../i18n'

const store = useDrawerStore()
const config = window.seoMaestroDrawer || {}
const siteName = config.siteName || ''

const fallbackTitle = computed(
    () => store.fields._seo_maestro_title || store.objectLabel || '',
)
const fallbackDesc = computed(() => store.fields._seo_maestro_meta_description || '')

const fbImage = computed(() => store.fields._seo_maestro_facebook_image)
const twImage = computed(() => store.fields._seo_maestro_twitter_image)
const fbDisplayTitle = computed(
    () => store.fields._seo_maestro_facebook_title || fallbackTitle.value || t('(no title)'),
)
const fbDisplayDesc = computed(
    () => store.fields._seo_maestro_facebook_description || fallbackDesc.value || t('(no description)'),
)
const twDisplayTitle = computed(
    () => store.fields._seo_maestro_twitter_title || fallbackTitle.value || t('(no title)'),
)
const twDisplayDesc = computed(
    () => store.fields._seo_maestro_twitter_description || fallbackDesc.value || t('(no description)'),
)
</script>
