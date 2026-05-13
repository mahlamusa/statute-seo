<template>
  <div class="logs fade-in">

    <!-- Filters bar -->
    <div class="card" style="margin-bottom: 16px; padding: 14px 22px;">
      <div class="row" style="gap: 12px; flex-wrap: wrap; align-items: center;">

        <!-- Action filter -->
        <select v-model="filterAction" class="select" style="max-width: 180px;">
          <option value="">{{ __( 'All actions', 'statute-seo' ) }}</option>
          <option v-for="a in actionOptions" :key="a" :value="a">{{ formatAction(a) }}</option>
        </select>

        <!-- Status filter -->
        <select v-model="filterStatus" class="select" style="max-width: 160px;">
          <option value="">{{ __( 'All statuses', 'statute-seo' ) }}</option>
          <option v-for="s in statusOptions" :key="s" :value="s">{{ s }}</option>
        </select>

        <!-- Date from -->
        <input
          v-model="filterDateFrom"
          type="date"
          class="input"
          style="max-width: 160px;"
          :aria-label="__( 'Start date', 'statute-seo' )"
        />

        <!-- Date to -->
        <input
          v-model="filterDateTo"
          type="date"
          class="input"
          style="max-width: 160px;"
          :aria-label="__( 'End date', 'statute-seo' )"
        />

        <!-- Auto-refresh -->
        <label style="display: flex; align-items: center; gap: 8px; font-size: 13px; cursor: pointer; margin-left: auto;">
          <a-switch v-model:checked="autoRefresh" size="small" :aria-label="__( 'Toggle auto-refresh', 'statute-seo' )" />
          <span class="dim">{{ __( 'Auto-refresh', 'statute-seo' ) }}</span>
        </label>

        <!-- Cleanup button -->
        <div ref="cleanupWrapRef" style="position: relative;">
          <button
            class="btn btn--ghost btn--sm"
            :disabled="cleaning"
            @click="showCleanupMenu = !showCleanupMenu"
          >
            <Icon name="trash" :size="12" />
            {{ cleaning ? __( 'Cleaning…', 'statute-seo' ) : __( 'Clear old logs', 'statute-seo' ) }}
            <Icon name="chevron-down" :size="10" />
          </button>
          <div
            v-if="showCleanupMenu"
            style="position: absolute; right: 0; top: calc(100% + 4px); background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius-sm); box-shadow: 0 4px 16px rgba(0,0,0,.1); z-index: 100; min-width: 220px;"
          >
            <button class="cleanup-menu-item" @click="openCleanup(7)">{{ __( 'Remove entries older than 7 days', 'statute-seo' ) }}</button>
            <button class="cleanup-menu-item" @click="openCleanup(30)">{{ __( 'Remove entries older than 30 days', 'statute-seo' ) }}</button>
            <button class="cleanup-menu-item" @click="openCleanup(90)">{{ __( 'Remove entries older than 90 days', 'statute-seo' ) }}</button>
            <hr style="margin: 4px 0; border: none; border-top: 1px solid var(--line);" />
            <button class="cleanup-menu-item cleanup-menu-item--danger" @click="openCleanup(null)">{{ __( 'Clear all logs…', 'statute-seo' ) }}</button>
          </div>
        </div>

      </div>
    </div>

    <!-- Error state -->
    <div v-if="fetchError && !loading" class="card" style="padding: 32px; text-align: center;">
      <Icon name="warn" :size="32" style="color: var(--red); margin-bottom: 12px;" />
      <div class="h2" style="margin-bottom: 8px;">{{ __( 'Failed to load logs', 'statute-seo' ) }}</div>
      <div class="dim" style="margin-bottom: 16px;">{{ __( 'Something went wrong while fetching log data.', 'statute-seo' ) }}</div>
      <button class="btn btn--primary btn--sm" @click="fetchLogs">{{ __( 'Retry', 'statute-seo' ) }}</button>
    </div>

    <!-- Desktop table -->
    <div v-if="!fetchError" class="logs-table-view">
      <div class="card" style="padding: 0; overflow: hidden;">
        <div style="overflow-x: auto;">
          <table class="table" style="width: 100%;">
            <thead>
              <tr>
                <th style="width: 160px;">{{ __( 'Action', 'statute-seo' ) }}</th>
                <th style="width: 110px;">{{ __( 'Status', 'statute-seo' ) }}</th>
                <th style="width: 160px;">{{ __( 'Time', 'statute-seo' ) }}</th>
                <th>{{ __( 'Data', 'statute-seo' ) }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="loading">
                <td colspan="4" style="text-align: center; padding: 32px;" class="dim">{{ __( 'Loading…', 'statute-seo' ) }}</td>
              </tr>
              <template v-else>
                <tr v-for="log in paginatedDesktopLogs" :key="log.timestamp">
                  <td>
                    <span style="display: flex; align-items: center; gap: 6px;">
                      <component :is="actionIcon(log.action)" :style="{ color: actionColor(log.action) }" />
                      {{ formatAction(log.action) }}
                    </span>
                  </td>
                  <td>
                    <Pill :tone="statusTone(log.status)">{{ log.status }}</Pill>
                  </td>
                  <td>
                    <span :title="log.timestamp" class="dim" style="font-size: 12.5px;">{{ relativeTime(log.timestamp) }}</span>
                  </td>
                  <td>
                    <span class="dim" style="font-size: 12.5px;">{{ formatData(log.data) }}</span>
                  </td>
                </tr>
                <tr v-if="!filteredLogs.length">
                  <td colspan="4" style="text-align: center; padding: 32px;" class="dim">{{ __( 'No logs yet.', 'statute-seo' ) }}</td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>

        <!-- Pagination -->
        <div
          v-if="filteredLogs.length > desktopPageSize"
          class="row"
          style="padding: 12px 22px; gap: 8px; border-top: 1px solid var(--line); justify-content: space-between; align-items: center;"
        >
          <span class="dim" style="font-size: 12.5px;">
            {{
              /* translators: %d: number of log entries */
              sprintf( _n( '%d entry', '%d entries', filteredLogs.length, 'statute-seo' ), filteredLogs.length )
            }}
          </span>
          <div class="row" style="gap: 6px;">
            <button
              class="btn btn--ghost btn--sm"
              :disabled="desktopPage <= 1"
              @click="desktopPage--"
            >
              {{ __( 'Prev', 'statute-seo' ) }}
            </button>
            <span class="dim" style="font-size: 13px; padding: 0 6px;">
              {{ desktopPage }} / {{ totalDesktopPages }}
            </span>
            <button
              class="btn btn--ghost btn--sm"
              :disabled="desktopPage >= totalDesktopPages"
              @click="desktopPage++"
            >
              {{ __( 'Next', 'statute-seo' ) }}
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Mobile card view -->
    <div v-if="!fetchError" class="logs-card-view">
      <div v-if="loading" style="padding: 32px; text-align: center;" class="dim">{{ __( 'Loading…', 'statute-seo' ) }}</div>
      <template v-else-if="filteredLogs.length">
        <div
          v-for="log in paginatedMobileLogs"
          :key="log.timestamp"
          class="card"
          style="margin-bottom: 12px; padding: 16px 18px;"
        >
          <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
            <span style="display: flex; align-items: center; gap: 6px; font-weight: 500; font-size: 13px;">
              <component :is="actionIcon(log.action)" :style="{ color: actionColor(log.action) }" />
              {{ formatAction(log.action) }}
            </span>
            <Pill :tone="statusTone(log.status)">{{ log.status }}</Pill>
          </div>
          <div class="dim" style="font-size: 12px; margin-bottom: 6px;" :title="log.timestamp">{{ relativeTime(log.timestamp) }}</div>
          <div class="dim" style="font-size: 12.5px;">{{ formatData(log.data) }}</div>
        </div>

        <!-- Mobile pagination -->
        <div
          v-if="filteredLogs.length > mobilePageSize"
          class="row"
          style="gap: 6px; justify-content: center; margin-top: 16px;"
        >
          <button
            class="btn btn--ghost btn--sm"
            :disabled="mobilePage <= 1"
            @click="mobilePage--"
          >
            {{ __( 'Prev', 'statute-seo' ) }}
          </button>
          <span class="dim" style="font-size: 13px; padding: 0 6px;">
            {{ mobilePage }} / {{ totalMobilePages }}
          </span>
          <button
            class="btn btn--ghost btn--sm"
            :disabled="mobilePage >= totalMobilePages"
            @click="mobilePage++"
          >
            {{ __( 'Next', 'statute-seo' ) }}
          </button>
        </div>
      </template>
      <div v-else class="dim" style="padding: 32px; text-align: center;">{{ __( 'No logs yet.', 'statute-seo' ) }}</div>
    </div>

  </div>
</template>

<script setup>
import { __, sprintf, _n } from '@wordpress/i18n'
import { ref, computed, onMounted, onUnmounted, watch } from 'vue'
import api from '@/js/api'
import { Modal, message } from 'ant-design-vue'
import {
  FileTextOutlined,
  SendOutlined,
  SaveOutlined,
  SyncOutlined,
  ThunderboltOutlined,
  SwapOutlined,
  SettingOutlined,
} from '@ant-design/icons-vue'
import Pill from '@/js/components/ui/Pill.vue'
import Icon from '@/js/components/ui/Icon.vue'

const cleanupWrapRef = ref(null)
const logs = ref([])
const loading = ref(false)
const fetchError = ref(false)
const autoRefresh = ref(false)
const cleaning = ref(false)
const showCleanupMenu = ref(false)
const filterAction = ref('')
const filterStatus = ref('')
const filterDateFrom = ref('')
const filterDateTo = ref('')
const mobilePage = ref(1)
const mobilePageSize = 10
const desktopPage = ref(1)
const desktopPageSize = 20
let refreshTimer = null

const actionIconMap = {
  optimize: ThunderboltOutlined,
  send_webhook: SendOutlined,
  save_post: SaveOutlined,
  migration: SwapOutlined,
  settings: SettingOutlined,
  sync: SyncOutlined,
}

function actionIcon(action) {
  if (!action) return FileTextOutlined
  const key = String(action).toLowerCase()
  return actionIconMap[key] || FileTextOutlined
}

function actionColor(action) {
  if (!action) return 'var(--ink-3)'
  const key = String(action).toLowerCase()
  const colorMap = {
    optimize:     'var(--accent)',
    send_webhook: 'var(--blue)',
    save_post:    'var(--green)',
    migration:    'var(--gold)',
    settings:     'var(--ink-2)',
  }
  return colorMap[key] || 'var(--ink-3)'
}

const ACTION_LABEL_MAP = {
  site_audit: __( 'Site Audit', 'statute-seo' ),
  site_audit_batch: __( 'Batch Audit', 'statute-seo' ),
  rate_limit: __( 'Rate Limit', 'statute-seo' ),
  bulk_optimize: __( 'Bulk Optimize', 'statute-seo' ),
  content_optimize: __( 'Content Optimize', 'statute-seo' ),
  save_post: __( 'Save Post', 'statute-seo' ),
  send_webhook: __( 'Send Webhook', 'statute-seo' ),
}

function formatAction(action) {
  if (!action) return ''
  const key = String(action).toLowerCase()
  if (ACTION_LABEL_MAP[key]) return ACTION_LABEL_MAP[key]
  return key.replace(/_/g, ' ').replace(/\b\w/g, (l) => l.toUpperCase())
}

function relativeTime(dateStr) {
  if (!dateStr) return ''
  const date = new Date(dateStr)
  if (Number.isNaN(date.getTime())) return dateStr
  const diffMs = Date.now() - date.getTime()
  const diffMins = Math.floor(diffMs / 60000)
  if (diffMins < 1) return __( 'just now', 'statute-seo' )
  /* translators: %d: number of minutes ago */
  if (diffMins < 60) return sprintf( __( '%dm ago', 'statute-seo' ), diffMins )
  const diffHours = Math.floor(diffMins / 60)
  /* translators: %d: number of hours ago */
  if (diffHours < 24) return sprintf( __( '%dh ago', 'statute-seo' ), diffHours )
  const diffDays = Math.floor(diffHours / 24)
  /* translators: %d: number of days ago */
  if (diffDays < 30) return sprintf( __( '%dd ago', 'statute-seo' ), diffDays )
  return date.toLocaleDateString()
}

function statusTone(status) {
  if (!status) return 'neutral'
  const s = String(status).toLowerCase()
  if (s === 'error') return 'red'
  if (['success', 'sent', 'save_post'].includes(s)) return 'green'
  if (['start', 'queued', 'received'].includes(s)) return 'blue'
  if (s === 'skipped') return 'gold'
  return 'neutral'
}

function formatData(data) {
  if (!data || typeof data !== 'object') return '—'
  const parts = []
  if (data.post_id != null) parts.push(`Post #${data.post_id}`)
  if (data.message) parts.push(data.message)
  if (data.plugin_key) parts.push(data.plugin_key)
  if (data.count != null) parts.push(`${data.count} items`)
  if (data.async != null) parts.push(`async: ${data.async}`)
  if (data.score != null) parts.push(`score: ${data.score}`)
  if (data.webhook_url) parts.push(`webhook: ${data.webhook_url}`)
  if (data.reason) parts.push(data.reason)
  if (data.title) parts.push(`title: ${data.title}`)
  if (data.settings != null) parts.push(`settings: ${data.settings}`)
  if (data.posts) parts.push(`posts: ${data.posts}`)
  if (data.terms) parts.push(`terms: ${data.terms}`)
  if (data.users) parts.push(`users: ${data.users}`)
  const known = ['post_id', 'message', 'plugin_key', 'count', 'async', 'score', 'webhook_url', 'reason', 'title', 'settings', 'posts', 'terms', 'users']
  const rest = Object.keys(data).filter(k => !known.includes(k))
  if (rest.length) parts.push(JSON.stringify(Object.fromEntries(rest.map(k => [k, data[k]]))))
  return parts.length ? parts.join(' · ') : '—'
}

const actionOptions = computed(() => {
  const set = new Set(logs.value.map((l) => l.action).filter(Boolean))
  return [...set].sort()
})

const statusOptions = computed(() => {
  const set = new Set(logs.value.map((l) => l.status).filter(Boolean))
  return [...set].sort()
})

const filteredLogs = computed(() => {
  let result = logs.value
  if (filterAction.value) {
    result = result.filter((l) => l.action === filterAction.value)
  }
  if (filterStatus.value) {
    result = result.filter((l) => l.status === filterStatus.value)
  }
  if (filterDateFrom.value || filterDateTo.value) {
    const start = filterDateFrom.value ? new Date(filterDateFrom.value).setHours(0, 0, 0, 0) : null
    const end = filterDateTo.value ? new Date(filterDateTo.value).setHours(23, 59, 59, 999) : null
    result = result.filter((l) => {
      if (!l.timestamp) return false
      const ts = new Date(l.timestamp).getTime()
      if (start !== null && ts < start) return false
      if (end !== null && ts > end) return false
      return true
    })
  }
  return result
})

const totalDesktopPages = computed(() => Math.max(1, Math.ceil(filteredLogs.value.length / desktopPageSize)))
const totalMobilePages = computed(() => Math.max(1, Math.ceil(filteredLogs.value.length / mobilePageSize)))

const paginatedDesktopLogs = computed(() => {
  const start = (desktopPage.value - 1) * desktopPageSize
  return filteredLogs.value.slice(start, start + desktopPageSize)
})

const paginatedMobileLogs = computed(() => {
  const start = (mobilePage.value - 1) * mobilePageSize
  return filteredLogs.value.slice(start, start + mobilePageSize)
})

// Reset pagination when filters change.
watch(filteredLogs, () => {
  desktopPage.value = 1
  mobilePage.value = 1
})

async function fetchLogs() {
  loading.value = true
  fetchError.value = false
  try {
    const { data } = await api.get('/logs', { params: { limit: 100 } })
    logs.value = data.logs || []
  } catch (e) {
    console.error(e)
    fetchError.value = true
  } finally {
    loading.value = false
  }
}

watch(autoRefresh, (val) => {
  if (val) {
    refreshTimer = setInterval(fetchLogs, 15000)
  } else {
    clearInterval(refreshTimer)
    refreshTimer = null
  }
})

function openCleanup(days) {
  showCleanupMenu.value = false
  const isAll = days === null
  Modal.confirm({
    title: isAll
      ? __( 'Clear all logs?', 'statute-seo' )
      /* translators: %d: number of days */
      : sprintf( __( 'Remove entries older than %d days?', 'statute-seo' ), days ),
    content: isAll
      ? __( 'This will permanently remove every log entry. This cannot be undone.', 'statute-seo' )
      /* translators: %d: number of days */
      : sprintf( __( 'Log entries older than %d days will be permanently removed. This cannot be undone.', 'statute-seo' ), days ),
    okText: isAll ? __( 'Clear all', 'statute-seo' ) : __( 'Remove', 'statute-seo' ),
    okType: 'danger',
    onOk: () => runCleanup(days),
  })
}

async function runCleanup(olderThanDays) {
  cleaning.value = true
  try {
    const params = olderThanDays ? { older_than: olderThanDays } : {}
    const { data } = await api.delete('/logs', { params })
    const removed = data?.removed ?? 0
    if (removed === 0) {
      message.info( __( 'No log entries matched the cleanup criteria', 'statute-seo' ) )
    } else {
      const label = olderThanDays
        /* translators: 1: number of entries removed, 2: number of days */
        ? sprintf( _n( 'Removed %1$d entry older than %2$d days', 'Removed %1$d entries older than %2$d days', removed, 'statute-seo' ), removed, olderThanDays )
        /* translators: %d: number of log entries removed */
        : sprintf( _n( 'Removed %d log entry', 'Removed %d log entries', removed, 'statute-seo' ), removed )
      message.success(label)
    }
    await fetchLogs()
  } catch (e) {
    message.error( e.response?.data?.message || __( 'Failed to clean up logs', 'statute-seo' ) )
  } finally {
    cleaning.value = false
  }
}

// Close cleanup menu on outside click.
function onDocumentClick(e) {
  if (showCleanupMenu.value && cleanupWrapRef.value && !cleanupWrapRef.value.contains(e.target)) {
    showCleanupMenu.value = false
  }
}

onMounted(() => {
  fetchLogs()
  document.addEventListener('click', onDocumentClick)
})

onUnmounted(() => {
  if (refreshTimer) clearInterval(refreshTimer)
  document.removeEventListener('click', onDocumentClick)
})
</script>

<style scoped>
.logs {
  padding: 0;
}

.logs-card-view {
  display: none;
}

.cleanup-menu-item {
  display: block;
  width: 100%;
  padding: 8px 14px;
  background: none;
  border: none;
  text-align: left;
  font-size: 13px;
  cursor: pointer;
  color: var(--text);
}

.cleanup-menu-item:hover {
  background: var(--surface-raised, var(--line));
}

.cleanup-menu-item--danger {
  color: var(--red);
}

@media (max-width: 782px) {
  .logs-table-view {
    display: none;
  }
  .logs-card-view {
    display: block;
  }
}
</style>
