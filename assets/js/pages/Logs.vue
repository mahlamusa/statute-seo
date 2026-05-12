<template>
  <div class="logs">
    <div class="seo-card">
      <div class="seo-card-header seo-flex-between">
        <span>Logs</span>
        <div class="seo-flex seo-gap-3 seo-items-center">
          <a-switch v-model:checked="autoRefresh" size="small" aria-label="Toggle auto-refresh" />
          <span class="seo-text-sm seo-text-muted">Auto-refresh</span>
          <a-dropdown :trigger="['click']">
            <a-button size="small" :loading="cleaning">
              <template #icon><DeleteOutlined /></template>
              Clean up
              <DownOutlined />
            </a-button>
            <template #overlay>
              <a-menu @click="onCleanupMenuClick">
                <a-menu-item key="7">Remove entries older than 7 days</a-menu-item>
                <a-menu-item key="30">Remove entries older than 30 days</a-menu-item>
                <a-menu-item key="90">Remove entries older than 90 days</a-menu-item>
                <a-menu-divider />
                <a-menu-item key="all" danger>Clear all logs…</a-menu-item>
              </a-menu>
            </template>
          </a-dropdown>
        </div>
      </div>
      <div class="seo-card-body">
        <div class="logs-filters seo-flex seo-gap-3 seo-flex-wrap seo-mb-4">
          <a-select
            v-model:value="filterAction"
            placeholder="All actions"
            allow-clear
            style="width: 160px"
          >
            <a-select-option v-for="a in actionOptions" :key="a" :value="a">{{ a }}</a-select-option>
          </a-select>
          <a-select
            v-model:value="filterStatus"
            placeholder="All statuses"
            allow-clear
            style="width: 140px"
          >
            <a-select-option v-for="s in statusOptions" :key="s" :value="s">{{ s }}</a-select-option>
          </a-select>
          <a-range-picker
            v-model:value="filterDateRange"
            style="width: 260px"
            :placeholder="['Start date', 'End date']"
          />
        </div>

        <!-- Error state -->
        <div v-if="fetchError && !loading" class="seo-error-state">
          <div class="seo-error-state-icon"><WarningOutlined /></div>
          <div class="seo-error-state-title">Failed to load logs</div>
          <div class="seo-error-state-text">Something went wrong while fetching log data.</div>
          <a-button type="primary" @click="fetchLogs">Retry</a-button>
        </div>

        <!-- Desktop table -->
        <div v-if="!fetchError" class="logs-table-view">
          <a-table
            :columns="columns"
            :data-source="filteredLogs"
            :loading="loading"
            :pagination="{ pageSize: 20, showSizeChanger: false }"
            row-key="timestamp"
            size="middle"
          >
            <template #bodyCell="{ column, record }">
              <template v-if="column.key === 'action'">
                <span class="seo-flex-center seo-gap-2">
                  <component :is="actionIcon(record.action)" :style="{ color: actionColor(record.action) }" />
                  {{ formatAction(record.action) }}
                </span>
              </template>
              <template v-else-if="column.key === 'status'">
                <a-tag :color="statusColor(record.status)">{{ record.status }}</a-tag>
              </template>
              <template v-else-if="column.key === 'timestamp'">
                <a-tooltip :title="record.timestamp">
                  <span class="seo-text-sm">{{ relativeTime(record.timestamp) }}</span>
                </a-tooltip>
              </template>
              <template v-else-if="column.key === 'data'">
                <span class="seo-text-sm">{{ formatData(record.data) }}</span>
              </template>
            </template>
          </a-table>
        </div>

        <!-- Mobile card view -->
        <div v-if="!fetchError" class="logs-card-view">
          <a-spin :spinning="loading">
            <template v-if="filteredLogs.length">
              <div v-for="log in paginatedMobileLogs" :key="log.timestamp" class="log-card seo-card seo-mb-3">
                <div class="seo-card-body seo-p-4">
                  <div class="seo-flex-between seo-mb-2">
                    <span class="seo-flex-center seo-gap-2 seo-font-medium">
                      <component :is="actionIcon(log.action)" :style="{ color: actionColor(log.action) }" />
                      {{ formatAction(log.action) }}
                    </span>
                    <a-tag :color="statusColor(log.status)" style="margin: 0">{{ log.status }}</a-tag>
                  </div>
                  <a-tooltip :title="log.timestamp">
                    <div class="seo-text-sm seo-text-muted seo-mb-2">{{ relativeTime(log.timestamp) }}</div>
                  </a-tooltip>
                  <div class="seo-text-sm">{{ formatData(log.data) }}</div>
                </div>
              </div>
              <a-pagination
                v-if="filteredLogs.length > mobilePageSize"
                v-model:current="mobilePage"
                :total="filteredLogs.length"
                :page-size="mobilePageSize"
                size="small"
                simple
                class="seo-text-center seo-mt-4"
              />
            </template>
            <div v-else-if="!loading" class="seo-empty-state">
              <div class="seo-empty-state-icon">
                <FileTextOutlined />
              </div>
              <div class="seo-empty-state-title">No activity logged yet</div>
              <div class="seo-empty-state-text">Log entries will appear here as SEO Maestro processes your content.</div>
            </div>
          </a-spin>
        </div>

      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted, watch } from 'vue'
