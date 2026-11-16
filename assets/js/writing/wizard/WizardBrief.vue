<template>
    <div class="awz-step">
        <label class="awz-field">
            <span class="awz-field__label">{{ __( 'Focus keyword', 'statute-seo' ) }} <span aria-hidden="true">*</span></span>
            <input v-model="brief.keyword" class="input" type="text" data-autofocus maxlength="200" required aria-required="true" :placeholder="__( 'For example: trail running shoes', 'statute-seo' )">
        </label>
        <label class="awz-field">
            <span class="awz-field__label">{{ __( 'Secondary keywords', 'statute-seo' ) }}</span>
            <input v-model="brief.secondaryKeywords" class="input" type="text" :placeholder="__( 'Separate with commas, up to 10', 'statute-seo' )">
        </label>

        <div class="awz-grid">
            <label class="awz-field">
                <span class="awz-field__label">{{ __( 'Language', 'statute-seo' ) }}</span>
                <select v-model="brief.language" class="select">
                    <option value="auto">{{ __( 'Post language', 'statute-seo' ) }}</option>
                    <option v-for="language in languages" :key="language.value" :value="language.value">{{ language.label }}</option>
                </select>
            </label>
            <VoicePicker v-model="brief.voiceId" />
            <label class="awz-field">
                <span class="awz-field__label">{{ __( 'Quality', 'statute-seo' ) }}</span>
                <select v-model="brief.tier" class="select">
                    <option value="standard">{{ __( 'Standard (fast)', 'statute-seo' ) }}</option>
                    <option value="premium">{{ __( 'Premium (best quality)', 'statute-seo' ) }}</option>
                </select>
            </label>
            <label class="awz-field">
                <span class="awz-field__label">{{ __( 'Length', 'statute-seo' ) }}</span>
                <select v-model="brief.length" class="select">
                    <option value="short">{{ __( 'Short (about 800 words)', 'statute-seo' ) }}</option>
                    <option value="medium">{{ __( 'Medium (about 1,500 words)', 'statute-seo' ) }}</option>
                    <option value="long">{{ __( 'Long (about 2,500 words)', 'statute-seo' ) }}</option>
                    <option value="custom">{{ __( 'Custom', 'statute-seo' ) }}</option>
                </select>
            </label>
            <label v-if="brief.length === 'custom'" class="awz-field">
                <span class="awz-field__label">{{ __( 'Words (300 to 4,000)', 'statute-seo' ) }}</span>
                <input v-model.number="brief.customWords" class="input" type="number" :min="CUSTOM_WORDS.min" :max="CUSTOM_WORDS.max" step="100">
            </label>
            <label class="awz-field">
                <span class="awz-field__label">{{ __( 'Point of view', 'statute-seo' ) }}</span>
                <select v-model="brief.pointOfView" class="select">
                    <option value="">{{ __( 'Let the AI choose', 'statute-seo' ) }}</option>
                    <option value="first_person">{{ __( 'First person (I, we)', 'statute-seo' ) }}</option>
                    <option value="second_person">{{ __( 'Second person (you)', 'statute-seo' ) }}</option>
                    <option value="third_person">{{ __( 'Third person', 'statute-seo' ) }}</option>
                </select>
            </label>
        </div>

        <label class="awz-field">
            <span class="awz-field__label">{{ __( 'Audience', 'statute-seo' ) }}</span>
            <textarea v-model="brief.audience" class="input" rows="2" maxlength="500" :placeholder="__( 'Who is the article for? For example: beginners training for their first trail race.', 'statute-seo' )" />
        </label>

        <fieldset class="awz-extras">
            <legend class="awz-field__label">{{ __( 'Extras after writing', 'statute-seo' ) }}</legend>
            <label class="check"><input v-model="brief.extras.seo" type="checkbox"> {{ __( 'SEO set-up (title, description, keywords, slug)', 'statute-seo' ) }}</label>
            <label class="check"><input v-model="brief.extras.faq" type="checkbox"> {{ __( 'FAQ section with FAQ schema', 'statute-seo' ) }}</label>
            <label v-if="state.canLink" class="check"><input v-model="brief.extras.links" type="checkbox"> {{ __( 'Internal links to your posts', 'statute-seo' ) }}</label>
            <p v-else class="dim awz-note">{{ __( 'Internal links are not offered in Elementor: Elementor rebuilds the page from its widgets when it saves, so links added to the saved page would be lost. Add links in the Text Editor widget instead.', 'statute-seo' ) }}</p>
            <label class="check"><input v-model="brief.extras.images" type="checkbox"> {{ __( 'AI images', 'statute-seo' ) }}</label>
            <div v-if="brief.extras.images" class="awz-grid awz-grid--tight">
                <label class="awz-field">
                    <span class="awz-field__label">{{ __( 'Section images', 'statute-seo' ) }}</span>
                    <input v-model.number="brief.imageCount" class="input" type="number" min="0" :max="MAX_IMAGES">
                </label>
                <label class="check"><input v-model="brief.featuredImage" type="checkbox"> {{ __( 'Featured image', 'statute-seo' ) }}</label>
                <label v-if="brief.featuredImage" class="awz-field">
                    <span class="awz-field__label">{{ __( 'Featured image look', 'statute-seo' ) }}</span>
                    <select v-model="brief.imageMode" class="select">
                        <option v-for="option in imageModes" :key="option.value" :value="option.value">{{ option.label }}</option>
                    </select>
                </label>
                <label class="awz-field">
                    <span class="awz-field__label">{{ __( 'Image style', 'statute-seo' ) }}</span>
                    <select v-model="brief.imageStyle" class="select">
                        <option v-for="option in imageStyles" :key="option.value" :value="option.value">{{ option.label }}</option>
                    </select>
                </label>
                <label class="awz-field">
                    <span class="awz-field__label">{{ __( 'Image shape', 'statute-seo' ) }}</span>
                    <select v-model="brief.imageAspectRatio" class="select">
                        <option v-for="option in imageAspectRatios" :key="option.value" :value="option.value">{{ option.label }}</option>
                    </select>
                </label>
                <p class="dim awz-note">{{ __( 'Each image comes with one option. Try again makes another; every option is charged.', 'statute-seo' ) }}</p>
            </div>
        </fieldset>

        <p class="awz-estimate dim" role="status">
            {{ estimateLabel }}
            <template v-if="balanceLabel"> · {{ balanceLabel }}</template>
        </p>
        <p v-if="premiumPlan" class="awz-note dim">{{ premiumPlan }}</p>
    </div>
