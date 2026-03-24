<template>
  <div class="site-auditor">
    <!-- Audit Running - Progress -->
    <a-card v-if="status.state === 'running'" class="seo-mb-6">
      <template #title><span>Audit in Progress</span></template>
      <template #extra>
        <a-button danger :loading="cancelling" @click="confirmCancelAudit">Cancel</a-button>
      </template>
      <div class="progress-section">
        <a-progress
          :percent="progressPercent"
          status="active"
          :stroke-color="{ from: 'var(--seo-primary)', to: 'var(--seo-success)' }"
          :stroke-width="12"
        />
        <div class="progress-details">
          <span class="progress-count">{{ status.completed }} / {{ status.total }} posts processed</span>
          <span v-if="estimatedTimeLeft" class="progress-eta">
            ~{{ estimatedTimeLeft }} remaining
          </span>
        </div>
        <p v-if="status.current" class="progress-current">
          Currently auditing: <strong>{{ status.current }}</strong>
        </p>
      </div>
    </a-card>

    <!-- Error state -->
    <a-card v-else-if="auditError" class="seo-mb-6">
      <div class="seo-error-state">
        <div class="seo-error-state-icon"><ExclamationCircleOutlined /></div>
        <div class="seo-error-state-title">Failed to load audit data</div>
        <div class="seo-error-state-text">
          Something went wrong while fetching audit results. Please try again.
        </div>
        <a-button type="primary" @click="retryAudit">
          <template #icon><ReloadOutlined /></template>
          Retry
        </a-button>
      </div>
    </a-card>

    <!-- Idle / No results - Empty State -->
    <template v-else-if="!hasResults">
      <a-card class="seo-mb-6">
        <div class="seo-empty-state">
          <div class="audit-empty-icon">
            <svg viewBox="0 0 120 120" width="120" height="120" class="audit-gauge-icon" role="img" aria-label="No health score available yet">
              <circle cx="60" cy="60" r="50" fill="none" stroke="var(--seo-gray-200)" stroke-width="8" />
              <circle
                cx="60" cy="60" r="50"
                fill="none"
                stroke="var(--seo-gray-300)"
                stroke-width="8"
                stroke-dasharray="78.5, 235.6"
                stroke-dashoffset="-78.5"
                stroke-linecap="round"
              />
              <text x="60" y="58" text-anchor="middle" font-size="18" font-weight="600" fill="var(--seo-gray-400)">?</text>
              <text x="60" y="76" text-anchor="middle" font-size="10" fill="var(--seo-gray-400)">/ 100</text>
            </svg>
          </div>
          <div class="seo-empty-state-title">No audit run yet</div>
          <div class="seo-empty-state-text">
            Run a site-wide SEO audit to analyse all published content and discover issues affecting your search rankings.
          </div>
          <a-button type="primary" size="large" :loading="starting" @click="runAudit">
            <template #icon><SearchOutlined /></template>
            Run First Audit
          </a-button>
        </div>
      </a-card>
    </template>

    <!-- Results -->
    <template v-else>
      <!-- Header with Run Audit button -->
      <div class="results-header seo-mb-6">
        <div class="results-header-meta">
          <span class="seo-text-muted">Last audit: {{ relativeTime(results.completed_at) }}</span>
        </div>
        <a-button type="primary" :loading="starting" @click="runAudit">
          <template #icon><ReloadOutlined /></template>
          Run New Audit
        </a-button>
      </div>

      <!-- Health Score Gauge + Stats -->
      <a-row :gutter="[24, 24]" class="seo-mb-6">
        <a-col :xs="24" :md="8">
          <a-card class="score-gauge-card">
            <div class="score-gauge">
              <svg viewBox="0 0 120 120" width="140" height="140" role="img" :aria-label="'Site health score: ' + results.health_score + ' out of 100'">
                <defs>
                  <linearGradient :id="'gauge-grad'" x1="0%" y1="0%" x2="100%" y2="0%">
                    <stop offset="0%" :stop-color="gaugeGradientStart" />
                    <stop offset="100%" :stop-color="gaugeGradientEnd" />
                  </linearGradient>
                </defs>
                <circle cx="60" cy="60" r="50" fill="none" stroke="var(--seo-gray-200)" stroke-width="8" />
                <circle
                  cx="60" cy="60" r="50"
                  fill="none"
                  :stroke="'url(#gauge-grad)'"
                  stroke-width="8"
                  :stroke-dasharray="healthArc + ', 314.16'"
                  stroke-dashoffset="0"
                  stroke-linecap="round"
                  transform="rotate(-90 60 60)"
                  class="gauge-fill"
                />
                <text x="60" y="56" text-anchor="middle" font-size="26" font-weight="700" :fill="healthScoreColor">
                  {{ results.health_score }}
                </text>
                <text x="60" y="74" text-anchor="middle" font-size="11" fill="var(--seo-gray-500)">/ 100</text>
              </svg>
              <div class="score-gauge-label">Site Health Score</div>
              <div class="score-gauge-tier" :style="{ color: healthScoreColor }">{{ healthScoreLabel }}</div>
            </div>
          </a-card>
        </a-col>
        <a-col :xs="24" :md="8">
          <a-card>
            <a-statistic
              title="Average Post Score"
              :value="results.avg_post_score"
              suffix="/ 100"
              :value-style="{ fontWeight: 'var(--seo-font-weight-bold)', fontSize: 'var(--seo-font-size-2xl)' }"
            />
          </a-card>
        </a-col>
        <a-col :xs="24" :md="8">
          <a-card>
            <a-statistic
              title="Posts Audited"
              :value="results.total_posts"
              :value-style="{ fontWeight: 'var(--seo-font-weight-bold)', fontSize: 'var(--seo-font-size-2xl)' }"
            />
          </a-card>
        </a-col>
      </a-row>

      <!-- Score Distribution -->
      <a-card class="seo-mb-6">
        <template #title><span>Score Distribution</span></template>
        <a-row :gutter="[24, 16]">
          <a-col :xs="8">
            <div class="dist-item dist-item--good">
              <div class="dist-value">{{ results.distribution?.good || 0 }}</div>
              <div class="dist-label">Good (70+)</div>
            </div>
          </a-col>
          <a-col :xs="8">
            <div class="dist-item dist-item--ok">
              <div class="dist-value">{{ results.distribution?.ok || 0 }}</div>
              <div class="dist-label">OK (40-69)</div>
            </div>
          </a-col>
          <a-col :xs="8">
            <div class="dist-item dist-item--poor">
              <div class="dist-value">{{ results.distribution?.poor || 0 }}</div>
              <div class="dist-label">Poor (&lt;40)</div>
            </div>
          </a-col>
        </a-row>
      </a-card>

      <!-- Issues -->
      <a-card v-if="hasIssues" class="seo-mb-6 issues-card">
        <template #title><span>Issues Found</span></template>
        <template #extra>
          <div class="issue-counts">
            <a-badge v-if="criticalCount" :count="criticalCount" :number-style="{ backgroundColor: 'var(--seo-error)' }" />
            <a-badge v-if="warningCount" :count="warningCount" :number-style="{ backgroundColor: 'var(--seo-warning)' }" />
            <a-badge v-if="infoCount" :count="infoCount" :number-style="{ backgroundColor: 'var(--seo-info)' }" />
          </div>
        </template>

        <!-- Critical -->
        <template v-if="results.issues?.critical?.length">
          <div class="issue-group-header issue-group-header--critical">
            <ExclamationCircleOutlined />
            <span>Critical Issues</span>
            <a-badge :count="criticalCount" :number-style="{ backgroundColor: 'var(--seo-error)' }" />
          </div>
          <a-collapse class="issue-collapse">
            <a-collapse-panel
              v-for="(issue, idx) in results.issues.critical"
              :key="'critical-' + idx"
              :header="issue.title"
            >
              <template #extra>
                <a-tag color="red">Critical</a-tag>
              </template>
              <p>{{ issue.message }}</p>
              <a-table
                v-if="issue.posts?.length"
                :columns="postColumns"
                :data-source="issue.posts"
                :pagination="issue.posts.length > 10 ? { pageSize: 10 } : false"
                size="small"
                row-key="id"
              >
                <template #bodyCell="{ column, record }">
                  <template v-if="column.key === 'title'">
                    <a v-if="record.edit" :href="record.edit">{{ record.title }}</a>
                    <span v-else>{{ record.title }}</span>
                  </template>
                  <template v-if="column.key === 'detail'">
                    {{ record.detail || '' }}
                  </template>
                </template>
              </a-table>
            </a-collapse-panel>
          </a-collapse>
        </template>

        <!-- Warnings -->
        <template v-if="results.issues?.warning?.length">
          <div class="issue-group-header issue-group-header--warning">
            <WarningOutlined />
            <span>Warnings</span>
            <a-badge :count="warningCount" :number-style="{ backgroundColor: 'var(--seo-warning)' }" />
          </div>
          <a-collapse class="issue-collapse">
            <a-collapse-panel
              v-for="(issue, idx) in results.issues.warning"
              :key="'warning-' + idx"
              :header="issue.title"
            >
              <template #extra>
                <a-tag color="orange">Warning</a-tag>
              </template>
              <p>{{ issue.message }}</p>
              <a-table
                v-if="issue.posts?.length"
                :columns="postColumns"
                :data-source="issue.posts"
                :pagination="issue.posts.length > 10 ? { pageSize: 10 } : false"
                size="small"
                row-key="id"
              >
                <template #bodyCell="{ column, record }">
                  <template v-if="column.key === 'title'">
                    <a v-if="record.edit" :href="record.edit">{{ record.title }}</a>
                    <span v-else>{{ record.title }}</span>
                  </template>
                  <template v-if="column.key === 'detail'">
                    {{ record.detail || '' }}
                  </template>
                </template>
              </a-table>
            </a-collapse-panel>
          </a-collapse>
        </template>

        <!-- Info -->
        <template v-if="results.issues?.info?.length">
          <div class="issue-group-header issue-group-header--info">
            <InfoCircleOutlined />
            <span>Information</span>
            <a-badge :count="infoCount" :number-style="{ backgroundColor: 'var(--seo-info)' }" />
          </div>
          <a-collapse class="issue-collapse">
            <a-collapse-panel
              v-for="(issue, idx) in results.issues.info"
              :key="'info-' + idx"
              :header="issue.title"
            >
              <template #extra>
                <a-tag color="blue">Info</a-tag>
              </template>
              <p>{{ issue.message }}</p>
            </a-collapse-panel>
          </a-collapse>
        </template>
      </a-card>

      <a-card v-else class="seo-mb-6">
        <a-result status="success" title="No issues found" sub-title="Your site SEO looks great!" />
      </a-card>
    </template>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import {
  SearchOutlined,
  ReloadOutlined,
  ExclamationCircleOutlined,
  WarningOutlined,
  InfoCircleOutlined,
} from '@ant-design/icons-vue'
import { Modal, message } from 'ant-design-vue'
import api from '@/js/api'

