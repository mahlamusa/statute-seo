<template>
    <div class="awz-step">
        <dl class="awz-summary">
            <div>
                <dt class="eyebrow">{{ __( 'Words', 'statute-seo' ) }}</dt>
                <dd>{{ state.words }}</dd>
            </div>
            <div>
                <dt class="eyebrow">{{ __( 'Credits used', 'statute-seo' ) }}</dt>
                <dd>{{ state.credits }}</dd>
            </div>
            <div>
                <dt class="eyebrow">{{ __( 'SEO score', 'statute-seo' ) }}</dt>
                <dd>{{ state.score === null ? __( 'Not checked', 'statute-seo' ) : `${state.score} / 100` }}</dd>
            </div>
        </dl>

        <div v-if="sources.length" class="awz-block">
            <div class="eyebrow">{{ __( 'Sources', 'statute-seo' ) }}</div>
            <ul class="awz-list">
                <li v-for="source in sources" :key="source.id">
                    <a :href="source.url" target="_blank" rel="noopener noreferrer">{{ source.title || source.url }}</a>
                </li>
            </ul>
            <button type="button" class="btn btn--sm" :disabled="busy || state.sourcesInserted" @click="$emit('insert-sources')">
                {{ state.sourcesInserted ? __( 'Sources section added', 'statute-seo' ) : __( 'Add a Sources section to the article', 'statute-seo' ) }}
            </button>
        </div>
        <p class="dim awz-note">{{ __( 'The post is saved as a draft. Nothing was published.', 'statute-seo' ) }}</p>
    </div>
</template>

<script setup>
/**
 * Statute SEO - Article wizard, Summary step.
 *
 * Words, credits used, the SEO score and the sources, which can be added to
 * the article as a Sources section.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'
import { computed } from 'vue'
import { keptSources } from './articleWizard'

const props = defineProps({
    // Wizard state.
    state: { type: Object, required: true },
    // Whether the Sources section is being added.
    busy: { type: Boolean, default: false },
})

defineEmits(['insert-sources'])

const sources = computed(() => keptSources(props.state))
</script>
