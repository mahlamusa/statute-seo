<template>
    <div class="tpl-editor" :class="{ 'is-focused': isFocused }">
        <div
            ref="surfaceRef"
            class="tpl-editor__surface input"
            contenteditable="true"
            spellcheck="false"
            role="textbox"
            :aria-label="ariaLabel"
            :data-placeholder="placeholder"
            @input="onInput"
            @keydown="onKeydown"
            @focus="onFocus"
            @blur="onBlur"
        />
        <div
            v-if="isFocused && variables.length"
            class="tpl-editor__menu"
            role="listbox"
            @mousedown.prevent
        >
            <button
                v-for="v in variables"
                :key="v.name"
                type="button"
                class="tpl-editor__option"
                role="option"
                @click="insertVariable(v.name)"
            >
                <span class="tpl-editor__option-label">{{ v.label }}</span>
                <span class="tpl-editor__option-token mono">%{{ v.name }}%</span>
            </button>
        </div>
    </div>
</template>

<script setup>
import { nextTick, onMounted, ref, watch } from 'vue'

/**
 * Template editor — inline chip + literal text surface, with a variable
 * picker dropdown that opens when the surface is focused.
 *
 * The contenteditable surface renders every `%known_var%` token as a
 * non-editable coloured chip; everything else (separators, prefixes,
 * suffixes, brand voice text) stays as plain text the user can edit
 * directly. Clicking inside the surface opens a dropdown of every
 * variable the field declares — click an option to insert that chip at
 * the caret. Click outside the editor to close the dropdown.
 *
 * Chips are removed like any other character: place the caret next to
 * one and press Backspace/Delete, or select-and-delete.
 *
 * This matches the snippet-editor pattern used by Yoast SEO, Rank Math,
 * AIOSEO, and SureRank — the standard for SEO-plugin title templates.
 *
 * @since 1.0.0
 */

const props = defineProps({
    modelValue: {
        type: String,
        default: '',
    },
    /**
     * Variables this editor offers. Each entry: { name: 'title', label: 'Post title' }.
     * The variable names are matched against %name% tokens in the modelValue;
     * tokens not in this list stay as literal text so unknown variables don't
     * get silently stripped.
     */
    variables: {
        type: Array,
        default: () => [],
    },
    /**
     * Per-variable chip text override. When a variable's name has an entry
     * here, the chip renders that value instead of the variable's label —
     * used for `sep`, where showing the actual separator character (e.g.
     * `-`) is more useful than the generic word "Separator". The dropdown
     * label is unaffected.
     */
    previewValues: {
        type: Object,
        default: () => ({}),
    },
    placeholder: {
        type: String,
        default: '',
    },
    ariaLabel: {
        type: String,
        default: '',
    },
})

const emit = defineEmits(['update:modelValue'])

const surfaceRef = ref(null)
const isFocused  = ref(false)

// Tracks the last value we emitted upstream so the modelValue watcher can
// skip the rebuild when the round-trip echo arrives, preserving the caret.
let lastEmitted = null

function knownNames() {
    const set = new Set()
    for (const v of props.variables) set.add(v.name)
    return set
}

function labelFor(name) {
    for (const v of props.variables) {
        if (v.name === name) return v.label
    }
    return name
}

/**
 * Text rendered inside a chip. For most variables this is the human label
 * (e.g. "Post title"), but variables with a previewValues override show
 * the resolved value instead — so the `sep` chip reads as `-` (or
 * whatever the global separator is set to) rather than the literal word
 * "Separator".
 *
 * @param {string} name Variable name.
 * @returns {string}
 */
function chipText(name) {
    const override = props.previewValues?.[name]
    if (typeof override === 'string' && override !== '') return override
    return labelFor(name)
}

function escapeHtml(value) {
    return String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;')
}

/**
 * Convert a template string into the contenteditable HTML representation:
 * literal text stays as text nodes; %name% tokens become non-editable chip
 * spans. Unknown tokens (not in the variables list) remain literal so
 * users can paste templates that reference vars we don't advertise yet.
 *
 * @param {string} value Raw template string.
 * @returns {string}
 */
function templateToHtml(value) {
    if (!value) return ''
    const known = knownNames()
    const parts = String(value).split(/(%[a-zA-Z0-9_]+%)/g)
    let html = ''
    for (const part of parts) {
        if (!part) continue
        const match = part.match(/^%([a-zA-Z0-9_]+)%$/)
        if (match && known.has(match[1])) {
            const text = escapeHtml(chipText(match[1]))
            html += `<span class="tpl-editor__chip" contenteditable="false" data-var="${escapeHtml(match[1])}">${text}</span>`
        } else {
            html += escapeHtml(part)
        }
    }
    return html
}

/**
 * Read the literal template string back out of the surface. Walks the DOM
 * because contenteditable doesn't expose a canonical "value" — chip spans
 * carry their token via data-var, text nodes contribute their text.
 *
 * @param {Node|null} node Root surface node.
 * @returns {string}
 */
function htmlToTemplate(node) {
    if (!node) return ''
    let out = ''
    for (const child of node.childNodes) {
        if (child.nodeType === Node.TEXT_NODE) {
            // Strip zero-width spaces — the editor sometimes uses them as
            // caret-landing targets but they shouldn't survive the save.
            out += child.textContent.replace(/[​‌‍﻿]/g, '')
        } else if (child.nodeType === Node.ELEMENT_NODE) {
            if (child.classList && child.classList.contains('tpl-editor__chip')) {
                const name = child.getAttribute('data-var') || ''
                if (name) out += `%${name}%`
            } else if (child.tagName === 'BR') {
                // Templates are single-line — collapse soft breaks to spaces.
                out += ' '
            } else {
                out += htmlToTemplate(child)
            }
        }
    }
    return out
}

