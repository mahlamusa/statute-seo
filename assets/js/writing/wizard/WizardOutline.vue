<template>
    <div class="awz-step">
        <p v-if="busy" class="awz-status" role="status">{{ __( 'Writing the outline…', 'statute-seo' ) }}</p>
        <template v-else>
            <p class="dim awz-lead">
                {{ __( 'Each heading is a section of the article. Rename, add, remove or drag sections; mark one to be written briefly.', 'statute-seo' ) }}
            </p>
            <ol class="awz-outline">
                <li
                    v-for="(section, index) in state.outline"
                    :key="section.key"
                    class="awz-outline__section"
                    :class="{ 'is-dragging': dragFrom === index }"
                    draggable="true"
                    @dragstart="onDragStart(index, $event)"
                    @dragover.prevent
                    @drop.prevent="onDrop(index)"
                    @dragend="dragFrom = -1"
                >
                    <div class="awz-outline__row">
                        <span class="awz-outline__grip" aria-hidden="true">⋮⋮</span>
                        <input
                            class="input"
                            type="text"
                            :value="section.heading"
                            :maxlength="MAX_HEADING_LENGTH"
                            :aria-label="sprintf( __( 'Heading of section %d', 'statute-seo' ), index + 1 )"
                            @input="update(renameSection(state.outline, index, $event.target.value))"
                        >
                        <button type="button" class="btn btn--sm btn--ghost" :disabled="index === 0" :aria-label="__( 'Move up', 'statute-seo' )" @click="update(moveSection(state.outline, index, index - 1))">↑</button>
                        <button type="button" class="btn btn--sm btn--ghost" :disabled="index === state.outline.length - 1" :aria-label="__( 'Move down', 'statute-seo' )" @click="update(moveSection(state.outline, index, index + 1))">↓</button>
                        <button type="button" class="btn btn--sm btn--ghost" :aria-label="__( 'Remove section', 'statute-seo' )" @click="update(removeSection(state.outline, index))">✕</button>
                    </div>
                    <ul v-if="section.subheadings.length" class="awz-outline__subs">
                        <li v-for="(sub, subIndex) in section.subheadings" :key="subIndex" class="awz-outline__row">
                            <input
                                class="input"
                                type="text"
                                :value="sub"
                                :maxlength="MAX_HEADING_LENGTH"
                                :aria-label="__( 'Subheading', 'statute-seo' )"
                                @input="update(renameSubheading(state.outline, index, subIndex, $event.target.value))"
                            >
                            <button type="button" class="btn btn--sm btn--ghost" :aria-label="__( 'Remove subheading', 'statute-seo' )" @click="update(removeSubheading(state.outline, index, subIndex))">✕</button>
                        </li>
                    </ul>
                    <div class="awz-outline__tools">
                        <label class="check">
                            <input type="checkbox" :checked="section.brief" @change="update(toggleBrief(state.outline, index))">
                            {{ __( 'Write briefly', 'statute-seo' ) }}
                        </label>
                        <button type="button" class="btn btn--sm btn--ghost" :disabled="section.subheadings.length >= MAX_SUBHEADINGS" @click="update(addSubheading(state.outline, index))">
                            {{ __( 'Add subheading', 'statute-seo' ) }}
                        </button>
                    </div>
                </li>
            </ol>
            <div class="row awz-row">
                <button type="button" class="btn btn--sm" :disabled="state.outline.length >= MAX_SECTIONS" @click="update(addSection(state.outline))">
                    {{ __( 'Add section', 'statute-seo' ) }}
                </button>
                <button type="button" class="btn btn--sm btn--ghost" @click="$emit('regenerate')">
                    {{ __( 'Regenerate outline', 'statute-seo' ) }}
                </button>
            </div>
            <p v-if="problem" class="dim awz-note" role="status">{{ problem }}</p>
        </template>
    </div>
</template>

<script setup>
/**
 * Statute SEO - Article wizard, Outline step.
 *
 * An editable H2 and H3 tree: rename, add, remove, reorder (drag, or the
 * move buttons from the keyboard), mark a section "write briefly", and
 * regenerate. Every change goes through `outline.js`.
 *
 * @since 1.0.0
 */
import { computed, ref } from 'vue'
import { __, sprintf } from '@wordpress/i18n'
import {
    MAX_HEADING_LENGTH,
    MAX_SECTIONS,
    MAX_SUBHEADINGS,
    addSection,
    addSubheading,
    moveSection,
    outlineProblem,
    removeSection,
    removeSubheading,
    renameSection,
    renameSubheading,
    toggleBrief,
} from './outline'

const props = defineProps({
    // Wizard state; `outline` is replaced on every change.
    state: { type: Object, required: true },
    // Whether the outline is being written.
    busy: { type: Boolean, default: false },
})

defineEmits(['regenerate'])

const dragFrom = ref(-1)

const problem = computed(() => {
    switch (outlineProblem(props.state.outline)) {
        case 'empty':
            return __( 'Add at least one section.', 'statute-seo' )
        case 'missing_heading':
            return __( 'Give every section a heading.', 'statute-seo' )
        default:
            return ''
    }
})

/**
 * Keep the changed outline.
 *
 * @since 1.0.0
 *
 * @param {Object[]} outline New outline.
 * @returns {void}
 */
function update(outline) {
    props.state.outline = outline
}

/**
 * Start dragging a section.
 *
 * @since 1.0.0
 *
 * @param {number}    index Section index.
 * @param {DragEvent} event Drag event.
 * @returns {void}
 */
function onDragStart(index, event) {
    dragFrom.value = index
    if (event.dataTransfer) {
        event.dataTransfer.effectAllowed = 'move'
        event.dataTransfer.setData('text/plain', String(index))
    }
}

/**
 * Drop the dragged section at another one's place.
 *
 * @since 1.0.0
 *
 * @param {number} index Index of the section dropped on.
 * @returns {void}
 */
function onDrop(index) {
    if (dragFrom.value !== -1) update(moveSection(props.state.outline, dragFrom.value, index))
    dragFrom.value = -1
}
</script>
