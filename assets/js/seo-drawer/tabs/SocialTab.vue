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
                        <span>{{ __( 'No image set', 'statute-seo' ) }}</span>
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

        <OgImageGenerator v-if="store.activeObject && store.activeObject.type === 'post'" />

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
                <VariableInput
                    :model-value="store.fields._statute_seo_facebook_title || ''"
                    :variables="TEMPLATE_VARIABLES"
                    :placeholder="socialTitleTemplate"
                    @update:model-value="store.update('_statute_seo_facebook_title', $event)"
                />
                <div class="hint">{{ __( 'Type @ to insert a variable, or click the × on a chip to remove it.', 'statute-seo' ) }}</div>
            </Field>
            <Field
                :label="__( 'OG description', 'statute-seo' )"
                :hint="__( 'Defaults to meta description', 'statute-seo' )"
            >
                <VariableInput
                    :model-value="store.fields._statute_seo_facebook_description || ''"
                    :variables="TEMPLATE_VARIABLES"
                    :placeholder="socialDescTemplate"
                    :single-line="false"
                    @update:model-value="store.update('_statute_seo_facebook_description', $event)"
                />
                <div class="hint">{{ __( 'Type @ to insert a variable, or click the × on a chip to remove it.', 'statute-seo' ) }}</div>
            </Field>
            <Field
                :label="__( 'OG image', 'statute-seo' )"
                :hint="__( 'Click to choose/upload, drop a file, or paste a URL. 1200 × 630 PNG or JPG.', 'statute-seo' )"
            >
                <ImagePicker
                    :url="store.fields._statute_seo_facebook_image || ''"
                    :attachment-id="store.fields._statute_seo_facebook_image_id || ''"
                    :placeholder="featuredImage"
                    @update:url="store.update('_statute_seo_facebook_image', $event)"
                    @update:attachment-id="store.update('_statute_seo_facebook_image_id', $event)"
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
            <Field
                v-if="isPost"
                :label="__( 'Card type', 'statute-seo' )"
                :hint="__( 'Defaults to the card type in Titles & Meta settings', 'statute-seo' )"
            >
                <div class="seg">
                    <button
                        type="button"
                        :class="['seg__btn', twCard === 'summary' && 'is-active']"
                        @click="store.update('_statute_seo_twitter_card_type', 'summary')"
                    >{{ __( 'Summary', 'statute-seo' ) }}</button>
                    <button
                        type="button"
                        :class="['seg__btn', twCard === 'summary_large_image' && 'is-active']"
                        @click="store.update('_statute_seo_twitter_card_type', 'summary_large_image')"
                    >{{ __( 'Large image', 'statute-seo' ) }}</button>
                </div>
            </Field>
            <Field :label="__( 'Twitter title', 'statute-seo' )">
                <VariableInput
                    :model-value="store.fields._statute_seo_twitter_title || ''"
                    :variables="TEMPLATE_VARIABLES"
                    :placeholder="socialTitleTemplate"
                    @update:model-value="store.update('_statute_seo_twitter_title', $event)"
                />
                <div class="hint">{{ __( 'Type @ to insert a variable, or click the × on a chip to remove it.', 'statute-seo' ) }}</div>
            </Field>
            <Field :label="__( 'Twitter description', 'statute-seo' )">
                <VariableInput
                    :model-value="store.fields._statute_seo_twitter_description || ''"
                    :variables="TEMPLATE_VARIABLES"
                    :placeholder="socialDescTemplate"
                    :single-line="false"
                    @update:model-value="store.update('_statute_seo_twitter_description', $event)"
                />
                <div class="hint">{{ __( 'Type @ to insert a variable, or click the × on a chip to remove it.', 'statute-seo' ) }}</div>
            </Field>
            <Field
                :label="__( 'Twitter image', 'statute-seo' )"
                :hint="__( 'Click to choose/upload, drop a file, or paste a URL. Falls back to the OG image.', 'statute-seo' )"
            >
                <ImagePicker
                    :url="store.fields._statute_seo_twitter_image || ''"
                    :attachment-id="store.fields._statute_seo_twitter_image_id || ''"
                    :placeholder="store.fields._statute_seo_facebook_image || featuredImage"
                    @update:url="store.update('_statute_seo_twitter_image', $event)"
                    @update:attachment-id="store.update('_statute_seo_twitter_image_id', $event)"
                />
            </Field>
        </section>
    </div>
</template>

<script setup>
import { computed, ref } from 'vue'
import { __ } from '@wordpress/i18n'
import { useDrawerStore } from '../store'
import { TEMPLATE_VARIABLES } from '../constants'
import { useTemplateResolver } from '../useTemplateResolver'
import VariableInput from '../components/VariableInput.vue'
import ImagePicker from '../components/ImagePicker.vue'
import OgImageGenerator from '@/js/og-image/OgImageGenerator.vue'
import Field from '@/js/components/ui/Field.vue'
import Icon  from '@/js/components/ui/Icon.vue'

const store   = useDrawerStore()
const config  = window.statuteSeoDrawer || {}
const { resolveTemplate } = useTemplateResolver()

const previewNetwork = ref('fb')

/**
 * Placeholder templates for the social title/description chip inputs. Social
 * fields fall back to the SEO title/description, so the placeholder mirrors the
 * per-post SEO value when set, otherwise the global template — shown as chips.
 */
const socialTitleTemplate = computed(
    () => store.fields._statute_seo_title || store.templates?._statute_seo_title || '',
)
const socialDescTemplate = computed(
    () => store.fields._statute_seo_meta_description || store.templates?._statute_seo_meta_description || '',
)

// X card type: the post's own choice, else the site default the server sends.
// Term and user SEO data has no card type, so the control is for posts only.
const isPost = computed(() => store.activeObject?.type === 'post')
const twCard = computed(
    () => store.fields._statute_seo_twitter_card_type || store.defaults?._statute_seo_twitter_card_type || '',
)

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
    const raw = (previewNetwork.value === 'tw'
        ? store.fields._statute_seo_twitter_title
        : store.fields._statute_seo_facebook_title) || fallbackTitle.value
    return resolveTemplate( raw ) || __( '(no title)', 'statute-seo' )
})

const previewDesc = computed(() => {
    const raw = (previewNetwork.value === 'tw'
        ? store.fields._statute_seo_twitter_description
        : store.fields._statute_seo_facebook_description) || fallbackDesc.value
    return resolveTemplate( raw ) || __( '(no description)', 'statute-seo' )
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
