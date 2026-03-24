<template>
  <div class="instant-indexing-page">
    <div class="seo-settings-layout">
      <!-- Left Sidebar -->
      <aside class="seo-settings-sidebar sidebar-desktop">
        <a-menu
          v-model:selectedKeys="selectedKeys"
          mode="inline"
          class="seo-menu-no-border"
        >
          <a-menu-item key="submit">
            <template #icon><ThunderboltOutlined /></template>
            <span>Submit URLs</span>
          </a-menu-item>
          <a-menu-item key="settings">
            <template #icon><SettingOutlined /></template>
            <span>Settings</span>
          </a-menu-item>
          <a-menu-item key="history">
            <template #icon><HistoryOutlined /></template>
            <span>History</span>
          </a-menu-item>
        </a-menu>
      </aside>

      <!-- Mobile Tabs -->
      <div class="tabs-mobile">
        <a-tabs v-model:activeKey="mobileTab" type="card" size="small" @change="onMobileTabChange">
          <a-tab-pane key="submit" tab="Submit URLs" />
          <a-tab-pane key="settings" tab="Settings" />
          <a-tab-pane key="history" tab="History" />
        </a-tabs>
      </div>

      <!-- Content Area -->
      <main class="seo-settings-content">

        <!-- ============ SUBMIT URLS TAB ============ -->
        <template v-if="activeTab === 'submit'">
          <div class="seo-card">
            <div class="seo-card-body">
              <h2 class="tab-heading">Submit URLs</h2>
              <p class="seo-text-muted seo-mb-6">
                Send URLs directly to the IndexNow API.
                <a href="https://www.indexnow.org/" target="_blank" rel="noopener noreferrer">Learn more</a>.
              </p>

              <label class="field-label seo-mb-4">
                Insert URLs to send to the IndexNow API (one per line, up to 10,000):
              </label>
              <a-textarea
                v-model:value="urlsText"
                :rows="6"
                :placeholder="placeholderUrl"
                :disabled="submitting"
              />
              <a-button
                type="primary"
                class="seo-mt-4"
                :loading="submitting"
                @click="submitUrls"
              >
                Submit URLs
              </a-button>

              <!-- Submission Results -->
              <div v-if="submitResults.length" class="submit-results seo-mt-6">
                <div
                  v-for="(result, idx) in submitResults"
                  :key="idx"
                  class="result-row seo-flex-between seo-mb-2"
                >
                  <span class="seo-truncate seo-flex-1">{{ result.url }}</span>
                  <a-tag :color="responseColor(result.response_code)">{{ result.response_code }}</a-tag>
                </div>
              </div>

              <!-- Submit Error -->
              <a-alert
                v-if="submitError"
                type="error"
                :message="submitError"
                show-icon
                closable
                class="seo-mt-4"
                @close="submitError = ''"
              />
            </div>
            <div class="card-footer seo-flex-between">
              <a-button @click="resetSubmitOptions">Reset Options</a-button>
              <a-button type="primary" :loading="savingSettings" @click="saveSettings">Save Changes</a-button>
            </div>
          </div>
        </template>

        <!-- ============ SETTINGS TAB ============ -->
        <template v-if="activeTab === 'settings'">
          <div class="seo-card">
            <div class="seo-card-body">
              <h2 class="tab-heading">Settings</h2>
              <p class="seo-text-muted seo-mb-6">
                Instant Indexing module settings.
                <a href="https://www.indexnow.org/" target="_blank" rel="noopener noreferrer">Learn more</a>.
              </p>

              <!-- Auto-Submit Post Types -->
              <div class="settings-field seo-mb-6">
                <div class="seo-flex-between seo-mb-2">
                  <label class="field-label">Auto-Submit Post Types</label>
                  <a class="select-toggle" @click.prevent="toggleSelectAll">
                    {{ allPostTypesSelected ? 'Deselect All' : 'Select All' }}
                  </a>
                </div>
                <a-select
                  v-model:value="settings.autoSubmitPostTypes"
                  mode="multiple"
                  :options="postTypeOptions"
                  placeholder="Select post types"
                  class="seo-select-full-width"
                  :max-tag-count="4"
                />
                <p class="seo-description seo-mt-4">
                  Submit posts from these post types automatically to the IndexNow API when a post is published, updated, or deleted.
                </p>
              </div>

              <!-- API Key -->
              <div class="settings-field seo-mb-6">
                <label class="field-label seo-mb-2">API Key</label>
                <div class="seo-flex seo-gap-3 seo-items-center">
                  <a-input
                    :value="settings.apiKey"
                    readonly
                    class="seo-flex-1"
                  />
                  <a-button :loading="regeneratingKey" @click="regenerateKey">Change Key</a-button>
                </div>
                <p class="seo-description seo-mt-4">
                  The IndexNow API key proves the ownership of the site. It is generated automatically.
                </p>
              </div>

              <!-- API Key Location -->
              <div class="settings-field seo-mb-6">
                <label class="field-label seo-mb-2">API Key Location</label>
                <div class="seo-flex seo-gap-3 seo-items-center">
                  <a-input
                    :value="keyLocationUrl"
                    readonly
                    class="seo-flex-1"
                  />
                  <a-button :loading="checkingKey" @click="checkKey">Check Key</a-button>
                </div>
                <div v-if="keyCheckResult !== null" class="seo-mt-4">
                  <span v-if="keyCheckResult" class="seo-text-success seo-flex-center seo-gap-2">
                    <CheckCircleOutlined /> Key is accessible
                  </span>
                  <span v-else class="seo-text-error seo-flex-center seo-gap-2">
                    <CloseCircleOutlined /> Key is not accessible
                  </span>
                </div>
                <p class="seo-description seo-mt-4">
                  Use the Check Key button to verify that the key is accessible for search engines.
                </p>
              </div>
            </div>
            <div class="card-footer seo-flex-between">
              <a-button @click="resetSettings">Reset Options</a-button>
              <a-button type="primary" :loading="savingSettings" @click="saveSettings">Save Changes</a-button>
            </div>
          </div>
        </template>

        <!-- ============ HISTORY TAB ============ -->
        <template v-if="activeTab === 'history'">
          <div class="seo-card">
            <div class="seo-card-body">
              <!-- Filters Row -->
              <div class="seo-flex-between seo-mb-4 seo-flex-wrap seo-gap-3">
                <div class="history-filters seo-flex seo-gap-3 seo-items-center">
                  <a
                    v-for="f in historyFilters"
                    :key="f.value"
                    :class="['filter-link', { active: historyFilter === f.value }]"
                    href="#"
                    @click.prevent="historyFilter = f.value; historyPage = 1; fetchHistory()"
                  >{{ f.label }}</a>
                </div>
                <a-button :loading="clearingHistory" @click="clearHistory">Clear History</a-button>
              </div>

              <!-- Response Code Help -->
              <div class="seo-mb-4">
                <a-dropdown :trigger="['click']">
                  <a-button>
                    Response Code Help <DownOutlined />
                  </a-button>
                  <template #overlay>
                    <div class="response-help-table">
                      <table>
                        <thead>
                          <tr>
                            <th>Response Code</th>
                            <th>Response Message</th>
                            <th>Reasons</th>
                          </tr>
                        </thead>
                        <tbody>
                          <tr v-for="code in responseCodes" :key="code.code">
                            <td><strong>{{ code.code }}</strong></td>
                            <td>{{ code.message }}</td>
                            <td>{{ code.reason }}</td>
                          </tr>
                        </tbody>
                      </table>
                    </div>
                  </template>
                </a-dropdown>
              </div>

              <!-- Error State -->
              <div v-if="historyError && !historyLoading" class="seo-error-state">
                <div class="seo-error-state-icon"><WarningOutlined /></div>
                <div class="seo-error-state-title">Failed to load history</div>
                <div class="seo-error-state-text">Something went wrong while fetching history data.</div>
                <a-button type="primary" @click="fetchHistory">Retry</a-button>
              </div>

              <!-- History Table -->
              <a-table
                v-if="!historyError"
                :columns="historyColumns"
                :data-source="historyData"
                :loading="historyLoading"
                :pagination="historyPagination"
                row-key="id"
                size="middle"
                @change="onHistoryTableChange"
              >
                <template #bodyCell="{ column, record }">
                  <template v-if="column.key === 'time'">
                    {{ timeAgo(record.timestamp) }}
                  </template>
                  <template v-else-if="column.key === 'url'">
                    <a :href="record.url" target="_blank" rel="noopener noreferrer">{{ record.url }}</a>
                  </template>
                  <template v-else-if="column.key === 'response'">
                    <a-tag :color="responseColor(record.response_code)">{{ record.response_code }}</a-tag>
                  </template>
                </template>

                <template #emptyText>
                  <div class="seo-empty-state">
                    <div class="seo-empty-state-icon"><HistoryOutlined /></div>
                    <div class="seo-empty-state-title">No history yet</div>
                    <div class="seo-empty-state-text">Submission history will appear here after you submit URLs to the IndexNow API.</div>
                  </div>
                </template>
              </a-table>
            </div>
            <div class="card-footer seo-flex-between">
              <a-button @click="resetSettings">Reset Options</a-button>
              <a-button type="primary" :loading="savingSettings" @click="saveSettings">Save Changes</a-button>
            </div>
          </div>
        </template>

      </main>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import {
  ThunderboltOutlined,
  SettingOutlined,
  HistoryOutlined,
  DownOutlined,
  CheckCircleOutlined,
  CloseCircleOutlined,
  WarningOutlined,
} from '@ant-design/icons-vue'
import api from '@/js/api'
import { message } from 'ant-design-vue'