const status = ref({ state: 'idle', total: 0, completed: 0, current: '' })
const results = ref({})
const starting = ref(false)
const cancelling = ref(false)
const auditError = ref(false)
let pollTimer = null
let pollStartTime = null
let pollStartCompleted = 0

const progressPercent = computed(() => {
  if (!status.value.total) return 0
  return Math.round((status.value.completed / status.value.total) * 100)
})

const estimatedTimeLeft = computed(() => {
  if (!pollStartTime || !status.value.total) return null
  const elapsed = (Date.now() - pollStartTime) / 1000
  const processed = status.value.completed - pollStartCompleted
  if (processed <= 0 || elapsed < 3) return null
  const rate = processed / elapsed
  const remaining = status.value.total - status.value.completed
  const secs = Math.round(remaining / rate)
  if (secs < 60) return secs + 's'
  return Math.ceil(secs / 60) + 'min'
})

const hasResults = computed(() => {
  return results.value && results.value.health_score !== undefined
})

const hasIssues = computed(() => {
  const issues = results.value?.issues
  if (!issues) return false
  return (issues.critical?.length || 0) + (issues.warning?.length || 0) + (issues.info?.length || 0) > 0
})

const criticalCount = computed(() => results.value?.issues?.critical?.length || 0)
const warningCount = computed(() => results.value?.issues?.warning?.length || 0)
const infoCount = computed(() => results.value?.issues?.info?.length || 0)

