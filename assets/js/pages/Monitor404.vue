<template>
  <div class="monitor-404 fade-in">

    <!-- Tab switcher -->
    <div class="tabs" style="margin-bottom: 24px;">
      <button
        class="tab"
        :class="{ 'is-active': activeTab === 'logs' }"
        @click="activeTab = 'logs'"
      >
        {{ __( '404 Logs', 'statute-seo' ) }}
      </button>
      <button
        v-if="canManageSiteWide"
        class="tab"
        :class="{ 'is-active': activeTab === 'settings' }"
        @click="activeTab = 'settings'"
      >
        {{ __( 'Settings', 'statute-seo' ) }}
      </button>
    </div>

    <!-- ============ LOGS TAB ============ -->
    <template v-if="activeTab === 'logs'">

      <!-- Stats grid -->
      <div class="grid-3" style="margin-bottom: 24px;">
        <div class="card" style="padding: 22px;">
          <div class="eyebrow" style="margin-bottom: 8px;">{{ __( 'Total 404s', 'statute-seo' ) }}</div>
          <div class="h1 mono">{{ stats.total }}</div>
        </div>
        <div class="card" style="padding: 22px;">
          <div class="eyebrow" style="margin-bottom: 8px;">{{ __( 'Active', 'statute-seo' ) }}</div>
          <div class="h1 mono" :style="{ color: 'var(--gold)' }">{{ stats.active }}</div>
        </div>
        <div class="card" style="padding: 22px;">
          <div class="eyebrow" style="margin-bottom: 8px;">{{ __( 'Redirected', 'statute-seo' ) }}</div>
          <div class="h1 mono" :style="{ color: 'var(--green)' }">{{ stats.redirected }}</div>
        </div>
      </div>

      <!-- Top URIs -->
      <div v-if="stats.top_uris && stats.top_uris.length" class="card" style="margin-bottom: 24px;">
        <div class="card__head">
          <h2 class="h2">{{ __( 'Top 404 URIs', 'statute-seo' ) }}</h2>
          <span class="dim">{{ __( 'Most-hit broken paths', 'statute-seo' ) }}</span>
        </div>
        <div class="audit-list">
          <div v-for="(item, idx) in stats.top_uris" :key="idx" class="issue">
            <div class="issue__sev issue__sev--warn">
              <Icon name="warn" :size="16" />
            </div>
            <div>
              <div class="issue__title mono">{{ item.uri }}</div>
              <div class="issue__desc">{{ __( 'Detected by the 404 monitor.', 'statute-seo' ) }}</div>
            </div>
            <Pill :tone="item.hits >= 10 ? 'red' : 'neutral'">
              {{
                /* translators: %d: number of hits for this URI */
                sprintf( _n( '%d hit', '%d hits', item.hits, 'statute-seo' ), item.hits )
              }}
            </Pill>
          </div>
        </div>
      </div>

      <!-- Filters row -->
      <div class="card" style="margin-bottom: 16px; padding: 16px 22px;">
        <div class="row" style="gap: 12px; flex-wrap: wrap;">
          <div style="display: flex; align-items: center; gap: 8px; flex: 1; min-width: 220px; border: 1px solid var(--line); border-radius: var(--radius-sm); padding: 6px 10px;">
            <Icon name="search" :size="14" />
            <input
              v-model="searchQuery"
              type="text"
              :placeholder="__( 'Search by URI…', 'statute-seo' )"
              style="flex: 1; border: 0; outline: none; background: transparent; font-size: 13px;"
              @keyup.enter="fetchLogs"
            />
          </div>
          <select v-model="statusFilter" class="select" style="max-width: 180px;" @change="fetchLogs">
            <option value="">{{ __( 'All statuses', 'statute-seo' ) }}</option>
            <option value="active">{{ __( 'Active', 'statute-seo' ) }}</option>
            <option value="redirected">{{ __( 'Redirected', 'statute-seo' ) }}</option>
            <option value="ignored">{{ __( 'Ignored', 'statute-seo' ) }}</option>
          </select>
          <select v-model="sortBy" class="select" style="max-width: 180px;" @change="fetchLogs">
            <option value="hits">{{ __( 'Sort by Hits', 'statute-seo' ) }}</option>
            <option value="created_at">{{ __( 'Sort by Date', 'statute-seo' ) }}</option>
            <option value="uri">{{ __( 'Sort by URI', 'statute-seo' ) }}</option>
          </select>
          <button class="btn btn--ghost btn--sm" @click="fetchLogs">
            <Icon name="refresh" :size="12" /> {{ __( 'Refresh', 'statute-seo' ) }}
          </button>
        </div>
      </div>

      <!-- Bulk actions bar -->
      <div v-if="selectedRowKeys.length" class="card" style="margin-bottom: 16px; padding: 12px 22px;">
        <div class="row" style="gap: 10px;">
          <span class="dim">
            {{
              /* translators: %d: number of selected rows */
              sprintf( _n( '%d selected', '%d selected', selectedRowKeys.length, 'statute-seo' ), selectedRowKeys.length )
            }}
          </span>
          <button v-if="canManageSiteWide" class="btn btn--accent btn--sm" @click="onBulkRedirect">{{ __( 'Set redirect', 'statute-seo' ) }}</button>
          <button class="btn btn--sm" @click="onBulkIgnore">{{ __( 'Ignore', 'statute-seo' ) }}</button>
          <a-popconfirm :title="__( 'Delete selected logs?', 'statute-seo' )" @confirm="onBulkDelete">
            <button class="btn btn--ghost btn--sm">{{ __( 'Delete', 'statute-seo' ) }}</button>
          </a-popconfirm>
        </div>
      </div>

      <!-- Logs table -->
      <div class="card" style="padding: 0; overflow: hidden;">
        <div style="overflow-x: auto;">
          <table class="table" style="width: 100%;">
            <thead>
              <tr>
                <th style="width: 32px;">
                  <input type="checkbox" :checked="allSelected" @change="toggleAll" />
                </th>
                <th>{{ __( 'URI', 'statute-seo' ) }}</th>
                <th style="width: 80px;">{{ __( 'Hits', 'statute-seo' ) }}</th>
                <th style="width: 120px;">{{ __( 'Status', 'statute-seo' ) }}</th>
                <th style="width: 220px;">{{ __( 'Redirect', 'statute-seo' ) }}</th>
                <th style="width: 160px;">{{ __( 'Created', 'statute-seo' ) }}</th>
                <th style="width: 130px; text-align: right;">{{ __( 'Actions', 'statute-seo' ) }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="loading">
                <td colspan="7" style="text-align: center; padding: 32px;" class="dim">{{ __( 'Loading…', 'statute-seo' ) }}</td>
              </tr>
              <template v-else>
                <tr v-for="log in logs" :key="log.id">
                  <td>
                    <input type="checkbox" :value="log.id" v-model="selectedRowKeys" :disabled="!canTidy(log)" />
                  </td>
                  <td>
                    <span class="mono" style="font-size: 12.5px;">{{ log.uri }}</span>
                  </td>
                  <td>
                    <Pill :tone="log.hits >= 10 ? 'red' : 'neutral'">{{ log.hits }}</Pill>
                  </td>
                  <td>
                    <Pill :tone="statusTone(log.status)">{{ log.status }}</Pill>
                  </td>
                  <td>
                    <span v-if="log.redirect_to" class="mono dim" style="font-size: 12px;">{{ log.redirect_to }}</span>
                    <span v-else class="dim">—</span>
                  </td>
                  <td>
                    <span class="dim" style="font-size: 12.5px;">{{ formatDate(log.created_at) }}</span>
                  </td>
                  <td style="text-align: right;">
                    <button
                      v-if="redirectionsEnabled && canManageSiteWide"
                      class="btn btn--ghost btn--sm"
                      :title="__( 'Promote to Redirect', 'statute-seo' )"
                      @click="openPromoteModal(log)"
                    >
                      <Icon name="bolt" :size="12" />
                    </button>
                    <button v-if="canManageSiteWide" class="btn btn--ghost btn--sm" :title="__( 'Set redirect', 'statute-seo' )" @click="openRedirectModal(log)">
                      <Icon name="link" :size="12" />
                    </button>
                    <button v-if="canTidy(log)" class="btn btn--ghost btn--sm" :title="__( 'Ignore', 'statute-seo' )" @click="ignoreLog(log)">
                      <Icon name="eye" :size="12" />
                    </button>
                    <a-popconfirm v-if="canTidy(log)" :title="__( 'Delete this log?', 'statute-seo' )" @confirm="deleteLog(log)">
                      <button class="btn btn--ghost btn--sm" :title="__( 'Delete', 'statute-seo' )">
                        <Icon name="trash" :size="12" />
                      </button>
                    </a-popconfirm>
                  </td>
                </tr>
                <tr v-if="!logs.length">
                  <td colspan="7" style="text-align: center; padding: 32px;" class="dim">{{ __( 'No 404 errors logged yet.', 'statute-seo' ) }}</td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>

        <!-- Pagination -->
        <div v-if="pagination.total > pagination.pageSize" class="row" style="padding: 12px 22px; gap: 8px; border-top: 1px solid var(--line); justify-content: space-between; align-items: center;">
          <span class="dim" style="font-size: 12.5px;">
            {{
              /* translators: %d: total number of log entries */
              sprintf( _n( '%d log entry', '%d log entries', pagination.total, 'statute-seo' ), pagination.total )
            }}
          </span>
          <div class="row" style="gap: 6px;">
            <button
              class="btn btn--ghost btn--sm"
              :disabled="pagination.current <= 1"
              @click="goToPage(pagination.current - 1)"
            >
              {{ __( 'Prev', 'statute-seo' ) }}
            </button>
            <span class="dim" style="font-size: 13px; padding: 0 6px;">
              {{ pagination.current }} / {{ totalPages }}
            </span>
            <button
              class="btn btn--ghost btn--sm"
              :disabled="pagination.current >= totalPages"
              @click="goToPage(pagination.current + 1)"
            >
              {{ __( 'Next', 'statute-seo' ) }}
            </button>
          </div>
        </div>
      </div>

      <!-- Clear All -->
      <div style="margin-top: 16px; text-align: right;">
        <a-popconfirm :title="__( 'Clear ALL 404 logs? This cannot be undone.', 'statute-seo' )" @confirm="clearAll">
          <button class="btn btn--ghost btn--sm">{{ __( 'Clear All Logs', 'statute-seo' ) }}</button>
        </a-popconfirm>
      </div>

    </template>

    <!-- ============ SETTINGS TAB ============ -->
    <template v-else-if="activeTab === 'settings'">
      <div class="card">
        <h2 class="h2" style="margin-bottom: 20px;">{{ __( '404 Monitor Settings', 'statute-seo' ) }}</h2>

        <Field :label="__( 'Log Mode', 'statute-seo' )" :hint="__( 'Simple mode logs URI and hit count. Advanced mode also captures referer and user agent.', 'statute-seo' )">
          <select v-model="settings.mode" class="select" style="max-width: 300px;">
            <option value="simple">{{ __( 'Simple (URI only)', 'statute-seo' ) }}</option>
            <option value="advanced">{{ __( 'Advanced (full details)', 'statute-seo' ) }}</option>
          </select>
        </Field>

        <Field :label="__( 'Ignore Query Parameters', 'statute-seo' )" :hint="__( 'When enabled, /page?foo=bar and /page?baz=qux are treated as the same URI.', 'statute-seo' )" style="margin-top: 20px;">
          <a-switch v-model:checked="settings.ignore_query_params" />
        </Field>

        <Field :label="__( 'Exclude Patterns', 'statute-seo' )" :hint="__( 'One pattern per line. URIs containing these strings will not be logged.', 'statute-seo' )" style="margin-top: 20px;">
          <textarea
            v-model="settings.exclude_patterns"
            class="input"
            rows="5"
            placeholder="/wp-admin/&#10;/wp-includes/&#10;/favicon.ico"
          />
        </Field>

        <Field :label="__( 'Maximum Log Entries', 'statute-seo' )" :hint="__( 'Oldest entries are auto-deleted when this limit is exceeded.', 'statute-seo' )" style="margin-top: 20px;">
          <input
            v-model.number="settings.log_limit"
            type="number"
            class="input"
            min="10"
            max="100000"
            step="100"
            style="max-width: 160px;"
          />
        </Field>

        <div class="row" style="gap: 10px; margin-top: 24px;">
          <button class="btn btn--primary" :disabled="savingSettings" @click="saveSettings">
            {{ savingSettings ? __( 'Saving…', 'statute-seo' ) : __( 'Save Settings', 'statute-seo' ) }}
          </button>
        </div>
      </div>
    </template>

    <!-- Redirect Modal -->
    <a-modal
      v-model:open="redirectModalVisible"
      :title="__( 'Set Redirect', 'statute-seo' )"
      :confirm-loading="redirectSaving"
      @ok="createRedirect"
    >
      <Field :label="__( 'From URI', 'statute-seo' )" style="margin-bottom: 16px;">
        <input :value="redirectTarget?.uri" class="input" disabled />
      </Field>
      <Field :label="__( 'Redirect To', 'statute-seo' )" :hint="__( 'Absolute or root-relative URL.', 'statute-seo' )" style="margin-bottom: 16px;">
        <input v-model="redirectTo" class="input" placeholder="https://example.com/target-page" />
      </Field>
      <Field :label="__( 'Redirect Type', 'statute-seo' )">
        <select v-model="redirectType" class="select">
          <option :value="301">{{ __( '301 Permanent', 'statute-seo' ) }}</option>
          <option :value="302">{{ __( '302 Temporary', 'statute-seo' ) }}</option>
        </select>
      </Field>
    </a-modal>

    <!-- Bulk Redirect Modal -->
    <a-modal
      v-model:open="bulkRedirectModalVisible"
      :title="__( 'Bulk Redirect', 'statute-seo' )"
      :confirm-loading="bulkRedirectSaving"
      @ok="executeBulkRedirect"
    >
      <p class="dim" style="margin-bottom: 16px;">
        {{
          /* translators: %d: number of log entries to be redirected */
          sprintf( _n( '%d log entry will be redirected.', '%d log entries will be redirected.', selectedRowKeys.length, 'statute-seo' ), selectedRowKeys.length )
        }}
      </p>
      <Field :label="__( 'Redirect To', 'statute-seo' )" style="margin-bottom: 16px;">
        <input v-model="bulkRedirectTo" class="input" placeholder="https://example.com/target-page" />
      </Field>
      <Field :label="__( 'Redirect Type', 'statute-seo' )">
        <select v-model="bulkRedirectType" class="select">
          <option :value="301">{{ __( '301 Permanent', 'statute-seo' ) }}</option>
          <option :value="302">{{ __( '302 Temporary', 'statute-seo' ) }}</option>
        </select>
      </Field>
    </a-modal>

    <!-- Promote to Redirect Modal (redirections module) -->
    <a-modal
      v-model:open="promoteModalVisible"
      :title="__( 'Promote to Redirect', 'statute-seo' )"
      :confirm-loading="promoteSaving"
      @ok="executePromote"
    >
      <Field :label="__( 'From URI', 'statute-seo' )" style="margin-bottom: 16px;">
        <input :value="promoteTarget?.uri" class="input" disabled />
      </Field>
      <Field :label="__( 'Target URL', 'statute-seo' )" :hint="__( 'Absolute or root-relative URL.', 'statute-seo' )" style="margin-bottom: 16px;">
        <input v-model="promoteTargetUrl" class="input" placeholder="https://example.com/target-page" />
      </Field>
      <Field :label="__( 'HTTP Code', 'statute-seo' )">
        <select v-model.number="promoteCode" class="select">
          <option :value="301">{{ __( '301 — Permanent', 'statute-seo' ) }}</option>
          <option :value="302">{{ __( '302 — Temporary', 'statute-seo' ) }}</option>
          <option :value="307">{{ __( '307 — Temporary (preserve method)', 'statute-seo' ) }}</option>
          <option :value="410">{{ __( '410 — Gone', 'statute-seo' ) }}</option>
          <option :value="451">{{ __( '451 — Unavailable for legal reasons', 'statute-seo' ) }}</option>
        </select>
      </Field>
    </a-modal>

  </div>
</template>

<script setup>
import { __, sprintf, _n } from '@wordpress/i18n'
import { ref, reactive, computed, onMounted } from 'vue'
import { message } from 'ant-design-vue'
import api from '../api'
import Pill from '@/js/components/ui/Pill.vue'
import Icon from '@/js/components/ui/Icon.vue'
import Field from '@/js/components/ui/Field.vue'

const config = window.statuteSeoConfig || {}

const redirectionsEnabled = Boolean(config.modules?.redirections)
// Creating redirects needs manage_options; other users can still ignore and delete log entries.
const canManageSiteWide = Boolean(config.currentUser?.canManageSiteWide)

const activeTab = ref('logs')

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
const statusFilter = ref('')
const sortBy = ref('hits')
const selectedRowKeys = ref([])

const pagination = reactive({
  current: 1,
  pageSize: 20,
  total: 0,
})

const totalPages = computed(() => Math.max(1, Math.ceil(pagination.total / pagination.pageSize)))

// A redirected entry is a live redirect: ignoring or deleting it switches the redirect off, which needs manage_options.
function canTidy(log) {
  return canManageSiteWide || log.status !== 'redirected'
}

const selectableLogs = computed(() => logs.value.filter(canTidy))

const allSelected = computed(
  () => selectableLogs.value.length > 0 && selectedRowKeys.value.length === selectableLogs.value.length,
)

function toggleAll(e) {
  selectedRowKeys.value = e.target.checked ? selectableLogs.value.map((l) => l.id) : []
}

function formatDate(s) {
  if (!s) return ''
  try {
    return new Date(s).toLocaleString()
  } catch {
    return s
  }
}

function statusTone(status) {
  if (status === 'redirected') return 'green'
  if (status === 'ignored') return 'neutral'
  return 'gold'
}

function goToPage(page) {
  pagination.current = page
  fetchLogs()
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
    message.error( __( 'Failed to load 404 logs.', 'statute-seo' ) )
  } finally {
    loading.value = false
  }
}

