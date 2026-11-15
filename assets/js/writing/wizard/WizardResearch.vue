<template>
    <div class="awz-step">
        <BusyProgress v-if="busy" :label="progress.label" :hint="__( 'This can take a minute or two.', 'statute-seo' )" />

        <div v-else-if="state.researchSkipped" class="awz-notice" role="status">
            <p>{{ state.researchSkipped }}</p>
            <button v-if="canRetry" type="button" class="btn btn--sm" @click="$emit('retry')">
                {{ __( 'Try the research again', 'statute-seo' ) }}
            </button>
        </div>

        <template v-else-if="state.research">
            <p class="dim awz-lead">
                {{ __( 'These pages rank for your keyword. Untick any you do not want the article to learn from.', 'statute-seo' ) }}
                <template v-if="state.research.typicalWords">
                    {{ sprintf( /* translators: %d: number of words */ __( 'They have about %d words.', 'statute-seo' ), state.research.typicalWords ) }}
                </template>
            </p>
            <ul class="awz-sources">
                <li v-for="source in state.research.sources" :key="source.id">
                    <label class="check">
                        <input type="checkbox" :checked="!state.excludedSources.includes(source.id)" @change="toggleSource(state, source.id)">
                        <span>
                            <strong>{{ source.title || source.url }}</strong>
                            <span class="dim awz-sources__domain">{{ source.domain || source.url }}</span>
                        </span>
                    </label>
                </li>
            </ul>
            <div v-if="questions.length" class="awz-block">
                <div class="eyebrow">{{ __( 'Questions searchers ask', 'statute-seo' ) }}</div>
                <ul class="awz-list">
                    <li v-for="question in questions" :key="question">{{ question }}</li>
                </ul>
            </div>
            <div v-if="state.research.summary.gaps.length" class="awz-block">
                <div class="eyebrow">{{ __( 'Gaps to cover', 'statute-seo' ) }}</div>
                <ul class="awz-list">
                    <li v-for="gap in state.research.summary.gaps" :key="gap">{{ gap }}</li>
                </ul>
            </div>
        </template>
    </div>
</template>

<script setup>
/**
 * Statute SEO - Article wizard, Research step.
 *
 * Shows the pages that rank for the keyword, so the user can untick any,
 * and the questions and gaps the research found. When research cannot run
 * it says why; the wizard then goes on from the brief alone. While the
 * research runs, a progress bar shows its stage and the time it has taken.
 *
 * @since 1.0.0
 */
import { computed } from 'vue'
import { __, sprintf } from '@wordpress/i18n'
import BusyProgress from '@/js/components/ui/BusyProgress.vue'
import { researchQuestions, toggleSource } from './articleWizard'
import { runProgress } from './wizardProgress'

const props = defineProps({
    // Wizard state.
    state: { type: Object, required: true },
    // Whether the research is running.
    busy: { type: Boolean, default: false },
    // The run's state, from `initialRunState()`.
    run: { type: Object, required: true },
    // Whether trying again could help (false when the plan or Statute Cloud rules it out).
    canRetry: { type: Boolean, default: true },
})

defineEmits(['retry'])

const questions = computed(() => researchQuestions(props.state))
const progress = computed(() => runProgress('research', props.run))
</script>