const healthScoreColor = computed(() => {
  const s = results.value.health_score
  if (s >= 90) return 'var(--seo-score-excellent)'
  if (s >= 70) return 'var(--seo-score-good)'
  if (s >= 50) return 'var(--seo-score-average)'
  if (s >= 30) return 'var(--seo-score-poor)'
  return 'var(--seo-score-critical)'
})

const healthScoreLabel = computed(() => {
  const s = results.value.health_score
  if (s >= 90) return 'Excellent'
  if (s >= 70) return 'Good'
  if (s >= 50) return 'Average'
  if (s >= 30) return 'Poor'
  return 'Critical'
})

const healthArc = computed(() => {
  return ((results.value.health_score || 0) / 100) * 314.16
})

const gaugeGradientStart = computed(() => {
  const s = results.value.health_score
  if (s >= 70) return 'var(--seo-score-good)'
  if (s >= 40) return 'var(--seo-score-average)'
  return 'var(--seo-score-critical)'
})

const gaugeGradientEnd = computed(() => {
  const s = results.value.health_score
  if (s >= 70) return 'var(--seo-score-excellent)'
  if (s >= 40) return 'var(--seo-score-poor)'
  return 'var(--seo-score-critical)'
})

const postColumns = [
  { title: 'Post', dataIndex: 'title', key: 'title' },
  { title: 'Detail', dataIndex: 'detail', key: 'detail' },
]

