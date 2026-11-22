<template>
    <AModal
        :open="runId > 0"
        :width="720"
        :footer="null"
        :title="null"
        :closable="false"
        wrap-class-name="statute-seo-run-detail"
        :get-container="dialogLayer"
        :wrap-props="{ 'aria-labelledby': titleId }"
        @cancel="emit('close')"
    >
        <div class="statute-seo-app-container run-detail">
            <header class="run-detail__head">
                <div>
                    <div class="eyebrow">{{ run ? kindLabel(run.kind) : __( 'Content AI history', 'statute-seo' ) }}</div>
                    <h2 :id="titleId" class="run-detail__title">{{ run ? (toolLabel(run.tool) || kindLabel(run.kind)) : __( 'Loading…', 'statute-seo' ) }}</h2>
                </div>
                <button type="button" class="btn btn--ghost btn--sm" :aria-label="__( 'Close', 'statute-seo' )" @click="emit('close')">
                    <Icon name="x" :size="14" />
                </button>
            </header>

            <p v-if="error" class="run-detail__error" role="alert">{{ error }}</p>

            <template v-else-if="run">
                <dl class="run-detail__meta">
                    <div><dt>{{ __( 'Date', 'statute-seo' ) }}</dt><dd>{{ run.date }}</dd></div>
                    <div v-if="run.user_name"><dt>{{ __( 'User', 'statute-seo' ) }}</dt><dd>{{ run.user_name }}</dd></div>
                    <div><dt>{{ __( 'Status', 'statute-seo' ) }}</dt><dd>{{ statusLabel(run.status) }}</dd></div>
                    <div><dt>{{ __( 'Quality', 'statute-seo' ) }}</dt><dd>{{ run.tier === 'premium' ? __( 'Premium', 'statute-seo' ) : __( 'Standard', 'statute-seo' ) }}</dd></div>
                    <div v-if="run.language"><dt>{{ __( 'Language', 'statute-seo' ) }}</dt><dd>{{ run.language }}</dd></div>
                    <div><dt>{{ __( 'Words', 'statute-seo' ) }}</dt><dd class="mono">{{ run.words }}</dd></div>
                    <div><dt>{{ __( 'Credits', 'statute-seo' ) }}</dt><dd class="mono">{{ run.credits }}</dd></div>
                    <div v-if="run.post_id"><dt>{{ __( 'Post', 'statute-seo' ) }}</dt><dd>{{ run.post_title || sprintf( /* translators: %d: post ID. */ __( 'Post #%d', 'statute-seo' ), run.post_id ) }}</dd></div>
                </dl>

                <div v-if="inputRows.length" class="run-detail__section">
                    <div class="eyebrow">{{ __( 'What was asked', 'statute-seo' ) }}</div>
                    <dl class="run-detail__input">
                        <div v-for="row in inputRows" :key="row.key"><dt>{{ row.key }}</dt><dd>{{ row.value }}</dd></div>
                    </dl>
                </div>

                <div class="run-detail__section">
                    <div class="eyebrow">{{ __( 'What the AI wrote', 'statute-seo' ) }}</div>
                    <!-- eslint-disable-next-line vue/no-v-html -- Sanitized on save and again here with the insertion allow list. -->
                    <div v-if="outputHtml" class="run-detail__output" v-html="outputHtml" />
                    <p v-else class="dim">{{ __( 'This run has no text.', 'statute-seo' ) }}</p>
                </div>

                <div v-if="run.sources && run.sources.length" class="run-detail__section">
                    <div class="eyebrow">{{ __( 'Sources', 'statute-seo' ) }}</div>
                    <ul class="run-detail__sources">
                        <li v-for="source in run.sources" :key="source.url">
                            <a :href="source.url" target="_blank" rel="noopener noreferrer">{{ source.title || source.url }}</a>
                        </li>
                    </ul>
                </div>

                <div class="row run-detail__actions">
                    <button type="button" class="btn btn--sm" :disabled="!outputHtml" @click="copy">
                        {{ copied ? __( 'Copied', 'statute-seo' ) : __( 'Copy text', 'statute-seo' ) }}
                    </button>
                    <a v-if="run.edit_link" class="btn btn--ghost btn--sm" :href="run.edit_link">{{ __( 'Open the post', 'statute-seo' ) }}</a>
                    <a v-else-if="run.view_link" class="btn btn--ghost btn--sm" :href="run.view_link" target="_blank" rel="noopener noreferrer">{{ __( 'View the post', 'statute-seo' ) }}</a>
                </div>
                <p v-if="copyError" class="run-detail__error" role="alert">{{ copyError }}</p>
            </template>

            <p v-else class="dim" role="status">{{ __( 'Loading…', 'statute-seo' ) }}</p>
        </div>
    </AModal>
