<template>
    <div class="awz-step">
        <BusyProgress v-if="busy" :label="progress.label" />
        <template v-else>
            <p class="dim awz-lead">
                {{ __( 'Each heading is a section of the article. Rename, add, remove or drag sections; mark one to be written briefly.', 'statute-seo' ) }}
            </p>
            <ol ref="list" class="awz-outline">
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
                            data-section-heading
                            :value="section.heading"
                            :maxlength="MAX_HEADING_LENGTH"
                            :aria-label="sprintf( __( 'Heading of section %d', 'statute-seo' ), index + 1 )"
                            @input="update(renameSection(state.outline, index, $event.target.value))"
                        >
                        <button type="button" class="btn btn--sm btn--ghost" :disabled="index === 0" :aria-label="__( 'Move up', 'statute-seo' )" @click="update(moveSection(state.outline, index, index - 1))">↑</button>
                        <button type="button" class="btn btn--sm btn--ghost" :disabled="index === state.outline.length - 1" :aria-label="__( 'Move down', 'statute-seo' )" @click="update(moveSection(state.outline, index, index + 1))">↓</button>
                        <button type="button" class="btn btn--sm btn--ghost" :aria-label="__( 'Remove section', 'statute-seo' )" @click="removeAndFocus(index)">✕</button>
                    </div>
                    <ul v-if="section.subheadings.length" class="awz-outline__subs">
                        <li v-for="(sub, subIndex) in section.subheadings" :key="subIndex" class="awz-outline__row">
                            <input
                                class="input"
                                type="text"
                                data-subheading
                                :value="sub"
                                :maxlength="MAX_HEADING_LENGTH"
                                :aria-label="__( 'Subheading', 'statute-seo' )"
                                @input="update(renameSubheading(state.outline, index, subIndex, $event.target.value))"
                            >
                            <button type="button" class="btn btn--sm btn--ghost" :aria-label="__( 'Remove subheading', 'statute-seo' )" @click="removeSubheadingAndFocus(index, subIndex)">✕</button>
                        </li>
                    </ul>
                    <div class="awz-outline__tools">
                        <label class="check">
                            <input type="checkbox" :checked="section.brief" @change="update(toggleBrief(state.outline, index))">
                            {{ __( 'Write briefly', 'statute-seo' ) }}
                        </label>
                        <button type="button" class="btn btn--sm btn--ghost" data-add-subheading :disabled="section.subheadings.length >= MAX_SUBHEADINGS" @click="update(addSubheading(state.outline, index))">
                            {{ __( 'Add subheading', 'statute-seo' ) }}
                        </button>
                    </div>
                </li>
            </ol>
            <div class="row awz-row">
                <button ref="addButton" type="button" class="btn btn--sm" :disabled="state.outline.length >= MAX_SECTIONS" @click="update(addSection(state.outline))">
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
 * regenerate. Every change goes through `outline.js`. Removing a section
 * or subheading moves focus to the one that took its place, or to the add
 * button when it was the last. While the outline is being written, a
 * progress bar shows the stage and the time it has taken.
 *
 * @since 1.0.0
 */
import { computed, nextTick, ref } from 'vue'
import { __, sprintf } from '@wordpress/i18n'
import BusyProgress from '@/js/components/ui/BusyProgress.vue'
import {
    MAX_HEADING_LENGTH,
    MAX_SECTIONS,
    MAX_SUBHEADINGS,
    addSection,
    addSubheading,
    focusAfterRemoval,
    moveSection,
    outlineProblem,
    removeSection,
    removeSubheading,
    renameSection,
    renameSubheading,
    toggleBrief,
} from './outline'
import { runProgress } from './wizardProgress'

const props = defineProps({
    // Wizard state; `outline` is replaced on every change.
    state: { type: Object, required: true },
    // Whether the outline is being written.
    busy: { type: Boolean, default: false },
    // The run's state, from `initialRunState()`.
    run: { type: Object, required: true },
})

defineEmits(['regenerate'])

const progress = computed(() => runProgress('outline', props.run))
const dragFrom = ref(-1)
const list = ref(null)
const addButton = ref(null)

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
 * Remove a section and move focus to the section that took its place.
 *
 * @since 1.0.0
 *
 * @param {number} index Section index.
 * @returns {void}
 */
function removeAndFocus(index) {
    update(removeSection(props.state.outline, index))
    const target = focusAfterRemoval(index, props.state.outline.length)
    nextTick(() => {
        const headings = list.value ? list.value.querySelectorAll('[data-section-heading]') : []
        const element = target === -1 ? addButton.value : headings[target]
        if (element) element.focus()
    })
}

/**
 * Remove a subheading and move focus to the subheading that took its place, or the section's Add subheading button.
 *
 * @since 1.0.0
 *
 * @param {number} index Section index.
 * @param {number} sub   Subheading index.
 * @returns {void}
 */
function removeSubheadingAndFocus(index, sub) {
    update(removeSubheading(props.state.outline, index, sub))
    const target = focusAfterRemoval(sub, props.state.outline[index].subheadings.length)
    nextTick(() => {
        const section = list.value ? list.value.children[index] : null
        if (!section) return
        const element = target === -1 ? section.querySelector('[data-add-subheading]') : section.querySelectorAll('[data-subheading]')[target]
        if (element) element.focus()
    })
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
