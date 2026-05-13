<template>
    <div class="dtab">

        <!-- OG preview hero card with FB/X toggle -->
        <section class="dcard dcard--lg">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Open Graph preview', 'seo-maestro' ) }}</div>
                    <h2 class="dh2">{{ previewHeading }}</h2>
                </div>
                <div class="seg">
                    <button
                        type="button"
                        :class="['seg__btn', previewNetwork === 'fb' && 'is-active']"
                        @click="previewNetwork = 'fb'"
                    >{{ __( 'Facebook', 'seo-maestro' ) }}</button>
                    <button
                        type="button"
                        :class="['seg__btn', previewNetwork === 'tw' && 'is-active']"
                        @click="previewNetwork = 'tw'"
                    >{{ __( 'X / Twitter', 'seo-maestro' ) }}</button>
                </div>
            </div>
            <div class="og">
                <div class="og__img">
                    <img v-if="previewImage" :src="previewImage" alt="" />
                    <template v-else>
                        <Icon name="image" :size="20" />
                        <span>{{ __( 'Drag image or paste URL', 'seo-maestro' ) }}</span>
                        <small>{{ __( '1200 × 630 recommended', 'seo-maestro' ) }}</small>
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
                    <div class="eyebrow">{{ __( 'Open Graph', 'seo-maestro' ) }}</div>
                    <h2 class="dh2">{{ __( 'Facebook & LinkedIn', 'seo-maestro' ) }}</h2>
                </div>
            </div>
            <Field
                :label="__( 'OG title', 'seo-maestro' )"
                :hint="__( 'Defaults to SEO title', 'seo-maestro' )"
            >
                <input
                    class="input"
                    type="text"
                    :value="store.fields._seo_maestro_facebook_title"
                    :placeholder="fallbackTitle"
                    @input="store.update('_seo_maestro_facebook_title', $event.target.value)"
                />
            </Field>
            <Field
                :label="__( 'OG description', 'seo-maestro' )"
                :hint="__( 'Defaults to meta description', 'seo-maestro' )"
            >
                <textarea
                    class="input"
                    rows="2"
                    :value="store.fields._seo_maestro_facebook_description"
                    :placeholder="fallbackDesc"
                    @input="store.update('_seo_maestro_facebook_description', $event.target.value)"
                />
            </Field>
            <Field
                :label="__( 'OG image URL', 'seo-maestro' )"
                :hint="__( '1200 × 630 PNG or JPG', 'seo-maestro' )"
            >
                <input
                    class="input"
                    type="url"
                    :value="store.fields._seo_maestro_facebook_image"
                    placeholder="https://…"
                    @input="store.update('_seo_maestro_facebook_image', $event.target.value)"
                />
            </Field>
        </section>

        <!-- X (Twitter) fields -->
        <section class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'X (Twitter)', 'seo-maestro' ) }}</div>
                    <h2 class="dh2">{{ __( 'Card on X', 'seo-maestro' ) }}</h2>
                </div>
            </div>
            <Field :label="__( 'Card type', 'seo-maestro' )">
                <div class="seg">
                    <button
                        type="button"
                        :class="['seg__btn', twCard === 'summary' && 'is-active']"
                        @click="twCard = 'summary'"
                    >{{ __( 'Summary', 'seo-maestro' ) }}</button>
                    <button
                        type="button"
                        :class="['seg__btn', twCard === 'summary_large_image' && 'is-active']"
                        @click="twCard = 'summary_large_image'"
                    >{{ __( 'Large image', 'seo-maestro' ) }}</button>
                </div>
            </Field>
            <Field :label="__( 'Twitter title', 'seo-maestro' )">
                <input
                    class="input"
                    type="text"
                    :value="store.fields._seo_maestro_twitter_title"
                    :placeholder="fallbackTitle"
                    @input="store.update('_seo_maestro_twitter_title', $event.target.value)"
                />
            </Field>
            <Field :label="__( 'Twitter description', 'seo-maestro' )">
                <textarea
                    class="input"
                    rows="2"
                    :value="store.fields._seo_maestro_twitter_description"
                    :placeholder="fallbackDesc"
                    @input="store.update('_seo_maestro_twitter_description', $event.target.value)"
                />
            </Field>
            <Field :label="__( 'Twitter image', 'seo-maestro' )">
                <input
                    class="input"
                    type="url"
                    :value="store.fields._seo_maestro_twitter_image"
                    placeholder="https://…"
                    @input="store.update('_seo_maestro_twitter_image', $event.target.value)"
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
const config  = window.seoMaestroDrawer || {}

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
    () => store.fields._seo_maestro_title || store.objectLabel || '',
)
const fallbackDesc = computed(() => store.fields._seo_maestro_meta_description || '')

const previewTitle = computed(() => {
    if (previewNetwork.value === 'tw') {
        return store.fields._seo_maestro_twitter_title || fallbackTitle.value || __( '(no title)', 'seo-maestro' )
    }
    return store.fields._seo_maestro_facebook_title || fallbackTitle.value || __( '(no title)', 'seo-maestro' )
})

const previewDesc = computed(() => {
    if (previewNetwork.value === 'tw') {
        return store.fields._seo_maestro_twitter_description || fallbackDesc.value || __( '(no description)', 'seo-maestro' )
    }
    return store.fields._seo_maestro_facebook_description || fallbackDesc.value || __( '(no description)', 'seo-maestro' )
})

const previewImage = computed(() => {
    if (previewNetwork.value === 'tw') return store.fields._seo_maestro_twitter_image || ''
    return store.fields._seo_maestro_facebook_image || ''
})

const previewHeading = computed(() => {
    if (previewNetwork.value === 'tw') return __( 'When shared on X (Twitter)', 'seo-maestro' )
    return __( 'When shared on Facebook & LinkedIn', 'seo-maestro' )
})
</script>