</template>

<script setup>
/**
 * Statute SEO - One Content AI run from the history, in a dialog.
 *
 * Loads the run by ID and shows when and how it ran, what was asked, the
 * text the AI wrote (sanitized with the same allow list as an insert), the
 * sources of an article, and buttons to copy the text and open the post.
 * Used by the AI page History tab and the drawer's post history.
 *
 * @since 1.0.0
 */
import { computed, inject, ref, watch } from 'vue'
import { __, sprintf } from '@wordpress/i18n'
import { Modal as AModal } from 'ant-design-vue'
import Icon from '@/js/components/ui/Icon.vue'
import { sanitizeHtml } from '@/js/writing/sanitizeHtml'
import { outputToHtml } from '@/js/writing/outputHtml'
import { getRun, kindLabel, outputText, statusLabel, toolLabel } from '@/js/writing/historyApi'
import { DIALOG_CONTAINER, overlayLayer } from '@/js/lib/overlayLayer'

const props = defineProps({
    /** Run to show; 0 closes the dialog. */
    runId: { type: Number, default: 0 },
})

const emit = defineEmits(['close'])

// Names the dialog for screen readers.
const titleId = `statute-seo-run-detail-${Math.random().toString(36).slice(2)}`

// Renders in the dialog layer, so it opens over the SEO drawer's Write tab.
// The SEO drawer provides a host inside its root, where its styles apply; elsewhere the body-level dialog layer.
const dialogLayer = inject(DIALOG_CONTAINER, () => overlayLayer('dialog'), false)

const run = ref(null)
const error = ref('')
const copied = ref(false)
const copyError = ref('')

const outputHtml = computed(() => {
    if (!run.value) return ''
    try {
        return sanitizeHtml(outputToHtml(run.value.output))
    } catch {
        return ''
    }
})

const inputRows = computed(() => {
    const input = run.value && run.value.input && typeof run.value.input === 'object' ? run.value.input : {}
    return Object.keys(input)
        .filter((key) => input[key] !== '' && input[key] !== null && typeof input[key] !== 'object')
        .map((key) => ({ key: key.replace(/_/g, ' '), value: String(input[key]) }))
})

watch(
    () => props.runId,
    async (id) => {
        run.value = null
        error.value = ''
        copied.value = false
        copyError.value = ''
        if (!id) return
        try {
            const loaded = await getRun(id)
            if (props.runId === id) run.value = loaded
        } catch (e) {
            if (props.runId === id) error.value = e.message || __( 'Could not load this run.', 'statute-seo' )
        }
    },
    { immediate: true }
)

/**
 * Copy the run's text to the clipboard.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function copy() {
    copyError.value = ''
    try {
        await navigator.clipboard.writeText(outputText(outputHtml.value))
        copied.value = true
    } catch {
        copyError.value = __( 'Could not copy the text.', 'statute-seo' )
    }
}
</script>

<style scoped>
.run-detail {
    padding: 20px 22px;
}
.run-detail__head {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 14px;
}
.run-detail__title {
    margin: 4px 0 0;
    font-size: 18px;
}
.run-detail__meta,
.run-detail__input {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
    gap: 8px 16px;
    margin: 0 0 16px;
    font-size: 13px;
}
.run-detail__input {
    grid-template-columns: minmax(0, 1fr);
}
.run-detail__meta dt,
.run-detail__input dt {
    color: var(--ink-3, #6b7280);
    font-size: 11.5px;
    text-transform: capitalize;
}
.run-detail__meta dd,
.run-detail__input dd {
    margin: 0;
    overflow-wrap: anywhere;
}
.run-detail__section {
    margin-bottom: 16px;
}
.run-detail__output {
    max-height: 50vh;
    overflow: auto;
    padding: 12px 14px;
    border: 1px solid var(--line);
    border-radius: 8px;
    font-size: 14px;
    line-height: 1.6;
}
.run-detail__sources {
    margin: 6px 0 0;
    padding-left: 18px;
    font-size: 13px;
}
.run-detail__actions {
    gap: 8px;
    flex-wrap: wrap;
}
.run-detail__error {
    color: var(--red);
    font-size: 13px;
}
</style>