// --- Tab Navigation ---
const selectedKeys = ref(['submit'])
const mobileTab = ref('submit')
const activeTab = computed(() => selectedKeys.value[0] || 'submit')

watch(selectedKeys, (keys) => {
  if (keys[0]) mobileTab.value = keys[0]
})

function onMobileTabChange(key) {
  selectedKeys.value = [key]
}

// --- Config from PHP ---
const siteUrl = (typeof window !== 'undefined' && window.seoMaestroConfig?.homeUrl) || ''
const placeholderUrl = siteUrl ? siteUrl + '/hello-world' : 'https://example.com/hello-world'

// --- Submit URLs Tab ---
const urlsText = ref('')
const submitting = ref(false)
const submitResults = ref([])
const submitError = ref('')

async function submitUrls() {
  const urls = urlsText.value
    .split('\n')
    .map((u) => u.trim())
    .filter(Boolean)

  if (!urls.length) {
    message.warning('Please enter at least one URL')
    return
  }

  if (urls.length > 10000) {
    message.warning('Maximum 10,000 URLs allowed per submission')
    return
  }

  submitting.value = true
  submitError.value = ''
  submitResults.value = []

  try {
    const { data } = await api.post('/instant-indexing/submit', { urls })
    submitResults.value = data.results || []
    if (data.results?.length) {
      message.success(`Submitted ${data.results.length} URL(s)`)
    }
  } catch (e) {
    submitError.value = e.response?.data?.message || 'Failed to submit URLs'
  } finally {
    submitting.value = false
  }
}

