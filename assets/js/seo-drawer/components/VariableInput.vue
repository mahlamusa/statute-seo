<script setup>
/**
 * Variable-aware token input for SEO template fields.
 *
 * Renders a template string (e.g. "%title% %sep% %sitename%") as an editable
 * line where each known %variable% becomes a removable chip and everything else
 * is free text. Typing "@" opens a suggestion menu to insert a variable at the
 * caret. The value emitted back is always the plain template string, so the
 * store/server contract is unchanged.
 *
 * Mirrors the UX of SureRank's token editor without pulling in a rich-text
 * engine — a contenteditable element plus chip spans is enough.
 *
 * @since 1.0.0
 */
import { ref, computed, watch, onMounted } from 'vue'
import { __ } from '@wordpress/i18n'

const props = defineProps({
    /**
     * The template string (source of truth). Empty shows the placeholder
     * template as chips without marking the field dirty.
     *
     * @since 1.0.0
     */
    modelValue: { type: String, default: '' },

    /**
     * Variable catalog: array of { token, label, description }.
     *
     * @since 1.0.0
     */
    variables: { type: Array, required: true },

    /**
     * Template shown (as chips) when modelValue is empty. Not emitted until the
     * user actually edits, so an untouched field still falls back to the global
     * template server-side.
     *
     * @since 1.0.0
     */
    placeholder: { type: String, default: '' },

    /**
     * When true the field is a single line (Enter is suppressed); false allows
     * line breaks (meta description).
     *
     * @since 1.0.0
     */
    singleLine: { type: Boolean, default: true },
})

const emit = defineEmits(['update:modelValue'])

const editor = ref(null)
const TOKEN_RE = /%[\w-]+%/g

// Last value we serialized out — lets us ignore the parent echo and avoid
// clobbering the caret while typing.
let lastEmitted = props.modelValue

const varMap = computed(() => {
    const map = {}
    props.variables.forEach((v) => { map[v.token] = v })
    return map
})

// ---------------------------------------------------------------------------
// Render (string -> DOM) and serialize (DOM -> string)
// ---------------------------------------------------------------------------

function makeChip(token) {
    const v = varMap.value[token]
    const chip = document.createElement('span')
    chip.className = 'vi-chip'
    chip.setAttribute('contenteditable', 'false')
    chip.setAttribute('data-token', token)
    chip.title = v ? v.description : token

    const label = document.createElement('span')
    label.textContent = v ? v.label : token
    chip.appendChild(label)

    const x = document.createElement('button')
    x.type = 'button'
    x.className = 'vi-chip__x'
    x.setAttribute('tabindex', '-1')
    x.setAttribute('aria-label', __( 'Remove', 'statute-seo' ))
    x.textContent = '×'
    chip.appendChild(x)

    return chip
}

function renderString(str) {
    const el = editor.value
    if (!el) return
    el.innerHTML = ''
    const frag = document.createDocumentFragment()
    let last = 0
    let m
    TOKEN_RE.lastIndex = 0
    while ((m = TOKEN_RE.exec(str)) !== null) {
        if (m.index > last) {
            frag.appendChild(document.createTextNode(str.slice(last, m.index)))
        }
        const token = m[0]
        frag.appendChild(varMap.value[token] ? makeChip(token) : document.createTextNode(token))
        last = m.index + token.length
    }
    if (last < str.length) {
        frag.appendChild(document.createTextNode(str.slice(last)))
    }
    el.appendChild(frag)
}

function serialize() {
    const el = editor.value
    if (!el) return ''
    let out = ''
    el.childNodes.forEach((node) => {
        if (node.nodeType === Node.TEXT_NODE) {
            out += node.textContent
        } else if (node.nodeType === Node.ELEMENT_NODE) {
            if (node.classList && node.classList.contains('vi-chip')) {
                out += node.getAttribute('data-token')
            } else if (node.tagName === 'BR') {
                out += props.singleLine ? '' : '\n'
            } else {
                out += node.textContent
            }
        }
    })
    return out
}

