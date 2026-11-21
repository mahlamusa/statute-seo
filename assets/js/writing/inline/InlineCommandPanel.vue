<template>
    <section
        v-if="state.open"
        ref="root"
        class="inline-ai"
        role="dialog"
        :aria-label="__( 'Content AI', 'statute-seo' )"
        tabindex="-1"
        :style="position"
        @keydown.esc.stop.prevent="controller.discard()"
    >
        <header class="inline-ai__head">
            <span class="eyebrow">{{ __( 'Content AI', 'statute-seo' ) }}</span>
            <strong v-if="command" class="inline-ai__title">{{ command.label }}</strong>
            <button type="button" class="btn btn--ghost btn--sm inline-ai__close" :aria-label="__( 'Close', 'statute-seo' )" @click="controller.discard()">
                <span aria-hidden="true">×</span>
            </button>
        </header>

        <div class="inline-ai__options">
            <label class="inline-ai__field">
                <span>{{ __( 'Quality', 'statute-seo' ) }}</span>
                <select v-model="state.tier" class="select" :disabled="busy">
                    <option value="standard">{{ tierLabel( 'standard' ) }}</option>
                    <option value="premium">{{ tierLabel( 'premium' ) }}</option>
                </select>
            </label>
            <template v-if="state.phase !== 'menu'">
                <label v-if="command && command.tone" class="inline-ai__field">
                    <span>{{ __( 'Tone', 'statute-seo' ) }}</span>
                    <select ref="firstOption" v-model="state.tone" class="select" :disabled="busy">
                        <option v-for="tone in tones" :key="tone.value" :value="tone.value">{{ tone.label }}</option>
                    </select>
                </label>
                <label v-if="command && command.language" class="inline-ai__field">
                    <span>{{ __( 'Language', 'statute-seo' ) }}</span>
                    <select ref="firstOption" v-model="state.language" class="select" :disabled="busy">
                        <option v-for="language in languages" :key="language.value" :value="language.value">{{ language.label }}</option>
                    </select>
                </label>
                <VoicePicker v-model="state.voiceId" class="inline-ai__field" :disabled="busy" />
            </template>
        </div>

        <ul v-if="state.phase === 'menu'" ref="menu" class="inline-ai__menu" role="menu" @keydown="onMenuKey">
            <li v-for="item in commands" :key="item.id" role="none">
                <button type="button" role="menuitem" class="inline-ai__item" :aria-label="menuCredits[item.id] ? `${item.label}, ${menuCredits[item.id]}` : null" @click="controller.choose(item.id)">
                    <span>{{ item.label }}</span>
                    <span v-if="menuCredits[item.id]" class="inline-ai__cost dim">{{ menuCredits[item.id] }}</span>
                </button>
            </li>
        </ul>

        <template v-else>
            <template v-if="state.phase === 'options'">
                <CreditEstimate v-if="state.sourceText" :tier="state.tier" :max-words="maxWords" :input-words="inputWords" />
                <div v-if="state.sourceText" class="inline-ai__actions">
                    <button type="button" class="btn btn--accent btn--sm" @click="controller.runCommand()">
                        {{ __( 'Run', 'statute-seo' ) }}
                    </button>
                </div>
            </template>

            <PreviewPopover
                v-else
                :text="run.state.text"
                :streaming="busy"
                :tier="state.tier"
                :estimate="estimate"
                :credits="run.state.status === 'done' ? run.state.credits : null"
                :replaceable="command ? command.replaces : true"
                @replace="controller.apply('replace')"
                @insert-below="controller.apply('insert')"
                @try-again="controller.runCommand()"
                @discard="controller.discard()"
            />

            <p v-if="message" class="inline-ai__notice" role="alert">{{ message }}</p>
            <div v-if="run.state.canRunInBackground && !unavailable" class="inline-ai__notice">
                <p class="dim">{{ __( 'The live stream did not work. You can run this in the background instead; the result will be in your history.', 'statute-seo' ) }}</p>
                <button type="button" class="btn btn--sm" @click="run.runInBackground()">{{ __( 'Run in the background', 'statute-seo' ) }}</button>
            </div>
            <p v-if="run.state.status === 'background'" class="inline-ai__notice dim" role="status">
                {{ __( 'Writing in the background. This can take a minute.', 'statute-seo' ) }}
            </p>
        </template>
    </section>
</template>

<script setup>
/**
 * Statute SEO - The inline Content AI panel of the block and classic editors.
 *
 * Shows next to the selection: the command list (classic editor and
 * Elementor) with what each command may cost in the quality picked above it,
 * the quality, tone, language and voice of the command, the estimated credits,
 * and the streamed output in the preview popover with Replace, Insert below,
 * Try again and Discard. Try again uses the options as they are now, so the
 * author can switch to Premium or another tone and run the command again.
 * Esc discards from anywhere in the panel; the controller then gives focus
 * back to the editor.
 *
 * @since 1.0.0
 */
import { computed, nextTick, ref, watch } from 'vue'
import { __ } from '@wordpress/i18n'
import CreditEstimate from '../components/CreditEstimate.vue'
import PreviewPopover from '../components/PreviewPopover.vue'
import VoicePicker from '../components/VoicePicker.vue'
import { commandEstimates, commandLanguages, commandMaxWords, commandTones, findCommand, inlineCommands, tierLabel } from '../commands'
import { countWords, creditRangeLabel, estimateFromContext } from '../estimate'
import { useCloudContext } from '@/js/cloud/cloudContext'
import '@/css/z-index.css'