function resetSubmitOptions() {
  urlsText.value = ''
  submitResults.value = []
  submitError.value = ''
}

// --- Settings Tab ---
const settings = ref({
  autoSubmitPostTypes: [],
  apiKey: '',
})
const originalSettings = ref({})
const postTypeOptions = ref([])
const savingSettings = ref(false)
const regeneratingKey = ref(false)
const checkingKey = ref(false)
const keyCheckResult = ref(null)

const keyLocationUrl = computed(() => {
  if (!settings.value.apiKey || !siteUrl) return ''
  return siteUrl + '/' + settings.value.apiKey + '.txt'
})

const allPostTypesSelected = computed(() => {
  return postTypeOptions.value.length > 0 &&
    settings.value.autoSubmitPostTypes.length === postTypeOptions.value.length
})

function toggleSelectAll() {
  if (allPostTypesSelected.value) {
    settings.value.autoSubmitPostTypes = []
  } else {
    settings.value.autoSubmitPostTypes = postTypeOptions.value.map((o) => o.value)
  }
}

async function loadSettings() {
  try {
    const { data } = await api.get('/settings')
    const vals = data.values?.instant_indexing || {}
    settings.value.apiKey = vals.api_key || ''
    settings.value.autoSubmitPostTypes = vals.auto_submit_post_types || []

    // Extract post type options from schema
    const fields = data.schema?.instant_indexing?.fields || {}
    if (fields.auto_submit_post_types?.options) {
      postTypeOptions.value = fields.auto_submit_post_types.options
    }

    originalSettings.value = JSON.parse(JSON.stringify(settings.value))
  } catch (e) {
    message.error('Failed to load settings')
  }
}