// Single actions
async function ignoreLog(record) {
  try {
    await api.post('404-monitor/ignore', { id: record.id })
    message.success( __( 'Log entry ignored.', 'statute-seo' ) )
    fetchLogs()
    fetchStats()
  } catch (e) {
    message.error( __( 'Failed to ignore log entry.', 'statute-seo' ) )
  }
}

async function deleteLog(record) {
  try {
    await api.delete(`404-monitor/logs/${record.id}`)
    message.success( __( 'Log entry deleted.', 'statute-seo' ) )
    fetchLogs()
    fetchStats()
  } catch (e) {
    message.error( __( 'Failed to delete log entry.', 'statute-seo' ) )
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
    message.warning( __( 'Please enter a redirect URL.', 'statute-seo' ) )
    return
  }
  redirectSaving.value = true
  try {
    await api.post('404-monitor/redirect', {
      id: redirectTarget.value.id,
      redirect_to: redirectTo.value,
      redirect_type: redirectType.value,
    })
    message.success( __( 'Redirect created successfully.', 'statute-seo' ) )
    redirectModalVisible.value = false
    fetchLogs()
    fetchStats()
  } catch (e) {
    message.error( __( 'Failed to create redirect.', 'statute-seo' ) )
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
    message.warning( __( 'Please enter a redirect URL.', 'statute-seo' ) )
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
    message.success( __( 'Redirects created.', 'statute-seo' ) )
    bulkRedirectModalVisible.value = false
    selectedRowKeys.value = []
    fetchLogs()
    fetchStats()
  } catch (e) {
    message.error( __( 'Bulk redirect failed.', 'statute-seo' ) )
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
    message.success( __( 'Log entries ignored.', 'statute-seo' ) )
    selectedRowKeys.value = []
    fetchLogs()
    fetchStats()
  } catch (e) {
    message.error( __( 'Bulk ignore failed.', 'statute-seo' ) )
  }
}