function relativeTime(dateStr) {
  if (!dateStr) return ''
  const date = new Date(dateStr)
  const now = new Date()
  const diffMs = now - date
  const diffMins = Math.floor(diffMs / 60000)
  if (diffMins < 1) return 'just now'
  if (diffMins < 60) return diffMins + 'm ago'
  const diffHours = Math.floor(diffMins / 60)
  if (diffHours < 24) return diffHours + 'h ago'
  const diffDays = Math.floor(diffHours / 24)
  if (diffDays < 30) return diffDays + 'd ago'
  return date.toLocaleDateString()
}

async function fetchStatus() {
  try {
    const { data } = await api.get('/site-audit/status')
    status.value = data
  } catch (e) {
    console.error('Failed to fetch audit status', e)
  }
}

async function fetchResults() {
  try {
    const { data } = await api.get('/site-audit/results')
    if (data && data.health_score !== undefined) {
      results.value = data
      auditError.value = false
    }
  } catch (e) {
    console.error('Failed to fetch audit results', e)
    auditError.value = true
  }
}

function startPolling() {
  stopPolling()
  pollStartTime = Date.now()
  pollStartCompleted = status.value.completed || 0
  pollTimer = setInterval(async () => {
    await fetchStatus()
    if (status.value.state !== 'running') {
      stopPolling()
      await fetchResults()
    }
  }, 3000)
}

function stopPolling() {
  if (pollTimer) {
    clearInterval(pollTimer)
    pollTimer = null
  }
  pollStartTime = null
}

async function runAudit() {
  starting.value = true
  auditError.value = false
  try {
    await api.post('/site-audit/run')
    await fetchStatus()
    if (status.value.state === 'running') {
      startPolling()
    }
  } catch (e) {
    console.error('Failed to start audit', e)
    auditError.value = true
    message.error(e.response?.data?.message || 'Failed to start audit')
  } finally {
    starting.value = false
  }
}

function confirmCancelAudit() {
  Modal.confirm({
    title: 'Cancel Audit?',
    content: 'This will stop the current audit. Any progress will be lost.',
    okText: 'Yes, Cancel',
    okType: 'danger',
    onOk: cancelAudit,
  })
}