async function saveSettings() {
  savingSettings.value = true
  try {
    await api.post('/settings', {
      settings: {
        instant_indexing: {
          auto_submit_post_types: settings.value.autoSubmitPostTypes,
        },
      },
    })
    message.success('Settings saved')
    originalSettings.value = JSON.parse(JSON.stringify(settings.value))
  } catch (e) {
    message.error(e.response?.data?.message || 'Failed to save settings')
  } finally {
    savingSettings.value = false
  }
}

function resetSettings() {
  settings.value = JSON.parse(JSON.stringify(originalSettings.value))
  keyCheckResult.value = null
}

async function regenerateKey() {
  regeneratingKey.value = true
  try {
    const { data } = await api.post('/instant-indexing/regenerate-key')
    settings.value.apiKey = data.api_key || data.key || ''
    keyCheckResult.value = null
    message.success('API key regenerated')
  } catch (e) {
    message.error(e.response?.data?.message || 'Failed to regenerate key')
  } finally {
    regeneratingKey.value = false
  }
}

async function checkKey() {
  checkingKey.value = true
  keyCheckResult.value = null
  try {
    const { data } = await api.get('/instant-indexing/check-key')
    keyCheckResult.value = data.success === true
  } catch (e) {
    keyCheckResult.value = false
  } finally {
    checkingKey.value = false
  }
}

// --- History Tab ---
const historyData = ref([])
const historyLoading = ref(false)
const historyError = ref(false)
const historyFilter = ref('all')
const historyPage = ref(1)
const historyTotal = ref(0)
const clearingHistory = ref(false)

const historyFilters = [
  { label: 'All', value: 'all' },
  { label: 'Manual', value: 'manual' },
  { label: 'Auto', value: 'auto' },
]

const historyColumns = [
  { title: 'Time', key: 'time', width: 160 },
  { title: 'URL', key: 'url', ellipsis: true },
  { title: 'Response', key: 'response', width: 120, align: 'center' },
]

const historyPagination = computed(() => ({
  current: historyPage.value,
  pageSize: 20,
  total: historyTotal.value,
  showSizeChanger: false,
}))

async function fetchHistory() {
  historyLoading.value = true
  historyError.value = false
  try {
    const { data } = await api.get('/instant-indexing/history', {
      params: {
        filter: historyFilter.value,
        page: historyPage.value,
        per_page: 20,
      },
    })
    historyData.value = (data.history || data.items || []).map((item, idx) => ({
      ...item,
      id: item.id || idx,
    }))
    historyTotal.value = data.total || data.history?.length || 0
  } catch (e) {
    historyError.value = true
  } finally {
    historyLoading.value = false
  }
}

function onHistoryTableChange(pagination) {
  historyPage.value = pagination.current
  fetchHistory()
}

async function clearHistory() {
  clearingHistory.value = true
  try {
    await api.post('/instant-indexing/clear-history')
    historyData.value = []
    historyTotal.value = 0
    message.success('History cleared')
  } catch (e) {
    message.error(e.response?.data?.message || 'Failed to clear history')
  } finally {
    clearingHistory.value = false
  }
}

// --- Response Code Reference ---
const responseCodes = [
  { code: 200, message: 'OK', reason: 'The URL was successfully submitted to the IndexNow API.' },
  { code: 202, message: 'Accepted', reason: 'The URL was successfully submitted to the IndexNow API, but the API key will be checked later.' },
  { code: 400, message: 'Bad Request', reason: 'The request was invalid.' },
  { code: 403, message: 'Forbidden', reason: 'The key was invalid (e.g. key not found, file found but key not in the file).' },
  { code: 422, message: 'Unprocessable Entity', reason: 'The URLs don\'t belong to the host or the key is not matching the schema in the protocol.' },
  { code: 429, message: 'Too Many Requests', reason: 'Too Many Requests (potential Spam).' },
]

