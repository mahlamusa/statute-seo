<template>
  <div class="monitor-404-page">
    <div class="seo-settings-layout">
      <!-- Left Sidebar -->
      <aside class="seo-settings-sidebar sidebar-desktop">
        <a-menu
          v-model:selectedKeys="selectedKeys"
          mode="inline"
          class="seo-menu-no-border"
        >
          <a-menu-item key="logs">
            <template #icon><UnorderedListOutlined /></template>
            <span>404 Logs</span>
          </a-menu-item>
          <a-menu-item key="settings">
            <template #icon><SettingOutlined /></template>
            <span>Settings</span>
          </a-menu-item>
        </a-menu>
      </aside>

      <!-- Mobile Tabs -->
      <div class="tabs-mobile">
        <a-tabs v-model:activeKey="mobileTab" type="card" size="small" @change="onMobileTabChange">
          <a-tab-pane key="logs" tab="404 Logs" />
          <a-tab-pane key="settings" tab="Settings" />
        </a-tabs>
      </div>

      <!-- Content Area -->
      <main class="seo-settings-content">

        <!-- ============ 404 LOGS TAB ============ -->
        <template v-if="activeTab === 'logs'">

          <!-- Stats Cards -->
          <div class="seo-stats-grid seo-mb-6">
            <div class="seo-stat-card">
              <div class="seo-stat-value">{{ stats.total }}</div>
              <div class="seo-stat-label">Total 404s</div>
            </div>
            <div class="seo-stat-card seo-stat-warning">
              <div class="seo-stat-value">{{ stats.active }}</div>
              <div class="seo-stat-label">Active</div>
            </div>
            <div class="seo-stat-card seo-stat-success">
              <div class="seo-stat-value">{{ stats.redirected }}</div>
              <div class="seo-stat-label">Redirected</div>
            </div>
          </div>

          <!-- Top URIs -->
          <div v-if="stats.top_uris && stats.top_uris.length" class="seo-card seo-mb-6">
            <div class="seo-card-body">
              <h3 class="seo-card-title">Top 404 URIs</h3>
              <div v-for="(item, idx) in stats.top_uris" :key="idx" class="seo-flex-between seo-mb-2">
                <span class="seo-truncate seo-flex-1 seo-text-mono">{{ item.uri }}</span>
                <a-tag color="red">{{ item.hits }} hits</a-tag>
              </div>
            </div>
          </div>

          <!-- Filters -->
          <div class="seo-card seo-mb-4">
            <div class="seo-card-body">
              <div class="seo-filters-row">
                <a-input-search
                  v-model:value="searchQuery"
                  placeholder="Search by URI..."
                  style="max-width: 280px"
                  allow-clear
                  @search="fetchLogs"
                />
                <a-select
                  v-model:value="statusFilter"
                  placeholder="Status"
                  style="width: 160px"
                  allow-clear
                  @change="fetchLogs"
                >
                  <a-select-option value="active">Active</a-select-option>
                  <a-select-option value="redirected">Redirected</a-select-option>
                  <a-select-option value="ignored">Ignored</a-select-option>
                </a-select>
                <a-select v-model:value="sortBy" style="width: 150px" @change="fetchLogs">
                  <a-select-option value="hits">Sort by Hits</a-select-option>
                  <a-select-option value="created_at">Sort by Date</a-select-option>
                  <a-select-option value="uri">Sort by URI</a-select-option>
                </a-select>
              </div>
            </div>
          </div>

          <!-- Bulk Actions Bar -->
          <div v-if="selectedRowKeys.length" class="seo-bulk-bar seo-mb-4">
            <span class="seo-bulk-count">{{ selectedRowKeys.length }} selected</span>
            <a-button size="small" @click="onBulkRedirect">Redirect</a-button>
            <a-button size="small" @click="onBulkIgnore">Ignore</a-button>
            <a-popconfirm title="Delete selected logs?" @confirm="onBulkDelete">
              <a-button size="small" danger>Delete</a-button>
            </a-popconfirm>
          </div>

          <!-- Logs Table -->
          <div class="seo-card">
            <div class="seo-card-body seo-p-0">
              <a-table
                :columns="columns"
                :data-source="logs"
                :loading="loading"
                :row-selection="{ selectedRowKeys, onChange: onSelectChange }"
                :pagination="pagination"
                row-key="id"
                size="middle"
                @change="handleTableChange"
              >
                <template #bodyCell="{ column, record }">
                  <template v-if="column.key === 'uri'">
                    <span class="seo-text-mono">{{ record.uri }}</span>
                  </template>
                  <template v-if="column.key === 'hits'">
                    <a-tag color="red">{{ record.hits }}</a-tag>
                  </template>
                  <template v-if="column.key === 'status'">
                    <a-tag :color="statusColor(record.status)">{{ record.status }}</a-tag>
                  </template>
                  <template v-if="column.key === 'redirect_to'">
                    <span v-if="record.redirect_to" class="seo-text-mono seo-truncate" :title="record.redirect_to">
                      {{ record.redirect_to }}
                    </span>
                    <span v-else class="seo-text-muted">--</span>
                  </template>
                  <template v-if="column.key === 'actions'">
                    <a-space>
                      <a-button type="link" size="small" @click="openRedirectModal(record)">Redirect</a-button>
                      <a-button type="link" size="small" @click="ignoreLog(record)">Ignore</a-button>
                      <a-popconfirm title="Delete this log?" @confirm="deleteLog(record)">
                        <a-button type="link" size="small" danger>Delete</a-button>
                      </a-popconfirm>
                    </a-space>
                  </template>
                </template>
              </a-table>
            </div>
          </div>

          <!-- Clear All -->
          <div class="seo-mt-4 seo-text-right">
            <a-popconfirm title="Clear ALL 404 logs? This cannot be undone." @confirm="clearAll">
              <a-button danger size="small">Clear All Logs</a-button>
            </a-popconfirm>
          </div>
        </template>

        <!-- ============ SETTINGS TAB ============ -->
        <template v-if="activeTab === 'settings'">
          <div class="seo-card">
            <div class="seo-card-body">
              <h2 class="tab-heading">404 Monitor Settings</h2>

              <div class="seo-form-group">
                <label class="field-label">Log Mode</label>
                <a-select v-model:value="settings.mode" style="width: 300px">
                  <a-select-option value="simple">Simple (URI only)</a-select-option>
                  <a-select-option value="advanced">Advanced (full details)</a-select-option>
                </a-select>
                <p class="seo-text-muted seo-mt-2">Simple mode logs URI and hit count. Advanced mode also captures referer and user agent.</p>
              </div>

              <div class="seo-form-group seo-mt-6">
                <label class="field-label">Ignore Query Parameters</label>
                <a-switch v-model:checked="settings.ignore_query_params" />
                <p class="seo-text-muted seo-mt-2">When enabled, /page?foo=bar and /page?baz=qux are treated as the same URI.</p>
              </div>

              <div class="seo-form-group seo-mt-6">
                <label class="field-label">Exclude Patterns</label>
                <a-textarea v-model:value="settings.exclude_patterns" :rows="5" placeholder="/wp-admin/&#10;/wp-includes/&#10;/favicon.ico" />
                <p class="seo-text-muted seo-mt-2">One pattern per line. URIs containing these strings will not be logged.</p>
              </div>

              <div class="seo-form-group seo-mt-6">
                <label class="field-label">Maximum Log Entries</label>
                <a-input-number v-model:value="settings.log_limit" :min="10" :max="100000" :step="100" />
                <p class="seo-text-muted seo-mt-2">Oldest entries are auto-deleted when this limit is exceeded.</p>
              </div>

              <a-button type="primary" class="seo-mt-6" :loading="savingSettings" @click="saveSettings">
                Save Settings
              </a-button>
            </div>
          </div>
        </template>

      </main>
    </div>

    <!-- Redirect Modal -->
    <a-modal
      v-model:open="redirectModalVisible"
      title="Set Redirect"
      @ok="createRedirect"
      :confirm-loading="redirectSaving"
    >
      <div class="seo-form-group">
        <label class="field-label">From URI</label>
        <a-input :value="redirectTarget?.uri" read-only />
      </div>
      <div class="seo-form-group seo-mt-4">
        <label class="field-label">Redirect To</label>
        <a-input v-model:value="redirectTo" placeholder="https://example.com/target-page" />
      </div>
      <div class="seo-form-group seo-mt-4">
        <label class="field-label">Redirect Type</label>
        <a-select v-model:value="redirectType" style="width: 100%">
          <a-select-option :value="301">301 Permanent</a-select-option>
          <a-select-option :value="302">302 Temporary</a-select-option>
        </a-select>
      </div>
    </a-modal>

    <!-- Bulk Redirect Modal -->
    <a-modal
      v-model:open="bulkRedirectModalVisible"
      title="Bulk Redirect"
      @ok="executeBulkRedirect"
      :confirm-loading="bulkRedirectSaving"
    >
      <p>{{ selectedRowKeys.length }} log entries will be redirected.</p>
      <div class="seo-form-group seo-mt-4">
        <label class="field-label">Redirect To</label>
        <a-input v-model:value="bulkRedirectTo" placeholder="https://example.com/target-page" />
      </div>
      <div class="seo-form-group seo-mt-4">
        <label class="field-label">Redirect Type</label>
        <a-select v-model:value="bulkRedirectType" style="width: 100%">
          <a-select-option :value="301">301 Permanent</a-select-option>
          <a-select-option :value="302">302 Temporary</a-select-option>
        </a-select>
      </div>
    </a-modal>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted, computed } from 'vue'
