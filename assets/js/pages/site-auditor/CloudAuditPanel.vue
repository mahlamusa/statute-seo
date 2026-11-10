<template>
    <section class="card cloud-audit" aria-labelledby="statute-cloud-audit-title">
        <div class="cloud-audit__head">
            <div>
                <div class="eyebrow"><Icon name="spark" :size="12" /> {{ __( 'Statute Cloud', 'statute-seo' ) }}</div>
                <h2 id="statute-cloud-audit-title" class="h3 cloud-audit__title">{{ __( 'Authority and backlinks', 'statute-seo' ) }}</h2>
                <p class="dim cloud-audit__lead">
                    {{ __( 'A cloud audit reports your domain authority, backlinks, referring domains and search traffic estimates from third-party SEO data.', 'statute-seo' ) }}
                </p>
            </div>
            <AiActionButton
                :label="__( 'Run cloud audit', 'statute-seo' )"
                :busy-label="__( 'Auditing…', 'statute-seo' )"
                :action="CLOUD_AUDIT_ACTION"
                icon="audit"
                :run="run"
                :loading="pending"
                :disabled="!loaded"
                @error="onError"
            />
        </div>

        <p v-if="pending" class="cloud-audit__notice" role="status">
            <Pill tone="accent">{{ __( 'Running', 'statute-seo' ) }}</Pill>
            {{ __( 'The cloud audit is running. The result appears here when it is ready.', 'statute-seo' ) }}
        </p>
        <p v-else-if="job.status.value === 'timeout'" class="cloud-audit__notice dim" role="status">
            {{ __( 'The cloud audit is taking longer than usual. Reload the page later to see the result.', 'statute-seo' ) }}
        </p>
        <p v-if="errorMessage" class="cloud-audit__notice cloud-audit__error" role="alert">{{ errorMessage }}</p>

        <template v-if="audit">
            <div class="cloud-audit__metrics">
                <div v-for="metric in metrics" :key="metric.key" class="cloud-audit__metric">
                    <div class="eyebrow">{{ metric.label }}</div>
                    <div
                        class="mono cloud-audit__value"
                        :title="metric.reported ? '' : __( 'Not reported by the data provider', 'statute-seo' )"
                    >{{ metric.value }}</div>
                    <div class="dim cloud-audit__hint">{{ metric.hint }}</div>
                </div>
            </div>

            <div v-if="audit.top_pages.length || audit.top_keywords.length" class="cloud-audit__tables">
                <div v-if="audit.top_pages.length">
                    <h3 class="cloud-audit__subhead">{{ __( 'Top pages', 'statute-seo' ) }}</h3>
                    <table class="cloud-audit__table">
                        <thead>
                            <tr>
                                <th>{{ __( 'Page', 'statute-seo' ) }}</th>
                                <th class="cloud-audit__num">{{ __( 'Traffic', 'statute-seo' ) }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="page in audit.top_pages" :key="page.url">
                                <td>
                                    <a v-if="httpUrl(page.url)" :href="httpUrl(page.url)" target="_blank" rel="noopener noreferrer">{{ page.url }}</a>
                                    <span v-else>{{ page.url }}</span>
                                    <div v-if="page.keyword" class="dim cloud-audit__hint">{{ page.keyword }}</div>
                                </td>
                                <td class="cloud-audit__num mono">{{ formatMetric(page.traffic) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-if="audit.top_keywords.length">
                    <h3 class="cloud-audit__subhead">{{ __( 'Top keywords', 'statute-seo' ) }}</h3>
                    <table class="cloud-audit__table">
                        <thead>
                            <tr>
                                <th>{{ __( 'Keyword', 'statute-seo' ) }}</th>
                                <th class="cloud-audit__num">{{ __( 'Position', 'statute-seo' ) }}</th>
                                <th class="cloud-audit__num">{{ __( 'Traffic', 'statute-seo' ) }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(row, idx) in audit.top_keywords" :key="row.keyword + '-' + idx">
                                <td>{{ row.keyword }}</td>
                                <td class="cloud-audit__num mono">{{ formatMetric(row.position) }}</td>
                                <td class="cloud-audit__num mono">{{ formatMetric(row.traffic) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <p v-if="auditedLabel" class="dim cloud-audit__foot">{{ auditedLabel }}</p>
        </template>
        <p v-else-if="loaded && !pending" class="dim cloud-audit__empty">
            {{ __( 'No cloud audit yet.', 'statute-seo' ) }}
        </p>
    </section>
</template>

<script setup>
/**
 * Statute SEO - Cloud audit with authority data on the Site Auditor.
 *
 * Shows the stored site-level cloud audit (authority, backlinks, referring
 * domains, traffic and keyword estimates, top pages and keywords) and the
 * "Run cloud audit" button with its cost. Not connected opens the Connect
 * dialog; too few credits or a plan without the cloud audit opens the
 * credits dialog, so the Site Auditor app mounts both dialogs. A started
 * audit is polled until its webhook result is stored.
 *
 * @since 1.0.0
 */
import { computed, onMounted, ref, watch } from 'vue'
import { __, sprintf } from '@wordpress/i18n'
import AiActionButton from '@/js/components/ai/AiActionButton.vue'
import Icon from '@/js/components/ui/Icon.vue'
import Pill from '@/js/components/ui/Pill.vue'
import { httpUrl } from '@/js/pages/ai/aiCatalog'
import { useJobResult } from '@/js/composables/useJobResult'
import {
    CLOUD_AUDIT_ACTION,
    fetchCloudAudit,
    formatMetric,
    isPending,
    startCloudAudit,
    summaryMetrics,
} from './cloudAudit'

const state = ref(null)
const loaded = ref(false)
const errorMessage = ref('')

const job = useJobResult({
    fetchStatus: fetchCloudAudit,
    isDone: (s) => Boolean(s) && s.status !== 'pending',
    isFailed: () => false,
})

const audit = computed(() => (state.value && state.value.audit) || null)
const metrics = computed(() => summaryMetrics(audit.value))
const pending = computed(() => isPending(state.value) && job.status.value !== 'timeout')

const auditedLabel = computed(() => {
    const date = audit.value && audit.value.audited_at ? new Date(audit.value.audited_at) : null
    if (!date || Number.isNaN(date.getTime())) return ''
    /* translators: %s: date and time of the cloud audit */
    return sprintf( __( 'Audited %s', 'statute-seo' ), date.toLocaleString() )
})

/**
 * Show a state from the server, with its failure message if any.
 *
 * @since 1.0.0
 *
 * @param {Object} next REST state.
 * @returns {void}
 */
function applyState(next) {
    state.value = next
    errorMessage.value = next && next.status === 'failed' ? next.message || '' : ''
    if (isPending(next) && !job.polling.value) job.start()
}

/**
 * Start a cloud audit; cloud errors bubble up to the button's dialogs.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function run() {
    errorMessage.value = ''
    applyState(await startCloudAudit())
}

/**
 * Show an error the cloud dialogs do not handle.
 *
 * @since 1.0.0
 *
 * @param {Error} err Error thrown by the request.
 * @returns {void}
 */
function onError(err) {
    errorMessage.value = (err && err.message) || __( 'The cloud audit could not be started.', 'statute-seo' )
}

watch(job.result, (next) => {
    if (next) applyState(next)
})

watch(job.status, (next) => {
    if (next === 'failed' && job.error.value) errorMessage.value = job.error.value
})

onMounted(async () => {
    try {
        applyState(await fetchCloudAudit())
    } catch {
        errorMessage.value = __( 'Could not load the cloud audit.', 'statute-seo' )
    } finally {
        loaded.value = true
    }
})
</script>

<style scoped>
.cloud-audit {
    margin-top: 24px;
}
.cloud-audit__head {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 16px;
    flex-wrap: wrap;
}
.cloud-audit__title {
    margin: 6px 0;
}
.cloud-audit__lead {
    max-width: 560px;
    margin: 0;
    font-size: 13px;
    line-height: 1.5;
}
.cloud-audit__notice {
    margin: 14px 0 0;
    font-size: 13px;
}
.cloud-audit__error {
    color: var(--red);
}
.cloud-audit__metrics {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 18px;
    margin-top: 20px;
}
.cloud-audit__value {
    font-size: 26px;
    font-weight: 600;
    letter-spacing: -0.02em;
    margin: 4px 0;
}
.cloud-audit__hint {
    font-size: 12px;
}
.cloud-audit__tables {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 24px;
    margin-top: 24px;
}
.cloud-audit__subhead {
    font-size: 13px;
    font-weight: 600;
    margin: 0 0 8px;
}
.cloud-audit__table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
}
.cloud-audit__table th,
.cloud-audit__table td {
    padding: 8px 6px;
    border-bottom: 1px solid var(--line);
    text-align: left;
    vertical-align: top;
    word-break: break-word;
}
.cloud-audit__table th {
    font-weight: 500;
    color: var(--ink-3);
}
.cloud-audit__num {
    text-align: right !important;
    white-space: nowrap;
}
.cloud-audit__foot,
.cloud-audit__empty {
    margin: 16px 0 0;
    font-size: 12.5px;
}
</style>