function responseColor(code) {
  const c = Number(code)
  if (c === 200) return 'green'
  if (c === 202) return 'blue'
  if (c === 400 || c === 422) return 'red'
  if (c === 403) return 'orange'
  if (c === 429) return 'red'
  return 'default'
}

// --- Time Ago Helper ---
function timeAgo(timestamp) {
  if (!timestamp) return '--'
  const now = Date.now()
  const then = new Date(timestamp).getTime()
  const diff = Math.floor((now - then) / 1000)

  if (diff < 60) return 'just now'
  if (diff < 3600) return Math.floor(diff / 60) + ' minutes ago'
  if (diff < 86400) return Math.floor(diff / 3600) + ' hours ago'
  if (diff < 604800) return Math.floor(diff / 86400) + ' days ago'
  if (diff < 2592000) return Math.floor(diff / 604800) + ' weeks ago'
  if (diff < 31536000) return Math.floor(diff / 2592000) + ' months ago'
  return Math.floor(diff / 31536000) + ' years ago'
}

// --- Init ---
onMounted(() => {
  loadSettings()
  fetchHistory()
})
</script>

<style scoped>
.instant-indexing-page {
  min-height: 100%;
}

.tab-heading {
  font-size: var(--seo-font-size-2xl);
  font-weight: var(--seo-font-weight-bold);
  color: var(--seo-gray-800);
  margin: 0 0 var(--seo-space-2) 0;
  text-align: center;
}

.field-label {
  display: block;
  font-size: var(--seo-font-size-md);
  font-weight: var(--seo-font-weight-medium);
  color: var(--seo-gray-700);
}

.card-footer {
  padding: var(--seo-space-4) var(--seo-space-6);
  border-top: 1px solid var(--seo-gray-200);
}

/* Sidebar overrides */
.sidebar-desktop :deep(.ant-menu-inline) {
  border: none;
}

.sidebar-desktop :deep(.ant-menu-item) {
  margin: var(--seo-space-1) 0;
  border-radius: var(--seo-radius-md);
}

.sidebar-desktop :deep(.ant-menu-item-selected) {
  font-weight: var(--seo-font-weight-medium);
}

/* Mobile tabs */
.tabs-mobile {
  display: none;
  margin-bottom: var(--seo-space-4);
}

/* Submit results */
.result-row {
  padding: var(--seo-space-2) var(--seo-space-3);
  border: 1px solid var(--seo-gray-200);
  border-radius: var(--seo-radius-md);
}

/* Settings fields */
.settings-field .select-toggle {
  font-size: var(--seo-font-size-sm);
  cursor: pointer;
}

/* History filters */
.filter-link {
  font-size: var(--seo-font-size-md);
  color: var(--seo-gray-500);
  text-decoration: none;
}

.filter-link::after {
  content: ' |';
  color: var(--seo-gray-300);
  margin-left: var(--seo-space-1);
}

.filter-link:last-child::after {
  content: '';
}

.filter-link.active {
  color: var(--seo-primary);
  font-weight: var(--seo-font-weight-semibold);
}

/* Response code help dropdown */
.response-help-table {
  background: #fff;
  border-radius: var(--seo-radius-lg);
  box-shadow: var(--seo-shadow-lg);
  padding: var(--seo-space-4);
  max-width: 600px;
  overflow: auto;
}

.response-help-table table {
  width: 100%;
  border-collapse: collapse;
}

.response-help-table th {
  font-weight: var(--seo-font-weight-semibold);
  text-align: left;
  padding: var(--seo-space-2) var(--seo-space-3);
  border-bottom: 2px solid var(--seo-gray-200);
  font-size: var(--seo-font-size-base);
  color: var(--seo-gray-700);
}

.response-help-table td {
  padding: var(--seo-space-3);
  border-bottom: 1px solid var(--seo-gray-100);
  font-size: var(--seo-font-size-base);
  color: var(--seo-gray-600);
  vertical-align: top;
}

.response-help-table tr:last-child td {
  border-bottom: none;
}

/* Responsive */
@media (max-width: 782px) {
  .sidebar-desktop {
    display: none;
  }

  .tabs-mobile {
    display: block;
  }

  .seo-settings-layout {
    flex-direction: column;
  }

  .seo-settings-content {
    padding: 0;
  }

  .tab-heading {
    font-size: var(--seo-font-size-xl);
  }
}
</style>