import { message } from 'ant-design-vue'
import {
  UnorderedListOutlined,
  SettingOutlined,
} from '@ant-design/icons-vue'
import api from '../api'

const config = window.seoMaestroConfig || {}

// Tab management
const selectedKeys = ref(['logs'])
const mobileTab = ref('logs')
const activeTab = computed(() => {
  return typeof window !== 'undefined' && window.innerWidth < 1024 ? mobileTab.value : selectedKeys.value[0]
})

function onMobileTabChange(key) {
  selectedKeys.value = [key]
}

// Stats
const stats = reactive({
  total: 0,
  active: 0,
  redirected: 0,
  top_uris: [],
})

// Logs table
const logs = ref([])
const loading = ref(false)
const searchQuery = ref('')
const statusFilter = ref(undefined)
const sortBy = ref('hits')
const selectedRowKeys = ref([])

const pagination = reactive({
  current: 1,
  pageSize: 20,
  total: 0,
  showSizeChanger: true,
  pageSizeOptions: ['10', '20', '50', '100'],
  showTotal: (total) => `${total} log entries`,
})

const columns = [
  { title: 'URI', dataIndex: 'uri', key: 'uri', ellipsis: true },
  { title: 'Hits', dataIndex: 'hits', key: 'hits', width: 80, align: 'center' },
  { title: 'Status', dataIndex: 'status', key: 'status', width: 110, align: 'center' },
  { title: 'Redirect To', dataIndex: 'redirect_to', key: 'redirect_to', ellipsis: true },
  { title: 'Created', dataIndex: 'created_at', key: 'created_at', width: 160 },
  { title: '', key: 'actions', width: 220, fixed: 'right' },
]

