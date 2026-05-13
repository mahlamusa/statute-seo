<template>
  <div class="instant-indexing-page fade-in">

    <!-- Tab switcher -->
    <div class="tabs" style="margin-bottom: 24px;">
      <button
        class="tab"
        :class="{ 'is-active': activeTab === 'submit' }"
        @click="activeTab = 'submit'"
      >
        {{ __( 'Submit URLs', 'seo-maestro' ) }}
      </button>
      <button
        class="tab"
        :class="{ 'is-active': activeTab === 'settings' }"
        @click="activeTab = 'settings'"
      >
        {{ __( 'Settings', 'seo-maestro' ) }}
      </button>
      <button
        class="tab"
        :class="{ 'is-active': activeTab === 'history' }"
        @click="activeTab = 'history'"
      >
        {{ __( 'History', 'seo-maestro' ) }}
      </button>
    </div>

    <!-- ============ SUBMIT URLS TAB ============ -->
    <template v-if="activeTab === 'submit'">
      <div class="card">
        <div class="card__head">
          <h2 class="h2">{{ __( 'Submit URLs', 'seo-maestro' ) }}</h2>
          <span class="dim">
            {{ __( 'Send URLs directly to the IndexNow API.', 'seo-maestro' ) }}
            <a href="https://www.indexnow.org/" target="_blank" rel="noopener noreferrer">{{ __( 'Learn more', 'seo-maestro' ) }}</a>.
          </span>
        </div>

        <div style="padding: 22px;">
          <Field
            :label="__( 'URLs to submit', 'seo-maestro' )"
            :hint="__( 'One URL per line. Maximum 10,000 URLs per submission.', 'seo-maestro' )"
          >
            <textarea
              v-model="urlsText"
              class="input"
              rows="8"
              :placeholder="placeholderUrl"
              :disabled="submitting"
            />
          </Field>

          <div style="margin-top: 16px;">
            <button
              class="btn btn--accent"
              :disabled="submitting"
              @click="submitUrls"
            >
              {{ submitting ? __( 'Submitting…', 'seo-maestro' ) : __( 'Submit URLs', 'seo-maestro' ) }}
            </button>
          </div>

          <!-- Submit Error -->
          <div
            v-if="submitError"
            class="card"
            style="margin-top: 16px; border-color: var(--red); background: rgba(222, 17, 53, 0.04);"
          >
            <div class="row" style="gap: 10px; align-items: flex-start; justify-content: space-between;">
              <span style="color: var(--red); font-size: 13.5px;">{{ submitError }}</span>
              <button
                class="btn btn--ghost btn--sm"
                style="flex-shrink: 0;"
                @click="submitError = ''"
              >
                {{ __( 'Dismiss', 'seo-maestro' ) }}
              </button>
            </div>
          </div>

          <!-- Submission Results -->
          <div v-if="submitResults.length" style="margin-top: 20px;">
            <div class="eyebrow" style="margin-bottom: 10px;">{{ __( 'Submission Results', 'seo-maestro' ) }}</div>
            <div class="audit-list">
              <div
                v-for="(result, idx) in submitResults"
                :key="idx"
                class="issue"
              >
                <div
                  class="issue__sev"
                  :class="result.response_code === 200 || result.response_code === 202 ? 'issue__sev--pass' : 'issue__sev--fail'"
                >
                  <Icon
                    :name="result.response_code === 200 || result.response_code === 202 ? 'check' : 'warn'"
                    :size="16"
                  />
                </div>
                <div class="issue__title mono" style="flex: 1; font-size: 12.5px; word-break: break-all;">
                  {{ result.url }}
                </div>
                <Pill :tone="result.response_code === 200 || result.response_code === 202 ? 'green' : 'red'">
                  {{ result.response_code }}
                </Pill>
              </div>
            </div>
          </div>
        </div>
      </div>
    </template>

    <!-- ============ SETTINGS TAB ============ -->
    <template v-if="activeTab === 'settings'">
      <div class="card">
        <div class="card__head">
          <h2 class="h2">{{ __( 'Settings', 'seo-maestro' ) }}</h2>
          <span class="dim">
            {{ __( 'Instant Indexing module settings.', 'seo-maestro' ) }}
            <a href="https://www.indexnow.org/" target="_blank" rel="noopener noreferrer">{{ __( 'Learn more', 'seo-maestro' ) }}</a>.
          </span>
        </div>

        <div style="padding: 22px; display: flex; flex-direction: column; gap: 20px;">

          <!-- Auto-Submit Post Types -->
          <Field
            :label="__( 'Auto-Submit Post Types', 'seo-maestro' )"
            :hint="__( 'Submit posts from these post types automatically to the IndexNow API when a post is published, updated, or deleted.', 'seo-maestro' )"
          >
            <div class="row" style="gap: 8px; margin-bottom: 8px;">
              <a
                class="select-toggle"
                href="#"
                @click.prevent="toggleSelectAll"
              >
                {{ allPostTypesSelected ? __( 'Deselect All', 'seo-maestro' ) : __( 'Select All', 'seo-maestro' ) }}
              </a>
            </div>
            <a-select
              v-model:value="settings.autoSubmitPostTypes"
              mode="multiple"
              :options="postTypeOptions"
              :placeholder="__( 'Select post types', 'seo-maestro' )"
              style="width: 100%;"
              :max-tag-count="4"
            />
          </Field>

          <!-- API Key -->
          <Field
            :label="__( 'API Key', 'seo-maestro' )"
            :hint="__( 'The IndexNow API key proves the ownership of the site. It is generated automatically.', 'seo-maestro' )"
          >
            <div class="row" style="gap: 10px; align-items: center;">
              <input
                :value="settings.apiKey"
                class="input"
                readonly
                style="flex: 1;"
              />
              <a-popconfirm
                :title="__( 'Regenerate the API key? The old key file will be replaced.', 'seo-maestro' )"
                @confirm="regenerateKey"
              >
                <button class="btn btn--ghost" :disabled="regeneratingKey">
                  {{ regeneratingKey ? __( 'Regenerating…', 'seo-maestro' ) : __( 'Change Key', 'seo-maestro' ) }}
                </button>
              </a-popconfirm>
            </div>
          </Field>

          <!-- API Key Location -->
          <Field
            :label="__( 'API Key Location', 'seo-maestro' )"
            :hint="__( 'Use the Check Key button to verify that the key is accessible for search engines.', 'seo-maestro' )"
          >
            <div class="row" style="gap: 10px; align-items: center;">
              <input
                :value="keyLocationUrl"
                class="input"
                readonly
                style="flex: 1;"
              />
              <button class="btn btn--ghost" :disabled="checkingKey" @click="checkKey">
                {{ checkingKey ? __( 'Checking…', 'seo-maestro' ) : __( 'Check Key', 'seo-maestro' ) }}
              </button>
            </div>
            <div v-if="keyCheckResult !== null" style="margin-top: 8px;">
              <span v-if="keyCheckResult" style="color: var(--green); font-size: 13px; display: flex; align-items: center; gap: 6px;">
                <Icon name="check" :size="14" /> {{ __( 'Key is accessible', 'seo-maestro' ) }}
              </span>
              <span v-else style="color: var(--red); font-size: 13px; display: flex; align-items: center; gap: 6px;">
                <Icon name="warn" :size="14" /> {{ __( 'Key is not accessible', 'seo-maestro' ) }}
              </span>
            </div>
          </Field>

        </div>

        <div class="card__foot row" style="gap: 10px; justify-content: flex-end; padding: 16px 22px; border-top: 1px solid var(--line);">
          <button class="btn btn--ghost" @click="resetSettings">{{ __( 'Reset Options', 'seo-maestro' ) }}</button>
          <button class="btn btn--accent" :disabled="savingSettings" @click="saveSettings">
            {{ savingSettings ? __( 'Saving…', 'seo-maestro' ) : __( 'Save Changes', 'seo-maestro' ) }}
          </button>
        </div>
      </div>
    </template>

    <!-- ============ HISTORY TAB ============ -->
    <template v-if="activeTab === 'history'">
      <div class="card" style="margin-bottom: 16px; padding: 16px 22px;">
        <div class="row" style="gap: 12px; align-items: center; justify-content: space-between; flex-wrap: wrap;">
          <!-- Filter links -->
          <div class="row" style="gap: 0;">
            <a
              v-for="f in historyFilters"
              :key="f.value"
              :class="['filter-link', { 'is-active': historyFilter === f.value }]"
              href="#"
              @click.prevent="historyFilter = f.value; historyPage = 1; fetchHistory()"
            >
              {{ f.label }}
            </a>
          </div>

          <!-- Response Code Help -->
          <div class="row" style="gap: 10px; align-items: center;">
            <a-dropdown :trigger="['click']">
              <button class="btn btn--ghost btn--sm">
                {{ __( 'Response Code Help', 'seo-maestro' ) }} <Icon name="chevron-down" :size="12" style="margin-left: 4px;" />
              </button>
              <template #overlay>
                <div class="response-help-panel">
                  <table class="table">
                    <thead>
                      <tr>
                        <th>{{ __( 'Code', 'seo-maestro' ) }}</th>
                        <th>{{ __( 'Message', 'seo-maestro' ) }}</th>
                        <th>{{ __( 'Reason', 'seo-maestro' ) }}</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr v-for="code in responseCodes" :key="code.code">
                        <td><span class="mono">{{ code.code }}</span></td>
                        <td>{{ code.message }}</td>
                        <td class="dim" style="font-size: 12px;">{{ code.reason }}</td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </template>
            </a-dropdown>

            <a-popconfirm :title="__( 'Clear all submission history? This cannot be undone.', 'seo-maestro' )" @confirm="clearHistory">
              <button class="btn btn--ghost btn--sm" :disabled="clearingHistory">
                {{ clearingHistory ? __( 'Clearing…', 'seo-maestro' ) : __( 'Clear History', 'seo-maestro' ) }}
              </button>
            </a-popconfirm>
          </div>
        </div>
      </div>

      <!-- Error State -->
      <div
        v-if="historyError && !historyLoading"
        class="card"
        style="border-color: var(--red); background: rgba(222, 17, 53, 0.04); padding: 32px; text-align: center;"
      >
        <div style="color: var(--red); font-size: 32px; margin-bottom: 10px;">
          <Icon name="warn" :size="32" />
        </div>
        <div style="font-weight: 600; margin-bottom: 6px;">{{ __( 'Failed to load history', 'seo-maestro' ) }}</div>
        <div class="dim" style="margin-bottom: 16px;">{{ __( 'Something went wrong while fetching history data.', 'seo-maestro' ) }}</div>
        <button class="btn btn--accent btn--sm" @click="fetchHistory">{{ __( 'Retry', 'seo-maestro' ) }}</button>
      </div>

      <!-- History Table -->
      <div v-if="!historyError" class="card" style="padding: 0; overflow: hidden;">
        <div style="overflow-x: auto;">
          <table class="table" style="width: 100%;">
            <thead>
              <tr>
                <th>{{ __( 'Time', 'seo-maestro' ) }}</th>
                <th>{{ __( 'URL', 'seo-maestro' ) }}</th>
                <th style="width: 120px; text-align: center;">{{ __( 'Response', 'seo-maestro' ) }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="historyLoading">
                <td colspan="3" style="text-align: center; padding: 32px;" class="dim">{{ __( 'Loading…', 'seo-maestro' ) }}</td>
              </tr>
              <template v-else>
                <tr v-for="record in historyData" :key="record.id">
                  <td style="width: 160px; white-space: nowrap;">
                    <span class="dim" style="font-size: 12.5px;">{{ timeAgo(record.timestamp) }}</span>
                  </td>
                  <td>
                    <a :href="record.url" target="_blank" rel="noopener noreferrer" class="mono" style="font-size: 12.5px; word-break: break-all;">
                      {{ record.url }}
                    </a>
                  </td>
                  <td style="text-align: center;">
                    <Pill :tone="responseColor(record.response_code) === 'green' ? 'green' : responseColor(record.response_code) === 'blue' ? 'neutral' : 'red'">
                      {{ record.response_code }}
                    </Pill>
                  </td>
                </tr>
                <tr v-if="!historyData.length">
                  <td colspan="3" style="text-align: center; padding: 32px;" class="dim">
                    {{ __( 'No submission history yet.', 'seo-maestro' ) }}
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>

        <!-- Pagination -->
        <div
          v-if="historyTotal > 20"
          class="row"
          style="padding: 12px 22px; gap: 8px; border-top: 1px solid var(--line); justify-content: space-between; align-items: center;"
        >
          <span class="dim" style="font-size: 12.5px;">{{ historyTotal }} entries</span>
          <div class="row" style="gap: 6px;">
            <button
              class="btn btn--ghost btn--sm"
              :disabled="historyPage <= 1"
              @click="historyPage--; fetchHistory()"
            >
              {{ __( 'Prev', 'seo-maestro' ) }}
            </button>
            <span class="dim" style="font-size: 13px; padding: 0 6px;">
              {{ historyPage }} / {{ Math.max(1, Math.ceil(historyTotal / 20)) }}
            </span>
            <button
              class="btn btn--ghost btn--sm"
              :disabled="historyPage >= Math.ceil(historyTotal / 20)"
              @click="historyPage++; fetchHistory()"
            >
              {{ __( 'Next', 'seo-maestro' ) }}
            </button>
          </div>
        </div>
      </div>
    </template>

  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { __, sprintf, _n } from '@wordpress/i18n'
import { message } from 'ant-design-vue'
import api from '@/js/api'
import Pill from '@/js/components/ui/Pill.vue'
import Icon from '@/js/components/ui/Icon.vue'
import Field from '@/js/components/ui/Field.vue'

const activeTab = ref('submit')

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
    message.warning( __( 'Please enter at least one URL', 'seo-maestro' ) )
    return
  }

  if (urls.length > 10000) {
    message.warning( __( 'Maximum 10,000 URLs allowed per submission', 'seo-maestro' ) )
    return
  }

  submitting.value = true
  submitError.value = ''
  submitResults.value = []

  try {
    const { data } = await api.post('/instant-indexing/submit', { urls })
    submitResults.value = data.results || []
    if (data.results?.length) {
      message.success(
        sprintf(
          /* translators: %d: number of URLs submitted */
          _n( 'Submitted %d URL', 'Submitted %d URLs', data.results.length, 'seo-maestro' ),
          data.results.length,
        )
      )
    }
  } catch (e) {
    submitError.value = e.response?.data?.message || __( 'Failed to submit URLs', 'seo-maestro' )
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
    message.error( __( 'Failed to load settings', 'seo-maestro' ) )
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
    message.success( __( 'Settings saved', 'seo-maestro' ) )
    originalSettings.value = JSON.parse(JSON.stringify(settings.value))
  } catch (e) {
    message.error(e.response?.data?.message || __( 'Failed to save settings', 'seo-maestro' ) )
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
    message.success( __( 'API key regenerated', 'seo-maestro' ) )
  } catch (e) {
    message.error(e.response?.data?.message || __( 'Failed to regenerate key', 'seo-maestro' ) )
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

const historyFilters = computed(() => [
  { label: __( 'All', 'seo-maestro' ), value: 'all' },
  { label: __( 'Manual', 'seo-maestro' ), value: 'manual' },
  { label: __( 'Auto', 'seo-maestro' ), value: 'auto' },
])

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
    message.success( __( 'History cleared', 'seo-maestro' ) )
  } catch (e) {
    message.error(e.response?.data?.message || __( 'Failed to clear history', 'seo-maestro' ) )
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
  { code: 422, message: 'Unprocessable Entity', reason: "The URLs don't belong to the host or the key is not matching the schema in the protocol." },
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

  if (diff < 60) return __( 'just now', 'seo-maestro' )
  if (diff < 3600) {
    const mins = Math.floor(diff / 60)
    return sprintf(
      /* translators: %d: number of minutes */
      _n( '%d minute ago', '%d minutes ago', mins, 'seo-maestro' ),
      mins,
    )
  }
  if (diff < 86400) {
    const hours = Math.floor(diff / 3600)
    return sprintf(
      /* translators: %d: number of hours */
      _n( '%d hour ago', '%d hours ago', hours, 'seo-maestro' ),
      hours,
    )
  }
  if (diff < 604800) {
    const days = Math.floor(diff / 86400)
    return sprintf(
      /* translators: %d: number of days */
      _n( '%d day ago', '%d days ago', days, 'seo-maestro' ),
      days,
    )
  }
  if (diff < 2592000) {
    const weeks = Math.floor(diff / 604800)
    return sprintf(
      /* translators: %d: number of weeks */
      _n( '%d week ago', '%d weeks ago', weeks, 'seo-maestro' ),
      weeks,
    )
  }
  if (diff < 31536000) {
    const months = Math.floor(diff / 2592000)
    return sprintf(
      /* translators: %d: number of months */
      _n( '%d month ago', '%d months ago', months, 'seo-maestro' ),
      months,
    )
  }
  const years = Math.floor(diff / 31536000)
  return sprintf(
    /* translators: %d: number of years */
    _n( '%d year ago', '%d years ago', years, 'seo-maestro' ),
    years,
  )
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

.filter-link {
  font-size: 13px;
  color: var(--dim, #888);
  text-decoration: none;
  padding: 0 10px;
  border-right: 1px solid var(--line);
}

.filter-link:last-child {
  border-right: none;
}

.filter-link.is-active {
  color: var(--accent);
  font-weight: 600;
}

.select-toggle {
  font-size: 12.5px;
  cursor: pointer;
}

.response-help-panel {
  background: #fff;
  border-radius: var(--radius-md, 8px);
  box-shadow: 0 8px 24px rgba(0, 0, 0, 0.12);
  padding: 12px;
  max-width: 560px;
  overflow: auto;
}
</style>