async function cancelAudit() {
  cancelling.value = true
  try {
    await api.post('/site-audit/cancel')
    stopPolling()
    await fetchStatus()
  } catch (e) {
    console.error('Failed to cancel audit', e)
    message.error('Failed to cancel audit')
  } finally {
    cancelling.value = false
  }
}

function retryAudit() {
  auditError.value = false
  runAudit()
}

onMounted(async () => {
  await Promise.all([fetchStatus(), fetchResults()])
  if (status.value.state === 'running') {
    startPolling()
  }
})

onBeforeUnmount(() => {
  stopPolling()
})
</script>

<style scoped>
.site-auditor {
  padding: 0;
}

/* Progress section */
.progress-section {
  display: flex;
  flex-direction: column;
  gap: var(--seo-space-3);
}

.progress-details {
  display: flex;
  justify-content: space-between;
  align-items: center;
}

.progress-count {
  font-size: var(--seo-font-size-md);
  font-weight: var(--seo-font-weight-medium);
  color: var(--seo-gray-700);
}

.progress-eta {
  font-size: var(--seo-font-size-sm);
  color: var(--seo-gray-500);
}

.progress-current {
  color: var(--seo-gray-500);
  font-size: var(--seo-font-size-base);
  margin: 0;
}

/* Empty state */
.audit-empty-icon {
  margin-bottom: var(--seo-space-4);
}

.audit-gauge-icon {
  opacity: 0.7;
}

/* Results header */
.results-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
}

/* Score gauge */
.score-gauge-card {
  display: flex;
  align-items: center;
  justify-content: center;
  min-height: 100%;
}

.score-gauge {
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: var(--seo-space-4) 0;
}

.gauge-fill {
  transition: stroke-dasharray 0.8s cubic-bezier(0.16, 1, 0.3, 1);
}

@media (prefers-reduced-motion: reduce) {
  .gauge-fill {
    transition: none;
  }
}

.score-gauge-label {
  margin-top: var(--seo-space-2);
  font-size: var(--seo-font-size-md);
  font-weight: var(--seo-font-weight-medium);
  color: var(--seo-gray-600);
}

.score-gauge-tier {
  font-size: var(--seo-font-size-sm);
  font-weight: var(--seo-font-weight-semibold);
  margin-top: var(--seo-space-1);
}

/* Distribution items */
.dist-item {
  text-align: center;
  padding: var(--seo-space-4);
  border-radius: var(--seo-radius-lg);
}

.dist-item--good { background: var(--seo-success-light); }
.dist-item--ok { background: var(--seo-warning-light); }
.dist-item--poor { background: var(--seo-error-light); }

.dist-value {
  font-size: var(--seo-font-size-2xl);
  font-weight: var(--seo-font-weight-bold);
}

.dist-item--good .dist-value { color: var(--seo-success); }
.dist-item--ok .dist-value { color: var(--seo-warning); }
.dist-item--poor .dist-value { color: var(--seo-error); }

.dist-label {
  font-size: var(--seo-font-size-sm);
  color: var(--seo-gray-700);
  margin-top: var(--seo-space-1);
}

/* Issue groups */
.issue-group-header {
  display: flex;
  align-items: center;
  gap: var(--seo-space-2);
  font-size: var(--seo-font-size-md);
  font-weight: var(--seo-font-weight-semibold);
  margin: var(--seo-space-4) 0 var(--seo-space-2);
  padding-bottom: var(--seo-space-2);
  border-bottom: 1px solid var(--seo-gray-200);
}

.issue-group-header:first-child {
  margin-top: 0;
}

.issue-group-header--critical { color: var(--seo-error); }
.issue-group-header--warning { color: var(--seo-warning); }
.issue-group-header--info { color: var(--seo-info); }

.issue-collapse {
  margin-bottom: var(--seo-space-4);
}

.issue-counts {
  display: flex;
  gap: var(--seo-space-2);
}

/* Responsive */
@media (max-width: 782px) {
  .results-header {
    flex-direction: column;
    gap: var(--seo-space-3);
    align-items: flex-start;
  }

  .dist-item {
    padding: var(--seo-space-3);
  }

  .dist-value {
    font-size: var(--seo-font-size-xl);
  }
}
</style>