const isPlaceholder = ref(false)

function pushValue() {
    const val = serialize()
    isPlaceholder.value = false
    lastEmitted = val
    emit('update:modelValue', val)
}

// ---------------------------------------------------------------------------
// Suggestion menu ("@" trigger)
// ---------------------------------------------------------------------------

const menuOpen = ref(false)
const query = ref('')
const activeIndex = ref(0)

const filtered = computed(() => {
    const q = query.value.toLowerCase()
    if (!q) return props.variables
    return props.variables.filter(
        (v) => v.label.toLowerCase().includes(q) || v.token.toLowerCase().includes(q),
    )
})

function closeMenu() {
    menuOpen.value = false
    query.value = ''
    activeIndex.value = 0
}

/**
 * Inspect the caret: if it sits just after an "@word" run inside a text node,
 * open the menu with that word as the filter; otherwise close it.
 */
function syncMenuFromCaret() {
    const sel = window.getSelection()
    if (!sel || sel.rangeCount === 0 || !sel.isCollapsed) {
        closeMenu()
        return
    }
    const node = sel.anchorNode
    if (!node || node.nodeType !== Node.TEXT_NODE || !editor.value.contains(node)) {
        closeMenu()
        return
    }
    const text = node.textContent.slice(0, sel.anchorOffset)
    const at = text.lastIndexOf('@')
    if (at === -1) {
        closeMenu()
        return
    }
    const candidate = text.slice(at + 1)
    if (/\s/.test(candidate)) {
        closeMenu()
        return
    }
    query.value = candidate
    activeIndex.value = 0
    menuOpen.value = true
}

/**
 * Replace the active "@query" run at the caret with a chip for `token`, plus a
 * trailing space, then place the caret after it.
 */
function insertVariable(token) {
    const sel = window.getSelection()
    if (!sel || sel.rangeCount === 0) { closeMenu(); return }
    const node = sel.anchorNode
    if (!node || node.nodeType !== Node.TEXT_NODE) { closeMenu(); return }

    const offset = sel.anchorOffset
    const before = node.textContent.slice(0, offset)
    const at = before.lastIndexOf('@')
    const keepBefore = at === -1 ? before : before.slice(0, at)
    const after = node.textContent.slice(offset)

    const parent = node.parentNode
    const chip = makeChip(token)
    const space = document.createTextNode(' ')

    parent.replaceChild(space, node)
    parent.insertBefore(chip, space)
    if (keepBefore) parent.insertBefore(document.createTextNode(keepBefore), chip)
    if (after) parent.insertBefore(document.createTextNode(after), space.nextSibling)

    // Caret just after the inserted space.
    const range = document.createRange()
    range.setStartAfter(space)
    range.collapse(true)
    sel.removeAllRanges()
    sel.addRange(range)

    closeMenu()
    pushValue()
}

// ---------------------------------------------------------------------------
// Event handlers
// ---------------------------------------------------------------------------

function onInput() {
    pushValue()
    syncMenuFromCaret()
}

function onClick(e) {
    const x = e.target.closest('.vi-chip__x')
    if (x) {
        e.preventDefault()
        const chip = x.closest('.vi-chip')
        if (chip) {
            chip.remove()
            pushValue()
        }
    }
}

function onKeydown(e) {
    if (menuOpen.value && filtered.value.length) {
        if (e.key === 'ArrowDown') {
            e.preventDefault()
            activeIndex.value = (activeIndex.value + 1) % filtered.value.length
            return
        }
        if (e.key === 'ArrowUp') {
            e.preventDefault()
            activeIndex.value = (activeIndex.value - 1 + filtered.value.length) % filtered.value.length
            return
        }
        if (e.key === 'Enter' || e.key === 'Tab') {
            e.preventDefault()
            insertVariable(filtered.value[activeIndex.value].token)
            return
        }
        if (e.key === 'Escape') {
            e.preventDefault()
            closeMenu()
            return
        }
    }
    if (props.singleLine && e.key === 'Enter') {
        e.preventDefault()
    }
}

