<template>
    <!-- Always rendered, so screen readers announce suggestions when they arrive. -->
    <div aria-live="polite">
        <div v-if="suggestions.length || canUndo" class="ai-picks">
            <div class="ai-picks__head">
                <span class="eyebrow">{{ __( 'AI suggestions', 'statute-seo' ) }}</span>
                <div class="row" style="gap: 6px;">
                    <button v-if="canUndo" type="button" class="btn btn--sm" @click="emit('undo')">
                        <Icon name="refresh" :size="11" />
                        {{ __( 'Undo', 'statute-seo' ) }}
                    </button>
                    <button
                        v-if="suggestions.length"
                        type="button"
                        class="btn btn--sm"
                        :aria-label="__( 'Hide AI suggestions', 'statute-seo' )"
                        @click="emit('close')"
                    >
                        <Icon name="x" :size="11" />
                    </button>
                </div>
            </div>
            <ul v-if="suggestions.length" class="ai-picks__list">
                <li v-for="(text, i) in suggestions" :key="i" class="ai-picks__row">
                    <span class="ai-picks__text">{{ text }}</span>
                    <button type="button" class="btn btn--sm" @click="emit('pick', text)">
                        <Icon name="check" :size="11" />
                        {{ __( 'Use', 'statute-seo' ) }}
                    </button>
                </li>
            </ul>
        </div>
    </div>
</template>

<script setup>
/**
 * Statute SEO - AI suggestions to pick from under an SEO field.
 *
 * Lists the suggestions; nothing changes until the user picks one, and Undo
 * puts the value from before the pick back. Used by the Generate with AI
 * buttons on the SEO title and meta description fields of the editor drawer.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'
import Icon from '@/js/components/ui/Icon.vue'

defineProps({
    // Suggestions for this field.
    suggestions: { type: Array, default: () => [] },
    // Whether a picked suggestion can be undone.
    canUndo: { type: Boolean, default: false },
})

const emit = defineEmits(['pick', 'undo', 'close'])
</script>

<style scoped>
.ai-picks {
    margin-top: 8px;
    display: flex;
    flex-direction: column;
    gap: 6px;
}
.ai-picks__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}
.ai-picks__list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 6px;
}
.ai-picks__row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding: 8px 10px;
    background: var(--bg-soft, #f7f7f8);
    border: 1px solid var(--line, #e4e4e7);
    border-radius: 6px;
    font-size: 13px;
}
.ai-picks__text {
    flex: 1;
    line-height: 1.4;
}
</style>
