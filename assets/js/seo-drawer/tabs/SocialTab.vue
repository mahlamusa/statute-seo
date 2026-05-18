<template>
    <div class="dtab">

        <!-- OG preview hero card with FB/X toggle -->
        <section class="dcard dcard--lg">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Open Graph preview', 'statute-seo' ) }}</div>
                    <h2 class="dh2">{{ previewHeading }}</h2>
                </div>
                <div class="seg">
                    <button
                        type="button"
                        :class="['seg__btn', previewNetwork === 'fb' && 'is-active']"
                        @click="previewNetwork = 'fb'"
                    >{{ __( 'Facebook', 'statute-seo' ) }}</button>
                    <button
                        type="button"
                        :class="['seg__btn', previewNetwork === 'tw' && 'is-active']"
                        @click="previewNetwork = 'tw'"
                    >{{ __( 'X / Twitter', 'statute-seo' ) }}</button>
                </div>
            </div>
            <div class="og">
                <div class="og__img">
                    <img v-if="previewImage" :src="previewImage" alt="" />
                    <template v-else>
                        <Icon name="image" :size="20" />
                        <span>{{ __( 'Drag image or paste URL', 'statute-seo' ) }}</span>
                        <small>{{ __( '1200 × 630 recommended', 'statute-seo' ) }}</small>
                    </template>
                </div>
                <div class="og__body">
                    <div class="og__domain mono">{{ siteDomain }}</div>
                    <div class="og__title">{{ previewTitle }}</div>
                    <div class="og__desc">{{ previewDesc }}</div>
                </div>
            </div>
        </section>

        <!-- Facebook OG fields -->
        <section class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Open Graph', 'statute-seo' ) }}</div>
                    <h2 class="dh2">{{ __( 'Facebook & LinkedIn', 'statute-seo' ) }}</h2>
                </div>
            </div>
            <Field
                :label="__( 'OG title', 'statute-seo' )"
                :hint="__( 'Defaults to SEO title', 'statute-seo' )"
            >
                <input
                    class="input"
                    type="text"
                    :value="store.fields._statute_seo_facebook_title"
                    :placeholder="fallbackTitle"
                    @input="store.update('_statute_seo_facebook_title', $event.target.value)"
                />
            </Field>
            <Field
                :label="__( 'OG description', 'statute-seo' )"
                :hint="__( 'Defaults to meta description', 'statute-seo' )"
            >
                <textarea
                    class="input"
                    rows="2"
                    :value="store.fields._statute_seo_facebook_description"
                    :placeholder="fallbackDesc"
                    @input="store.update('_statute_seo_facebook_description', $event.target.value)"
                />
            </Field>
            <Field
                :label="__( 'OG image URL', 'statute-seo' )"
                :hint="__( '1200 × 630 PNG or JPG', 'statute-seo' )"
            >
                <input
                    class="input"
                    type="url"
                    :value="store.fields._statute_seo_facebook_image"
                    :placeholder="featuredImage || 'https://…'"
                    @input="store.update('_statute_seo_facebook_image', $event.target.value)"
                />
            </Field>
        </section>

        <!-- X (Twitter) fields -->
        <section class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'X (Twitter)', 'statute-seo' ) }}</div>
                    <h2 class="dh2">{{ __( 'Card on X', 'statute-seo' ) }}</h2>
                </div>
            </div>
            <Field :label="__( 'Card type', 'statute-seo' )">
                <div class="seg">
                    <button
                        type="button"
                        :class="['seg__btn', twCard === 'summary' && 'is-active']"
                        @click="twCard = 'summary'"
                    >{{ __( 'Summary', 'statute-seo' ) }}</button>
                    <button
                        type="button"
                        :class="['seg__btn', twCard === 'summary_large_image' && 'is-active']"
                        @click="twCard = 'summary_large_image'"
                    >{{ __( 'Large image', 'statute-seo' ) }}</button>
                </div>
            </Field>
            <Field :label="__( 'Twitter title', 'statute-seo' )">
                <input
                    class="input"
                    type="text"
                    :value="store.fields._statute_seo_twitter_title"
                    :placeholder="fallbackTitle"
                    @input="store.update('_statute_seo_twitter_title', $event.target.value)"
                />
            </Field>
            <Field :label="__( 'Twitter description', 'statute-seo' )">
                <textarea
                    class="input"
                    rows="2"
                    :value="store.fields._statute_seo_twitter_description"
                    :placeholder="fallbackDesc"
                    @input="store.update('_statute_seo_twitter_description', $event.target.value)"
                />
            </Field>
            <Field :label="__( 'Twitter image', 'statute-seo' )">
                <input
                    class="input"
                    type="url"
                    :value="store.fields._statute_seo_twitter_image"
                    :placeholder="featuredImage || 'https://…'"
                    @input="store.update('_statute_seo_twitter_image', $event.target.value)"
                />
            </Field>
        </section>
    </div>
</template>

<script setup>
import { computed, ref } from 'vue'
import { __ } from '@wordpress/i18n'
import { useDrawerStore } from '../store'
import Field from '@/js/components/ui/Field.vue'
import Icon  from '@/js/components/ui/Icon.vue'

const store   = useDrawerStore()
const config  = window.statuteSeoDrawer || {}

const previewNetwork = ref('fb')

// Twitter card type — local only; no store field exists for it.
const twCard = ref('summary_large_image')

const siteDomain = computed(() => {
    const name = config.siteName || ''
    if (name) return name.toUpperCase()
    try {
        return new URL(config.homeUrl || '').hostname.toUpperCase()
    } catch {
        return ''
    }
})

const fallbackTitle = computed(
    () => store.fields._statute_seo_title
        || store.defaults?._statute_seo_title
        || store.objectLabel
        || '',
)
const fallbackDesc = computed(
    () => store.fields._statute_seo_meta_description
        || store.defaults?._statute_seo_meta_description
        || '',
)

const previewTitle = computed(() => {
    if (previewNetwork.value === 'tw') {
        return store.fields._statute_seo_twitter_title || fallbackTitle.value || __( '(no title)', 'statute-seo' )
    }
    return store.fields._statute_seo_facebook_title || fallbackTitle.value || __( '(no title)', 'statute-seo' )
})

const previewDesc = computed(() => {
    if (previewNetwork.value === 'tw') {
        return store.fields._statute_seo_twitter_description || fallbackDesc.value || __( '(no description)', 'statute-seo' )
    }
    return store.fields._statute_seo_facebook_description || fallbackDesc.value || __( '(no description)', 'statute-seo' )
})

const featuredImage = computed(() => store.defaults?.featured_image || '')

const previewImage = computed(() => {
    if (previewNetwork.value === 'tw') return store.fields._statute_seo_twitter_image || featuredImage.value || ''
    return store.fields._statute_seo_facebook_image || featuredImage.value || ''
})

const previewHeading = computed(() => {
    if (previewNetwork.value === 'tw') return __( 'When shared on X (Twitter)', 'statute-seo' )
    return __( 'When shared on Facebook & LinkedIn', 'statute-seo' )
})
</script>