function onKeyup() {
    syncMenuFromCaret()
}

function onBlur() {
    // Delay so a menu-item mousedown can fire first.
    window.setTimeout(closeMenu, 120)
}

function onPickerMousedown(e, token) {
    e.preventDefault()
    insertVariable(token)
}

// ---------------------------------------------------------------------------
// Sync with the model
// ---------------------------------------------------------------------------

function syncFromModel() {
    if (props.modelValue) {
        isPlaceholder.value = false
        renderString(props.modelValue)
    } else {
        isPlaceholder.value = true
        renderString(props.placeholder)
    }
}

onMounted(syncFromModel)

watch(
    () => props.modelValue,
    (nv) => {
        if (nv !== lastEmitted) {
            lastEmitted = nv
            syncFromModel()
        }
    },
)

watch(
    () => props.placeholder,
    () => {
        if (isPlaceholder.value) renderString(props.placeholder)
    },
)
</script>

<template>
    <div class="vi">
        <div
            ref="editor"
            class="input vi__editor"
            :class="{ 'vi__editor--placeholder': isPlaceholder }"
            contenteditable="true"
            role="textbox"
            spellcheck="false"
            @input="onInput"
            @click="onClick"
            @keydown="onKeydown"
            @keyup="onKeyup"
            @blur="onBlur"
        ></div>

        <ul v-if="menuOpen && filtered.length" class="vi__menu">
            <li
                v-for="(v, i) in filtered"
                :key="v.token"
                class="vi__opt"
                :class="{ 'vi__opt--active': i === activeIndex }"
                @mousedown="onPickerMousedown($event, v.token)"
                @mouseenter="activeIndex = i"
            >
                <span class="vi__opt-label">{{ v.label }}</span>
                <span class="vi__opt-desc">{{ v.description }}</span>
            </li>
        </ul>
    </div>
</template>

<style scoped>
.vi {
    position: relative;
}

.vi__editor {
    min-height: 38px;
    line-height: 1.9;
    white-space: pre-wrap;
    word-break: break-word;
    cursor: text;
}

.vi__editor:empty::before {
    content: attr(data-empty);
    color: var(--ink-3);
}

/* Chips */
.vi__editor :deep(.vi-chip) {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 1px 4px 1px 8px;
    margin: 0 1px;
    font-size: 12.5px;
    font-weight: 600;
    line-height: 1.5;
    color: var(--accent);
    background: var(--gold-soft);
    border: 1px solid var(--line-2);
    border-radius: var(--radius-sm);
    user-select: none;
    white-space: nowrap;
    vertical-align: baseline;
}

.vi__editor--placeholder :deep(.vi-chip) {
    opacity: 0.7;
}

.vi__editor :deep(.vi-chip__x) {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 14px;
    height: 14px;
    padding: 0;
    font-size: 13px;
    line-height: 1;
    color: var(--ink-3);
    background: transparent;
    border: 0;
    border-radius: var(--radius-sm);
    cursor: pointer;
}

.vi__editor :deep(.vi-chip__x:hover) {
    color: var(--red);
    background: var(--surface);
}

/* Suggestion menu */
.vi__menu {
    position: absolute;
    z-index: 20;
    left: 0;
    right: 0;
    top: calc(100% + 4px);
    max-height: 220px;
    overflow-y: auto;
    margin: 0;
    padding: 4px;
    list-style: none;
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: var(--radius);
    box-shadow: var(--shadow);
}

.vi__opt {
    display: flex;
    flex-direction: column;
    gap: 1px;
    padding: 6px 10px;
    border-radius: var(--radius-sm);
    cursor: pointer;
}

.vi__opt--active {
    background: var(--surface-2);
}

.vi__opt-label {
    font-size: 13px;
    font-weight: 600;
    color: var(--ink);
}

.vi__opt-desc {
    font-size: 11.5px;
    color: var(--ink-3);
}
</style>
