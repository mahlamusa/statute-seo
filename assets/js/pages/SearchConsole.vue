<template>
    <AppTopbar v-if="standalone" :breadcrumb-current="__( 'Search Console', 'statute-seo' )" />

    <div :class="standalone ? 'page fade-in' : 'fade-in'">
        <!-- Error toast -->
        <div v-if="error" class="card" style="margin-bottom: 24px;">
            <div class="issue">
                <div class="issue__sev issue__sev--critical"><Icon name="warn" :size="16" /></div>
                <div>
                    <div class="issue__title">{{ __( 'Something went wrong', 'statute-seo' ) }}</div>
                    <div class="issue__desc">{{ error }}</div>
                </div>
                <button class="btn btn--ghost btn--sm" type="button" @click="loadStatus">
                    <Icon name="refresh" :size="13" /> {{ __( 'Retry', 'statute-seo' ) }}
                </button>
            </div>
        </div>

        <!-- Loading state -->
        <div v-if="loading" class="card" style="text-align: center; padding: 36px;">
            <Icon name="refresh" :size="18" />
            <div style="margin-top: 8px;">{{ __( 'Loading…', 'statute-seo' ) }}</div>
        </div>

        <!-- State 0: Statute Cloud not connected. Search Console data is fetched
             through Statute Cloud, so the site has to be connected first. -->
        <template v-else-if="!cloudConnected">
            <div class="card card--lg" style="text-align: center; padding: 56px 36px;">
                <div style="margin-bottom: 16px; display: inline-flex;">
                    <Pill tone="gold">{{ __( 'Statute Cloud connection required', 'statute-seo' ) }}</Pill>
                </div>
                <div class="h2" style="margin: 12px 0 8px;">
                    {{ __( 'Connect Statute Cloud first', 'statute-seo' ) }}
                </div>
                <p class="dim" style="max-width: 560px; margin: 0 auto 24px; font-size: 14px;">
                    {{ __( 'Search Console data is fetched through Statute Cloud. Connect your site to Statute Cloud, then connect your Google Search Console property.', 'statute-seo' ) }}
                </p>
                <button class="btn btn--accent" type="button" :disabled="cloudConnecting" @click="onConnectCloud">
                    <Icon v-if="cloudConnecting" name="refresh" :size="13" />
                    {{ cloudConnecting ? __( 'Opening Statute Cloud…', 'statute-seo' ) : __( 'Connect Statute Cloud', 'statute-seo' ) }}
                </button>
            </div>
        </template>

        <!-- State 1: Not connected -->
        <template v-else-if="!status.connected">
            <div class="card card--lg" style="text-align: center; padding: 56px 36px;">
                <div style="margin-bottom: 16px; display: inline-flex;">
                    <Pill tone="gold">{{ __( 'Not connected', 'statute-seo' ) }}</Pill>
                </div>
                <div class="h2" style="margin: 12px 0 8px;">
                    {{ __( 'Connect Google Search Console', 'statute-seo' ) }}
                </div>
                <p class="dim" style="max-width: 560px; margin: 0 auto 24px; font-size: 14px;">
                    {{ __( 'Surface clicks, impressions, top queries, top pages, and index coverage from your Search Console property — right inside WordPress. No client-side keys to manage.', 'statute-seo' ) }}
                </p>
                <button class="btn btn--accent" type="button" :disabled="connecting" @click="onConnect">
                    <Icon v-if="connecting" name="refresh" :size="13" />
                    {{ connecting ? __( 'Opening Google…', 'statute-seo' ) : __( 'Connect Google Search Console', 'statute-seo' ) }}
                </button>
            </div>
        </template>

        <!-- State 2 & 3: Connected -->
        <template v-else>
            <!-- Header card -->
            <div class="card" style="margin-bottom: 16px;">
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <div>
                        <Pill tone="green">{{ __( 'Connected', 'statute-seo' ) }}</Pill>
                        <span class="dim" style="margin-left: 12px; font-size: 13px;">{{ status.account_email }}</span>
                    </div>
                    <div style="display: flex; gap: 8px;">
                        <button class="btn btn--ghost btn--sm" type="button" :disabled="refreshing" @click="onRefresh">
                            <Icon name="refresh" :size="13" />
                            {{ refreshing ? __( 'Refreshing…', 'statute-seo' ) : __( 'Refresh data', 'statute-seo' ) }}
                        </button>
                        <button class="btn btn--ghost btn--sm" type="button" :disabled="disconnecting" @click="onDisconnect">
                            {{ __( 'Disconnect', 'statute-seo' ) }}
                        </button>
                    </div>
                </div>
            </div>

            <!-- Property selector when no property is selected yet -->
            <div v-if="!status.property" class="card" style="margin-bottom: 16px;">
                <div class="h3" style="margin-bottom: 12px;">{{ __( 'Choose a property to monitor', 'statute-seo' ) }}</div>
                <p v-if="propertyCleared" class="dim" style="margin: 0 0 12px; font-size: 13px;">
                    {{ __( 'Statute Cloud has no Search Console property for this site, so the dashboard is paused until you choose one.', 'statute-seo' ) }}
                </p>
                <select v-model="selectedProperty" class="input" style="margin-bottom: 12px;">
                    <option v-for="p in status.properties" :key="p.siteUrl" :value="p.siteUrl" :disabled="isNotCovering(p)">
                        {{ p.siteUrl }} ({{ p.permissionLevel }}){{ isNotCovering(p) ? ' — ' + __( 'does not cover this site', 'statute-seo' ) : '' }}
                    </option>
                </select>
                <button class="btn btn--accent" type="button" :disabled="!selectedProperty || saving" @click="onSelectProperty">
                    {{ __( 'Confirm', 'statute-seo' ) }}
                </button>
            </div>

            <!-- Dashboard when property is set -->
            <template v-else>
                <!-- Date range pills -->
                <div class="card" style="margin-bottom: 16px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
                        <div>
                            <div class="dim" style="font-size: 12px; margin-bottom: 4px;">{{ __( 'Showing data for', 'statute-seo' ) }}</div>
                            <div class="mono" style="font-size: 13px;">{{ status.property }}</div>
                        </div>
                        <div style="display: flex; gap: 6px;">
                            <button
                                v-for="preset in PRESETS"
                                :key="preset.days"
                                type="button"
                                :class="['btn', 'btn--sm', preset.days === activeDays ? 'btn--accent' : 'btn--ghost']"
                                @click="setDateRange(preset.days)"
                            >
                                {{ preset.label }}
                            </button>
                        </div>
                    </div>
                    <div v-if="status.last_synced_at" class="dim" style="font-size: 11px; margin-top: 8px;">
                        {{ __( 'Last sync:', 'statute-seo' ) }} {{ relativeTime( status.last_synced_at ) }}
                    </div>
                </div>

                <!-- KPI cards -->
                <div class="kpi-grid">
                    <div v-for="kpi in kpis" :key="kpi.label" class="card">
                        <div class="dim" style="font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px;">{{ kpi.label }}</div>
                        <div style="font-size: 28px; font-weight: 600; margin-top: 6px;">{{ kpi.value }}</div>
                    </div>
                </div>

                <!-- Top Queries -->
                <div class="card" style="margin-top: 16px;">
                    <div style="display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 12px;">
                        <div class="h3">{{ __( 'Top queries', 'statute-seo' ) }}</div>
                    </div>
                    <div v-if="queriesLoading" class="dim" style="padding: 12px 0;">{{ __( 'Loading…', 'statute-seo' ) }}</div>
                    <table v-else-if="queries.length" class="audit-table">
                        <thead>
                            <tr>
                                <th>{{ __( 'Query', 'statute-seo' ) }}</th>
                                <th style="width: 100px; text-align: right;">{{ __( 'Clicks', 'statute-seo' ) }}</th>
                                <th style="width: 110px; text-align: right;">{{ __( 'Impressions', 'statute-seo' ) }}</th>
                                <th style="width: 80px; text-align: right;">{{ __( 'CTR', 'statute-seo' ) }}</th>
                                <th style="width: 80px; text-align: right;">{{ __( 'Position', 'statute-seo' ) }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(row, idx) in queries" :key="idx">
                                <td>{{ row.keys[0] }}</td>
                                <td style="text-align: right;">{{ row.clicks }}</td>
                                <td style="text-align: right;">{{ row.impressions }}</td>
                                <td style="text-align: right;">{{ formatCtr( row.ctr ) }}</td>
                                <td style="text-align: right;">{{ row.position.toFixed( 1 ) }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <div v-else class="dim" style="padding: 12px 0;">{{ __( 'No query data yet.', 'statute-seo' ) }}</div>
                </div>

                <!-- Top Pages -->
                <div class="card" style="margin-top: 16px;">
                    <div class="h3" style="margin-bottom: 12px;">{{ __( 'Top pages', 'statute-seo' ) }}</div>
                    <div v-if="pagesLoading" class="dim" style="padding: 12px 0;">{{ __( 'Loading…', 'statute-seo' ) }}</div>
                    <table v-else-if="pages.length" class="audit-table">
                        <thead>
                            <tr>
                                <th>{{ __( 'Page', 'statute-seo' ) }}</th>
                                <th style="width: 100px; text-align: right;">{{ __( 'Clicks', 'statute-seo' ) }}</th>
                                <th style="width: 110px; text-align: right;">{{ __( 'Impressions', 'statute-seo' ) }}</th>
                                <th style="width: 80px; text-align: right;">{{ __( 'CTR', 'statute-seo' ) }}</th>
                                <th style="width: 80px; text-align: right;">{{ __( 'Position', 'statute-seo' ) }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(row, idx) in pages" :key="idx">
                                <td class="mono" style="font-size: 12px; word-break: break-all;">{{ row.keys[0] }}</td>
                                <td style="text-align: right;">{{ row.clicks }}</td>
                                <td style="text-align: right;">{{ row.impressions }}</td>
                                <td style="text-align: right;">{{ formatCtr( row.ctr ) }}</td>
                                <td style="text-align: right;">{{ row.position.toFixed( 1 ) }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <div v-else class="dim" style="padding: 12px 0;">{{ __( 'No page data yet.', 'statute-seo' ) }}</div>
                </div>

                <!-- Index Coverage -->
                <div class="card" style="margin-top: 16px;">
                    <div class="h3" style="margin-bottom: 4px;">{{ __( 'Index coverage', 'statute-seo' ) }}</div>
                    <div class="dim" style="font-size: 11px; margin-bottom: 12px;">
                        {{ __( 'Sample-based, refreshed daily.', 'statute-seo' ) }}
                    </div>
                    <div v-if="coverageLoading" class="dim">{{ __( 'Loading…', 'statute-seo' ) }}</div>
                    <template v-else-if="coverage">
                        <div class="kpi-grid">
                            <div class="card card--inset"><div class="dim" style="font-size: 11px;">{{ __( 'Indexed', 'statute-seo' ) }}</div><div style="font-size: 22px; font-weight: 600;">{{ coverage.indexed }}</div></div>
                            <div class="card card--inset"><div class="dim" style="font-size: 11px;">{{ __( 'Errors', 'statute-seo' ) }}</div><div style="font-size: 22px; font-weight: 600;">{{ coverage.error }}</div></div>
                            <div class="card card--inset"><div class="dim" style="font-size: 11px;">{{ __( 'Warnings', 'statute-seo' ) }}</div><div style="font-size: 22px; font-weight: 600;">{{ coverage.warning }}</div></div>
                            <div class="card card--inset"><div class="dim" style="font-size: 11px;">{{ __( 'Excluded', 'statute-seo' ) }}</div><div style="font-size: 22px; font-weight: 600;">{{ coverage.excluded }}</div></div>
                        </div>
                        <table v-if="coverage.errors && coverage.errors.length" class="audit-table" style="margin-top: 12px;">
                            <thead>
                                <tr>
                                    <th>{{ __( 'URL', 'statute-seo' ) }}</th>
                                    <th style="width: 180px;">{{ __( 'Reason', 'statute-seo' ) }}</th>
                                    <th style="width: 120px;">{{ __( 'Last crawl', 'statute-seo' ) }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(err, idx) in coverage.errors" :key="idx">
                                    <td class="mono" style="font-size: 12px; word-break: break-all;">{{ err.url }}</td>
                                    <td>{{ err.reason }}</td>
                                    <td>{{ err.last_crawl }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </template>
                    <div v-else class="dim">{{ __( 'No coverage data yet.', 'statute-seo' ) }}</div>
                </div>
            </template>
        </template>
    </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { __, sprintf, _n } from '@wordpress/i18n'
import api from '@/js/api'
import AppTopbar from '@/js/components/AppTopbar.vue'
import Icon from '@/js/components/ui/Icon.vue'
import Pill from '@/js/components/ui/Pill.vue'
import { startCloudConnect } from '@/js/cloud/cloudContext'
import { defaultProperty, isNotCovering, needsStatusReload, selectPropertyErrorMessage } from '@/js/cloud/searchConsole'

defineProps({
    standalone: { type: Boolean, default: false },
})

const PRESETS = [
    { days: 7,   label: __( 'Last 7 days', 'statute-seo' ) },
    { days: 28,  label: __( 'Last 28 days', 'statute-seo' ) },
    { days: 90,  label: __( 'Last 3 months', 'statute-seo' ) },
    { days: 180, label: __( 'Last 6 months', 'statute-seo' ) },
]

const status = reactive({
    connected: false,
    account_email: null,
    property: null,
    properties: [],
    last_synced_at: null,
})

const loading = ref(true)
const error = ref('')
const cloudConnected = Boolean((window.statuteSeoConfig || {}).cloudConnected)
const cloudConnecting = ref(false)
const connecting = ref(false)
const disconnecting = ref(false)
const refreshing = ref(false)
const saving = ref(false)
const selectedProperty = ref(null)
const propertyCleared = ref(false)
let statusChanged = false

const activeDays = ref(28)
const totals = ref(null)
const totalsLoading = ref(false)
const queries = ref([])
const queriesLoading = ref(false)
const pages = ref([])
const pagesLoading = ref(false)
const coverage = ref(null)
const coverageLoading = ref(false)

const kpis = computed(() => {
    const t = totals.value || { clicks: 0, impressions: 0, ctr: 0, position: 0 }
    return [
        { label: __( 'Clicks', 'statute-seo' ),      value: (t.clicks || 0).toLocaleString() },
        { label: __( 'Impressions', 'statute-seo' ), value: (t.impressions || 0).toLocaleString() },
        { label: __( 'Avg CTR', 'statute-seo' ),     value: formatCtr(t.ctr) },
        { label: __( 'Avg position', 'statute-seo' ), value: (t.position || 0).toFixed(1) },
    ]
})

function formatCtr(ctr) {
    if (!ctr) return '0%'
    return (ctr * 100).toFixed(1) + '%'
}

function relativeTime(unixSeconds) {
    if (!unixSeconds) return ''
    const diff = Math.max(0, Math.floor(Date.now() / 1000) - unixSeconds)
    if (diff < 60) return sprintf( _n( '%d second ago', '%d seconds ago', diff, 'statute-seo' ), diff )
    const mins = Math.floor(diff / 60)
    if (mins < 60) return sprintf( _n( '%d minute ago', '%d minutes ago', mins, 'statute-seo' ), mins )
    const hours = Math.floor(mins / 60)
    if (hours < 24) return sprintf( _n( '%d hour ago', '%d hours ago', hours, 'statute-seo' ), hours )
    const days = Math.floor(hours / 24)
    return sprintf( _n( '%d day ago', '%d days ago', days, 'statute-seo' ), days )
}

function dateRangeForDays(days) {
    const end = new Date()
    const start = new Date()
    start.setDate(start.getDate() - days)
    return {
        start_date: start.toISOString().slice(0, 10),
        end_date:   end.toISOString().slice(0, 10),
    }
}

async function loadStatus() {
    loading.value = true
    error.value = ''
    try {
        const { data } = await api.get('/gsc/status')
        Object.assign(status, data)
        selectedProperty.value = status.property || defaultProperty(status.properties)
        if (status.connected && status.property) {
            await loadDashboard()
        }
    } catch (e) {
        error.value = (e?.response?.data?.message) || __( 'Could not load Search Console status.', 'statute-seo' )
    } finally {
        loading.value = false
    }
}

async function loadDashboard() {
    await Promise.all([loadTotals(), loadQueries(), loadPages(), loadCoverage()])
    await reloadStatusIfChanged()
}

/**
 * Remember a dashboard failure that changed the Search Console status on the server.
 *
 * @since 1.0.0
 *
 * @param {Object} e Axios error.
 * @returns {void}
 */
function noteDashboardError(e) {
    if (needsStatusReload(e)) statusChanged = true
}

/**
 * Reload the status once after the dashboard calls, when one of them changed it.
 *
 * The server has already cleared the property or the connection, so the
 * reload shows the property picker or the connect button and does not load
 * the dashboard again.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function reloadStatusIfChanged() {
    if (!statusChanged) return
    statusChanged = false
    propertyCleared.value = true
    await loadStatus()
}

async function loadTotals() {
    totalsLoading.value = true
    try {
        const range = dateRangeForDays(activeDays.value)
        const { data } = await api.get('/gsc/performance', { params: { ...range, dimension: 'totals', row_limit: 1 } })
        const row = Array.isArray(data?.rows) && data.rows.length > 0 ? data.rows[0] : null
        totals.value = row ? {
            clicks:      row.clicks      || 0,
            impressions: row.impressions || 0,
            ctr:         row.ctr         || 0,
            position:    row.position    || 0,
        } : null
    } catch (e) {
        noteDashboardError(e)
        totals.value = null
    } finally {
        totalsLoading.value = false
    }
}

async function loadQueries() {
    queriesLoading.value = true
    try {
        const range = dateRangeForDays(activeDays.value)
        const { data } = await api.get('/gsc/performance', { params: { ...range, dimension: 'query', row_limit: 10 } })
        queries.value = Array.isArray(data?.rows) ? data.rows : []
    } catch (e) {
        noteDashboardError(e)
        queries.value = []
    } finally {
        queriesLoading.value = false
    }
}

async function loadPages() {
    pagesLoading.value = true
    try {
        const range = dateRangeForDays(activeDays.value)
        const { data } = await api.get('/gsc/performance', { params: { ...range, dimension: 'page', row_limit: 10 } })
        pages.value = Array.isArray(data?.rows) ? data.rows : []
    } catch (e) {
        noteDashboardError(e)
        pages.value = []
    } finally {
        pagesLoading.value = false
    }
}

async function loadCoverage() {
    coverageLoading.value = true
    try {
        const { data } = await api.get('/gsc/coverage')
        coverage.value = data?.coverage || null
    } catch (e) {
        noteDashboardError(e)
        coverage.value = null
    } finally {
        coverageLoading.value = false
    }
}

async function setDateRange(days) {
    activeDays.value = days
    await Promise.all([loadTotals(), loadQueries(), loadPages()])
    await reloadStatusIfChanged()
}

async function onConnect() {
    connecting.value = true
    try {
        const { data } = await api.post('/gsc/connect')
        if (data?.authorize_url) {
            window.location.href = data.authorize_url
        }
    } catch (e) {
        error.value = (e?.response?.data?.message) || __( 'Could not start the connection flow.', 'statute-seo' )
        connecting.value = false
    }
}

/**
 * Start the Statute Cloud OAuth flow and return to this page afterwards.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function onConnectCloud() {
    cloudConnecting.value = true
    error.value = ''
    try {
        await startCloudConnect()
        // On success the helper redirects; we never reach here.
    } catch {
        error.value = __( 'Could not start the Statute Cloud connection.', 'statute-seo' )
        cloudConnecting.value = false
    }
}

/**
 * Read the Statute Cloud OAuth callback flags, then drop them so a reload does not repeat them.
 *
 * The error text comes from the URL, so it is shown as plain text behind a
 * fixed lead-in and never as HTML.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function handleCloudCallbackParams() {
    const params = new URLSearchParams(window.location.search)
    if (!params.has('cloud_connected') && !params.has('cloud_error')) return

    if (params.get('cloud_error')) {
        /* translators: %s: reason Statute Cloud gave for not connecting */
        error.value = sprintf( __( 'Statute Cloud did not connect: %s', 'statute-seo' ), params.get('cloud_error') )
    }

    params.delete('cloud_connected')
    params.delete('cloud_error')
    const query = params.toString()
    window.history.replaceState(null, '', window.location.pathname + (query ? '?' + query : '') + window.location.hash)
}

async function onSelectProperty() {
    saving.value = true
    try {
        await api.post('/gsc/property', { site_url: selectedProperty.value })
        propertyCleared.value = false
        await loadStatus()
    } catch (e) {
        error.value = selectPropertyErrorMessage(e)
    } finally {
        saving.value = false
    }
}

async function onRefresh() {
    refreshing.value = true
    try {
        await api.post('/gsc/refresh')
        await loadDashboard()
    } catch (e) {
        error.value = (e?.response?.data?.message) || __( 'Could not refresh.', 'statute-seo' )
    } finally {
        refreshing.value = false
    }
}

async function onDisconnect() {
    if (!window.confirm(__( 'Disconnect Google Search Console? All cached data will be cleared.', 'statute-seo' ))) {
        return
    }
    disconnecting.value = true
    try {
        await api.delete('/gsc/disconnect')
        await loadStatus()
    } catch (e) {
        error.value = (e?.response?.data?.message) || __( 'Could not disconnect.', 'statute-seo' )
    } finally {
        disconnecting.value = false
    }
}

onMounted(async () => {
    handleCloudCallbackParams()
    const callbackError = error.value
    await loadStatus()
    if (callbackError && !error.value) error.value = callbackError
})
</script>

<style scoped>
.kpi-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
    gap: 12px;
}
.card--inset {
    padding: 12px 14px;
}
.audit-table {
    width: 100%;
    border-collapse: collapse;
}
.audit-table th,
.audit-table td {
    padding: 8px 10px;
    border-bottom: 1px solid rgba(0, 0, 0, 0.06);
    text-align: left;
    font-size: 13px;
}
.audit-table th {
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: rgba(0, 0, 0, 0.6);
}
</style>