import api from '@/js/api'
import { Modal, message } from 'ant-design-vue'
import {
  FileTextOutlined,
  SendOutlined,
  SaveOutlined,
  SyncOutlined,
  WarningOutlined,
  ThunderboltOutlined,
  SwapOutlined,
  SettingOutlined,
  CheckCircleOutlined,
  DeleteOutlined,
  DownOutlined,
} from '@ant-design/icons-vue'

const logs = ref([])
const loading = ref(false)
const fetchError = ref(false)
const autoRefresh = ref(false)
const cleaning = ref(false)
const filterAction = ref(undefined)
const filterStatus = ref(undefined)
const filterDateRange = ref(null)
const mobilePage = ref(1)
const mobilePageSize = 10
let refreshTimer = null

const columns = [
  { title: 'Action', dataIndex: 'action', key: 'action', width: 160 },
  { title: 'Status', dataIndex: 'status', key: 'status', width: 100 },
  { title: 'Time', dataIndex: 'timestamp', key: 'timestamp', width: 180 },
  { title: 'Data', key: 'data', ellipsis: true },
]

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
  if (!action) return 'var(--seo-gray-500)'
  const key = String(action).toLowerCase()
  const colorMap = {
    optimize: 'var(--seo-primary)',
    send_webhook: 'var(--seo-info)',
    save_post: 'var(--seo-success)',
    migration: 'var(--seo-warning)',
    settings: 'var(--seo-gray-600)',
  }
  return colorMap[key] || 'var(--seo-gray-500)'
}

const ACTION_LABEL_MAP = {
  site_audit: 'Site Audit',
  site_audit_batch: 'Batch Audit',
  rate_limit: 'Rate Limit',
  bulk_optimize: 'Bulk Optimize',
  content_optimize: 'Content Optimize',
  save_post: 'Save Post',
  send_webhook: 'Send Webhook',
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
  if (diffMins < 1) return 'just now'
  if (diffMins < 60) return diffMins + 'm ago'
  const diffHours = Math.floor(diffMins / 60)
  if (diffHours < 24) return diffHours + 'h ago'
  const diffDays = Math.floor(diffHours / 24)
  if (diffDays < 30) return diffDays + 'd ago'
  return date.toLocaleDateString()
}

function statusColor(status) {
  if (!status) return 'orange'
  const s = String(status).toLowerCase()
  if (s === 'error') return 'red'
  if (['success', 'sent', 'save_post'].includes(s)) return 'green'
  if (['start', 'queued', 'received'].includes(s)) return 'blue'
  if (s === 'skipped') return 'orange'
  return 'orange'
}

function formatData(data) {
  if (!data || typeof data !== 'object') return '\u2014'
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
  return parts.length ? parts.join(' \u00b7 ') : '\u2014'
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
  if (filterDateRange.value && filterDateRange.value[0] && filterDateRange.value[1]) {
    const start = filterDateRange.value[0].startOf('day')
    const end = filterDateRange.value[1].endOf('day')
    result = result.filter((l) => {
      if (!l.timestamp) return false
      const ts = new Date(l.timestamp).getTime()
      return ts >= start.valueOf() && ts <= end.valueOf()
    })
  }
  return result
})

const paginatedMobileLogs = computed(() => {
  const start = (mobilePage.value - 1) * mobilePageSize
  return filteredLogs.value.slice(start, start + mobilePageSize)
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

function onCleanupMenuClick({ key }) {
  const days = key === 'all' ? null : parseInt(key, 10)
  if (key !== 'all' && !(days > 0)) return
  const isAll = days === null
  Modal.confirm({
    title: isAll
      ? 'Clear all logs?'
      : `Remove entries older than ${days} days?`,
    content: isAll
      ? 'This will permanently remove every log entry. This cannot be undone.'
      : `Log entries older than ${days} days will be permanently removed. This cannot be undone.`,
    okText: isAll ? 'Clear all' : 'Remove',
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
      message.info('No log entries matched the cleanup criteria')
    } else {
      const label = olderThanDays
        ? `Removed ${removed} entr${removed === 1 ? 'y' : 'ies'} older than ${olderThanDays} days`
        : `Removed ${removed} log entr${removed === 1 ? 'y' : 'ies'}`
      message.success(label)
    }
    await fetchLogs()
  } catch (e) {
    message.error(e.response?.data?.message || 'Failed to clean up logs')
  } finally {
    cleaning.value = false
  }
}

onMounted(fetchLogs)

onUnmounted(() => {
  if (refreshTimer) clearInterval(refreshTimer)
})
</script>

<style scoped>
.logs {
  padding: 0;
}

.logs-card-view {
  display: none;
}

@media (max-width: 782px) {
  .logs-table-view {
    display: none;
  }
  .logs-card-view {
    display: block;
  }
  .logs-filters {
    flex-direction: column;
  }
  .logs-filters .ant-select,
  .logs-filters .ant-picker {
    width: 100% !important;
  }
}
</style>