function statusColor(status) {
  const colors = { active: 'red', redirected: 'green', ignored: 'default' }
  return colors[status] || 'default'
}

// Fetch data
async function fetchStats() {
  try {
    const { data } = await api.get('404-monitor/stats')
    Object.assign(stats, data)
  } catch (e) {
    console.error('Failed to fetch 404 stats:', e)
  }
}

async function fetchLogs() {
  loading.value = true
  try {
    const params = {
      page: pagination.current,
      per_page: pagination.pageSize,
      orderby: sortBy.value === 'hits' ? 'hits' : sortBy.value === 'created_at' ? 'created_at' : 'uri',
      order: sortBy.value === 'uri' ? 'asc' : 'desc',
    }
    if (statusFilter.value) params.status = statusFilter.value
    if (searchQuery.value) params.search = searchQuery.value

    const { data } = await api.get('404-monitor/logs', { params })
    logs.value = data.logs || []
    pagination.total = data.total
    pagination.current = data.page
  } catch (e) {
    console.error('Failed to fetch 404 logs:', e)
    message.error('Failed to load 404 logs.')
  } finally {
    loading.value = false
  }
}

function handleTableChange(pag) {
  pagination.current = pag.current
  pagination.pageSize = pag.pageSize
  fetchLogs()
}

function onSelectChange(keys) {
  selectedRowKeys.value = keys
}

// Single actions
async function ignoreLog(record) {
  try {
    await api.post('404-monitor/ignore', { id: record.id })
    message.success('Log entry ignored.')
    fetchLogs()
    fetchStats()
  } catch (e) {
    message.error('Failed to ignore log entry.')
  }
}

