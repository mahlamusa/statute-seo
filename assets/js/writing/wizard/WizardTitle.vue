<template>
    <div class="awz-step">
        <BusyProgress v-if="busy" :label="progress.label" />
        <fieldset v-else class="awz-titles">
            <legend class="awz-field__label">{{ __( 'Pick a title, or write your own', 'statute-seo' ) }}</legend>
            <label v-for="(title, index) in state.titles" :key="index" class="check awz-titles__option">
                <input v-model="choice" type="radio" name="statute-seo-awz-title" :value="title">
                {{ title }}
            </label>
            <label class="check awz-titles__option">
                <input v-model="choice" type="radio" name="statute-seo-awz-title" :value="CUSTOM">
                {{ __( 'My own title', 'statute-seo' ) }}
            </label>
            <input
                v-if="choice === CUSTOM"
                v-model="custom"
                class="input"
                type="text"
                :maxlength="MAX_TITLE_LENGTH"
                :aria-label="__( 'Your title', 'statute-seo' )"
            >
        </fieldset>
        <p v-if="!busy && state.keepsTitle" class="dim awz-note">
            {{ __( 'The article goes below the content already in this post, so the post keeps its current title. The title you choose here guides the article and its SEO set-up.', 'statute-seo' ) }}
        </p>
        <button v-if="!busy" type="button" class="btn btn--sm btn--ghost" @click="$emit('regenerate')">
            {{ __( 'Suggest other titles', 'statute-seo' ) }}
        </button>
    </div>
</template>

<script setup>
/**
 * Statute SEO - Article wizard, Title step.
 *
 * Five title options plus the user's own; the chosen one is the wizard's
 * `title`. When the article is appended to a post with content, the post
 * keeps its own title, and the step says so. While the titles are being
 * written, a progress bar shows the stage and the time it has taken.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'
import { computed, ref, watch } from 'vue'
import BusyProgress from '@/js/components/ui/BusyProgress.vue'
import { MAX_TITLE_LENGTH } from './articleWizard'
import { runProgress } from './wizardProgress'

const props = defineProps({
    // Wizard state; `title` is set from the choice.
    state: { type: Object, required: true },
    // Whether titles are being written.
    busy: { type: Boolean, default: false },
    // The run's state, from `initialRunState()`.
    run: { type: Object, required: true },
})

defineEmits(['regenerate'])

const CUSTOM = '\u0000custom'

const progress = computed(() => runProgress('titles', props.run))

const choice = ref(props.state.title && !props.state.titles.includes(props.state.title) ? CUSTOM : props.state.title)
const custom = ref(choice.value === CUSTOM ? props.state.title : '')

watch([choice, custom], ([picked, own]) => {
    props.state.title = picked === CUSTOM ? own : picked
})

// New suggestions select the first one, unless the user writes their own.
watch(() => props.state.titles, (titles) => {
    if (choice.value !== CUSTOM) choice.value = titles[0] || ''
})
</script>