</template>

<script setup>
/**
 * Statute SEO - Article wizard, Brief step.
 *
 * Keyword, secondary keywords, language, voice, quality, length, audience,
 * point of view and the extras to run after writing (with the style, shape
 * and, for the featured image, the look of the AI images: a scene or a
 * title poster), with the estimated credits for the whole
 * article and the balance. Where internal links cannot be offered
 * (Elementor), the brief says why.
 *
 * @since 1.0.0
 */
import { computed } from 'vue'
import { __, sprintf } from '@wordpress/i18n'
import { requiredPlan, useCloudContext } from '@/js/cloud/cloudContext'
import { planLabel } from '@/js/pages/ai/aiCatalog'
import { commandLanguages } from '../commands'
import { imageAspectRatios as aspectRatioChoices, imageModes as modeChoices, imageStyles as styleChoices } from '../images/imageOptions'
import { creditRangeLabel } from '../estimate'
import VoicePicker from '../components/VoicePicker.vue'
import { CUSTOM_WORDS, MAX_IMAGES, estimateArticle } from './articleRequests'

const props = defineProps({
    // Wizard state; the brief is edited in place.
    state: { type: Object, required: true },
    // Whether the research step will run.
    research: { type: Boolean, default: true },
})

const cloud = useCloudContext()
const languages = commandLanguages()
const imageStyles = styleChoices()
const imageAspectRatios = aspectRatioChoices()
const imageModes = modeChoices()
const brief = computed(() => props.state.brief)

const estimate = computed(() => estimateArticle(cloud.pricing ? cloud.pricing.writing : null, brief.value, props.research))

const estimateLabel = computed(() => {
    if (!estimate.value) return __( 'The cost of the article is not available yet.', 'statute-seo' )
    /* translators: %s: credits, such as "12 credits" or "10 to 14 credits" */
    return sprintf( __( 'Estimated cost of the whole article: %s', 'statute-seo' ), creditRangeLabel( estimate.value ) )
})

const balanceLabel = computed(() => {
    if (typeof cloud.credit_balance !== 'number') return ''
    /* translators: %d: credits left */
    return sprintf( __( 'Balance: %d credits', 'statute-seo' ), cloud.credit_balance )
})

const premiumPlan = computed(() => {
    const plan = brief.value.tier === 'premium' ? requiredPlan(cloud, 'write.premium') : null
    /* translators: %s: plan name */
    return plan ? sprintf( __( 'The Premium tier needs the %s plan or higher.', 'statute-seo' ), planLabel( plan ) ) : ''
})
</script>