const props = defineProps({
    // Controller from `createInlineCommand()`, with reactive state.
    controller: { type: Object, required: true },
})

const PANEL_WIDTH = 400
const GAP = 8
const EDGE = 16

const cloud = useCloudContext()
const state = props.controller.state
const run = props.controller.run
// Read again each time the panel opens, so the lists follow Statute Cloud's catalogue once it has loaded.
const commands = computed(() => (state.open ? inlineCommands() : []))
const tones = computed(() => (state.open ? commandTones() : []))
const languages = commandLanguages()

const root = ref(null)
const menu = ref(null)
const firstOption = ref(null)

const command = computed(() => (state.commandId ? findCommand(state.commandId) : null))
const busy = computed(() => run.state.status === 'preparing' || run.state.status === 'streaming')
const inputWords = computed(() => countWords(state.sourceText))
const maxWords = computed(() => (command.value ? commandMaxWords(command.value, state.sourceText) : 0))
const estimate = computed(() => estimateFromContext(cloud, { tier: state.tier, maxWords: maxWords.value, inputWords: inputWords.value }))
// What each command in the list may cost on the captured text, in the tier picked above the list.
const menuCredits = computed(() => {
    if (state.phase !== 'menu') return {}
    const ranges = commandEstimates(state.sources, state.tier, cloud)
    return Object.fromEntries(Object.entries(ranges).map(([id, range]) => [id, creditRangeLabel(range)]))
})
const unavailable = computed(() => Boolean(run.state.error && run.state.error.code === 'command_unavailable'))

// Why the run failed (a Connect, credits or plan problem opened its dialog instead), or what the controller noticed.
const message = computed(() => {
    if (state.notice) return state.notice
    const error = run.state.error
    if (!error || run.state.status === 'background') return ''
    return error.message || __( 'The AI could not finish writing. Try again.', 'statute-seo' )
})

// Below the selection, or above it when there is no room below; always inside the window.
const position = computed(() => {
    const anchor = state.anchor || { top: EDGE, bottom: EDGE, left: EDGE }
    const width = Math.min(PANEL_WIDTH, window.innerWidth - EDGE * 2)
    const left = Math.max(EDGE, Math.min(anchor.left, window.innerWidth - width - EDGE))
    const below = window.innerHeight - anchor.bottom - GAP - EDGE
    const above = anchor.top - GAP - EDGE
    const style = { left: `${left}px`, width: `${width}px` }
    if (below >= 260 || below >= above) {
        style.top = `${Math.max(EDGE, anchor.bottom + GAP)}px`
        style.maxHeight = `${Math.max(160, below)}px`
    } else {
        style.bottom = `${window.innerHeight - anchor.top + GAP}px`
        style.maxHeight = `${above}px`
    }
    return style
})

/**
 * Move focus into the panel: the first command, the first option, or the panel itself.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function focusPanel() {
    await nextTick()
    const target = (state.phase === 'menu' && menu.value && menu.value.querySelector('button'))
        || (state.phase === 'options' && firstOption.value)
        || root.value
    if (target) target.focus({ preventScroll: true })
}

watch(() => [state.open, state.phase], ([open]) => { if (open) focusPanel() })

/**
 * Arrow keys, Home and End move between the commands.
 *
 * @since 1.0.0
 *
 * @param {KeyboardEvent} event Key event.
 * @returns {void}
 */
function onMenuKey(event) {
    const items = Array.from(menu.value.querySelectorAll('button'))
    const index = items.indexOf(document.activeElement)
    const next = { ArrowDown: index + 1, ArrowUp: index - 1, Home: 0, End: items.length - 1 }[event.key]
    if (next === undefined) return
    event.preventDefault()
    items[(next + items.length) % items.length].focus()
}
</script>

<style scoped>
.inline-ai {
    position: fixed;
    z-index: var(--statute-seo-z-inline-panel);
    box-sizing: border-box;
    overflow-y: auto;
    padding: 12px;
    border: 1px solid var(--line);
    border-radius: 8px;
    background: var(--surface);
    box-shadow: 0 8px 24px -8px rgba(0, 33, 71, 0.18), 0 24px 56px -24px rgba(0, 33, 71, 0.2);
    font-size: 13px;
}
.inline-ai:focus {
    outline: none;
}
.inline-ai__head {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 10px;
}
.inline-ai__title {
    font-size: 13.5px;
}
.inline-ai__close {
    margin-left: auto;
    font-size: 16px;
    line-height: 1;
}
.inline-ai__menu {
    list-style: none;
    margin: 0;
    padding: 0;
}
.inline-ai__item {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    width: 100%;
    padding: 7px 8px;
    border: 0;
    border-radius: 4px;
    background: transparent;
    color: inherit;
    font: inherit;
    text-align: start;
    cursor: pointer;
}
.inline-ai__cost {
    flex-shrink: 0;
    font-size: 12px;
}
.inline-ai__item:hover,
.inline-ai__item:focus-visible {
    background: var(--surface-2);
}
.inline-ai__options {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(110px, 1fr));
    gap: 8px;
    margin-bottom: 10px;
}
.inline-ai__field {
    display: flex;
    flex-direction: column;
    gap: 4px;
    min-width: 0;
    font-size: 12.5px;
}
.inline-ai__actions {
    margin-top: 10px;
}
.inline-ai__notice {
    margin: 8px 0 0;
    font-size: 12.5px;
}
.inline-ai__notice p {
    margin: 0 0 6px;
}
</style>