function emitFromSurface() {
    if (!surfaceRef.value) return
    const next = htmlToTemplate(surfaceRef.value)
    lastEmitted = next
    if (next !== props.modelValue) emit('update:modelValue', next)
}

function onInput() {
    emitFromSurface()
}

function onKeydown(event) {
    // Templates are single-line; Enter shouldn't insert a <br>.
    if (event.key === 'Enter') {
        event.preventDefault()
        surfaceRef.value?.blur()
    }
}

function onFocus() {
    isFocused.value = true
}

function onBlur() {
    isFocused.value = false
}

/**
 * Insert a chip at the current caret. If the caret is outside the surface
 * (rare — e.g. focus moved before we got here) the chip is appended.
 *
 * The dropdown's @mousedown.prevent stops the surface from losing focus
 * when the user clicks an option, so the selection is preserved across
 * the click.
 *
 * @param {string} name Variable name to insert.
 */
function insertVariable(name) {
    const el = surfaceRef.value
    if (!el) return
    el.focus()

    const chip = document.createElement('span')
    chip.className = 'tpl-editor__chip'
    chip.setAttribute('contenteditable', 'false')
    chip.setAttribute('data-var', name)
    chip.textContent = chipText(name)

    const selection = window.getSelection()
    if (selection && selection.rangeCount > 0 && el.contains(selection.anchorNode)) {
        const range = selection.getRangeAt(0)
        range.deleteContents()
        range.insertNode(chip)
        // Append a regular space after the chip so the caret can land
        // outside it and consecutive insertions visually separate. The
        // user can backspace it out if they want chips flush.
        const space = document.createTextNode(' ')
        chip.after(space)
        range.setStartAfter(space)
        range.setEndAfter(space)
        selection.removeAllRanges()
        selection.addRange(range)
    } else {
        el.appendChild(chip)
        el.appendChild(document.createTextNode(' '))
    }
    emitFromSurface()
}

/**
 * Sync the surface HTML from modelValue. Only rebuilds when the value
 * actually differs from what we last emitted, so the caret survives
 * round-trip emit → parent v-model → watcher echoes.
 */
async function syncFromModel(force = false) {
    await nextTick()
    if (!surfaceRef.value) return
    if (!force && props.modelValue === lastEmitted) return
    surfaceRef.value.innerHTML = templateToHtml(props.modelValue)
}

watch(() => props.modelValue, () => syncFromModel(false))
watch(() => props.variables, () => syncFromModel(true), { deep: true })
// Chip text for `sep` is driven by previewValues; rebuild when it changes
// so a live edit to the global title-separator setting updates every
// existing Separator chip in place.
watch(() => props.previewValues, () => syncFromModel(true), { deep: true })
onMounted(() => syncFromModel(true))
</script>

<style>
.tpl-editor {
    position: relative;
    width: 100%;
}

/* The editable surface uses the plugin's standard `.input` look so it
   reads as a regular form field; the contenteditable just adds inline
   chip rendering on top. */
.tpl-editor__surface {
    min-height: 38px;
    padding: 7px 12px;
    font-size: 14px;
    line-height: 1.6;
    cursor: text;
    overflow-wrap: anywhere;
    white-space: pre-wrap;
    transition: border-color 120ms ease, box-shadow 120ms ease;
}
.tpl-editor__surface:focus {
    outline: none;
    border-color: var(--accent, #2563eb);
    box-shadow: 0 0 0 3px color-mix(in oklab, var(--accent, #2563eb) 18%, transparent);
}
.tpl-editor__surface:empty::before {
    content: attr(data-placeholder);
    color: var(--ink-3, #7d8290);
    pointer-events: none;
}

/* Inline variable chip. Non-editable so the caret skips over it; styled
   to match the plugin accent so it reads as a token, not freeform text. */
.tpl-editor__chip {
    display: inline-flex;
    align-items: center;
    padding: 1px 8px;
    margin: 0 1px;
    border: 1px solid color-mix(in oklab, var(--accent, #2563eb) 28%, transparent);
    border-radius: 4px;
    background: color-mix(in oklab, var(--accent, #2563eb) 12%, transparent);
    color: var(--accent-strong, #1d4ed8);
    font-size: 12.5px;
    font-weight: 500;
    line-height: 1.4;
    user-select: none;
    white-space: nowrap;
    vertical-align: baseline;
    cursor: default;
}

/* Variable picker. Opens below the surface on focus, closes on blur. */
.tpl-editor__menu {
    position: absolute;
    top: calc(100% + 4px);
    left: 0;
    right: 0;
    z-index: 20;
    max-height: 240px;
    overflow-y: auto;
    padding: 4px;
    border: 1px solid var(--border, #d4d4d8);
    border-radius: 6px;
    background: var(--surface-1, #fff);
    box-shadow: 0 6px 18px rgba(15, 23, 42, 0.12);
}
.tpl-editor__option {
    display: flex;
    width: 100%;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 6px 10px;
    border: 0;
    background: transparent;
    border-radius: 4px;
    font-size: 13px;
    color: var(--ink-1, #18181b);
    text-align: left;
    cursor: pointer;
    transition: background 120ms ease;
}
.tpl-editor__option:hover,
.tpl-editor__option:focus-visible {
    background: var(--surface-2, #f4f4f5);
    outline: none;
}
.tpl-editor__option-token {
    font-size: 11.5px;
    color: var(--ink-3, #7d8290);
}
</style>