async function onBulkDelete() {
  try {
    await api.post('404-monitor/bulk', {
      action: 'delete',
      ids: selectedRowKeys.value,
    })
    message.success( __( 'Log entries deleted.', 'statute-seo' ) )
    selectedRowKeys.value = []
    fetchLogs()
    fetchStats()
  } catch (e) {
    message.error( __( 'Bulk delete failed.', 'statute-seo' ) )
  }
}

async function clearAll() {
  try {
    const { data } = await api.delete('404-monitor/clear-all')
    message.success( data?.message || __( 'All 404 logs cleared.', 'statute-seo' ) )
    pagination.current = 1
    fetchLogs()
    fetchStats()
  } catch (e) {
    message.error( __( 'Failed to clear logs.', 'statute-seo' ) )
  }
}

// Promote to redirect (redirections module)
const promoteModalVisible = ref(false)
const promoteTarget = ref(null)
const promoteTargetUrl = ref('')
const promoteCode = ref(301)
const promoteSaving = ref(false)

function openPromoteModal(record) {
  promoteTarget.value = record
  promoteTargetUrl.value = ''
  promoteCode.value = 301
  promoteModalVisible.value = true
}

async function executePromote() {
  if (!promoteTargetUrl.value && ![410, 451].includes(promoteCode.value)) {
    message.warning( __( 'Please enter a target URL.', 'statute-seo' ) )
    return
  }
  promoteSaving.value = true
  try {
    await api.post(`404-monitor/${promoteTarget.value.id}/promote-to-redirect`, {
      target_url: promoteTargetUrl.value,
      header_code: promoteCode.value,
    })
    message.success( __( 'Promoted to redirect.', 'statute-seo' ) )
    promoteModalVisible.value = false
    fetchLogs()
    fetchStats()
  } catch (e) {
    message.error( e.response?.data?.message || __( 'Failed to promote.', 'statute-seo' ) )
  } finally {
    promoteSaving.value = false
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

/**
 * The integer the server stores for a sent value, as its settings sanitizer does: a whole number clamped to the field's min and max.
 *
 * @since 1.0.0
 *
 * @param {number|string} value Value of the field; a cleared field is ''.
 * @param {{min?: number, max?: number}} field Field of the settings schema the server answered.
 * @returns {number} Stored value.
 */
function storedInteger(value, field) {
  let number = Math.trunc(Number(value)) || 0
  if (field.min !== undefined) number = Math.max(Number(field.min), number)
  if (field.max !== undefined) number = Math.min(Number(field.max), number)
  return number
}

function loadSettings() {
  const allSettings = config.settings || {}
  applySettings(allSettings['404_monitor'] || {})
}

function applySettings(monitor) {
  settings.mode = monitor.mode || 'simple'
  settings.ignore_query_params = monitor.ignore_query_params !== false
  // A cleared exclude list is stored as '', so show it as stored instead of the default.
  settings.exclude_patterns = monitor.exclude_patterns ?? '/wp-admin/\n/wp-includes/\n/favicon.ico'
  settings.log_limit = monitor.log_limit ?? 1000
}

async function saveSettings() {
  savingSettings.value = true
  try {
    const sent = {
      mode: settings.mode,
      ignore_query_params: settings.ignore_query_params,
      exclude_patterns: settings.exclude_patterns,
      log_limit: settings.log_limit,
    }
    const { data } = await api.post('settings', { settings: { '404_monitor': sent } })
    // The endpoint answers with every group, filled with defaults, even when it wrote nothing.
    const stored = data?.success === true ? data.settings?.values?.['404_monitor'] : null
    const limitField = data?.settings?.schema?.['404_monitor']?.fields?.log_limit || {}
    const applied = stored
      && stored.mode === sent.mode
      && stored.ignore_query_params === sent.ignore_query_params
      && Number(stored.log_limit) === storedInteger(sent.log_limit, limitField)
    if (!applied) {
      message.error( __( 'Failed to save settings.', 'statute-seo' ) )
      return
    }
    // The page reads its settings from the page config when the tab mounts again.
    config.settings = { ...(config.settings || {}), '404_monitor': stored }
    applySettings(stored)
    message.success( __( 'Settings saved.', 'statute-seo' ) )
  } catch (e) {
    message.error( e.response?.data?.message || __( 'Failed to save settings.', 'statute-seo' ) )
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