async function deleteLog(record) {
  try {
    await api.delete(`404-monitor/logs/${record.id}`)
    message.success('Log entry deleted.')
    fetchLogs()
    fetchStats()
  } catch (e) {
    message.error('Failed to delete log entry.')
  }
}

// Redirect modal
const redirectModalVisible = ref(false)
const redirectTarget = ref(null)
const redirectTo = ref('')
const redirectType = ref(301)
const redirectSaving = ref(false)

function openRedirectModal(record) {
  redirectTarget.value = record
  redirectTo.value = record.redirect_to || ''
  redirectType.value = record.redirect_type || 301
  redirectModalVisible.value = true
}

async function createRedirect() {
  if (!redirectTo.value) {
    message.warning('Please enter a redirect URL.')
    return
  }
  redirectSaving.value = true
  try {
    await api.post('404-monitor/redirect', {
      id: redirectTarget.value.id,
      redirect_to: redirectTo.value,
      redirect_type: redirectType.value,
    })
    message.success('Redirect created successfully.')
    redirectModalVisible.value = false
    fetchLogs()
    fetchStats()
  } catch (e) {
    message.error('Failed to create redirect.')
  } finally {
    redirectSaving.value = false
  }
}

// Bulk actions
const bulkRedirectModalVisible = ref(false)
const bulkRedirectTo = ref('')
const bulkRedirectType = ref(301)
const bulkRedirectSaving = ref(false)

function onBulkRedirect() {
  bulkRedirectTo.value = ''
  bulkRedirectType.value = 301
  bulkRedirectModalVisible.value = true
}

async function executeBulkRedirect() {
  if (!bulkRedirectTo.value) {
    message.warning('Please enter a redirect URL.')
    return
  }
  bulkRedirectSaving.value = true
  try {
    await api.post('404-monitor/bulk', {
      action: 'redirect',
      ids: selectedRowKeys.value,
      redirect_to: bulkRedirectTo.value,
      redirect_type: bulkRedirectType.value,
    })
    message.success('Redirects created.')
    bulkRedirectModalVisible.value = false
    selectedRowKeys.value = []
    fetchLogs()
    fetchStats()
  } catch (e) {
    message.error('Bulk redirect failed.')
  } finally {
    bulkRedirectSaving.value = false
  }
}

async function onBulkIgnore() {
  try {
    await api.post('404-monitor/bulk', {
      action: 'ignore',
      ids: selectedRowKeys.value,
    })
    message.success('Log entries ignored.')
    selectedRowKeys.value = []
    fetchLogs()
    fetchStats()
  } catch (e) {
    message.error('Bulk ignore failed.')
  }
}

async function onBulkDelete() {
  try {
    await api.post('404-monitor/bulk', {
      action: 'delete',
      ids: selectedRowKeys.value,
    })
    message.success('Log entries deleted.')
    selectedRowKeys.value = []
    fetchLogs()
    fetchStats()
  } catch (e) {
    message.error('Bulk delete failed.')
  }
}

async function clearAll() {
  try {
    await api.delete('404-monitor/clear-all')
    message.success('All 404 logs cleared.')
    pagination.current = 1
    fetchLogs()
    fetchStats()
  } catch (e) {
    message.error('Failed to clear logs.')
  }
}

// Settings
const settings = reactive({
  mode: 'simple',
  ignore_query_params: true,
  exclude_patterns: '/wp-admin/\n/wp-includes/\n/favicon.ico',
  log_limit: 1000,
})
const savingSettings = ref(false)

function loadSettings() {
  const allSettings = config.settings || {}
  const monitor = allSettings['404_monitor'] || {}
  settings.mode = monitor.mode || 'simple'
  settings.ignore_query_params = monitor.ignore_query_params !== false
  settings.exclude_patterns = monitor.exclude_patterns || '/wp-admin/\n/wp-includes/\n/favicon.ico'
  settings.log_limit = monitor.log_limit || 1000
}

async function saveSettings() {
  savingSettings.value = true
  try {
    await api.post('settings', {
      '404_monitor': {
        mode: settings.mode,
        ignore_query_params: settings.ignore_query_params,
        exclude_patterns: settings.exclude_patterns,
        log_limit: settings.log_limit,
      },
    })
    message.success('Settings saved.')
  } catch (e) {
    message.error('Failed to save settings.')
  } finally {
    savingSettings.value = false
  }
}

// Init
onMounted(() => {
  loadSettings()
  fetchStats()
  fetchLogs()
})
</script>
