<template>
  <div class="site-auditor">
    <!-- Error state -->
    <a-card v-if="auditError" class="seo-mb-6">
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
      <div v-if="hasIssues" class="issues-section seo-mb-6">
        <!-- Issues Summary Bar -->
        <div class="issues-summary-bar">
          <h3 class="issues-summary-title">Issues Found</h3>
          <div class="issues-summary-counts">
            <div v-if="criticalCount" class="issue-summary-chip issue-summary-chip--critical">
              <ExclamationCircleOutlined />
              <span>{{ criticalCount }} Critical</span>
            </div>
            <div v-if="warningCount" class="issue-summary-chip issue-summary-chip--warning">
              <WarningOutlined />
              <span>{{ warningCount }} Warning{{ warningCount > 1 ? 's' : '' }}</span>
            </div>
            <div v-if="infoCount" class="issue-summary-chip issue-summary-chip--info">
              <InfoCircleOutlined />
              <span>{{ infoCount }} Info</span>
            </div>
          </div>
        </div>

        <!-- Critical Issues -->
        <div v-if="results.issues?.critical?.length" class="issue-group">
          <div class="issue-group-header-bar issue-group-header-bar--critical">
            <div class="issue-group-header-left">
              <div class="issue-group-icon">
                <ExclamationCircleOutlined />
              </div>
              <div class="issue-group-title">
                <span class="issue-group-label">Critical Issues</span>
                <span class="issue-group-desc">Require immediate attention</span>
              </div>
            </div>
            <div class="issue-group-count issue-group-count--critical">{{ criticalCount }}</div>
          </div>
          <div class="issue-cards">
            <div
              v-for="(issue, idx) in results.issues.critical"
              :key="'critical-' + idx"
              class="issue-card issue-card--critical"
            >
              <div class="issue-card-header" @click="toggleIssue('critical', idx)">
                <div class="issue-card-header-left">
                  <span class="issue-card-title">{{ issue.title }}</span>
                  <span v-if="issue.posts?.length" class="issue-card-affected">
                    {{ issue.posts.length }} post{{ issue.posts.length > 1 ? 's' : '' }} affected
                  </span>
                </div>
                <div class="issue-card-header-right">
                  <a-tag color="error" class="issue-card-tag">Critical</a-tag>
                  <DownOutlined class="issue-card-chevron" :class="{ 'issue-card-chevron--expanded': expandedIssues.critical?.includes(idx) }" />
                </div>
              </div>
              <div v-if="expandedIssues.critical?.includes(idx)" class="issue-card-body">
                <p class="issue-card-message">{{ issue.message }}</p>
                <div v-if="issue.posts?.length" class="issue-posts-list">
                  <div class="issue-posts-header">
                    <span>Post</span>
                    <span>Details</span>
                  </div>
                  <div
                    v-for="post in issue.posts.slice(0, showAllPosts.critical?.[idx] ? undefined : 5)"
                    :key="post.id"
                    class="issue-post-row"
                  >
                    <a v-if="post.edit" :href="post.edit" class="issue-post-link">{{ post.title }}</a>
                    <span v-else class="issue-post-title">{{ post.title }}</span>
                    <span class="issue-post-detail">{{ post.detail || '—' }}</span>
                  </div>
                  <button
                    v-if="issue.posts.length > 5"
                    class="issue-show-more"
                    @click="toggleShowAllPosts('critical', idx)"
                  >
                    {{ showAllPosts.critical?.[idx] ? 'Show less' : `Show all ${issue.posts.length} posts` }}
                    <DownOutlined class="issue-show-more-icon" :class="{ 'issue-show-more-icon--expanded': showAllPosts.critical?.[idx] }" />
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Warnings -->
        <div v-if="results.issues?.warning?.length" class="issue-group">
          <div class="issue-group-header-bar issue-group-header-bar--warning">
            <div class="issue-group-header-left">
              <div class="issue-group-icon">
                <WarningOutlined />
              </div>
              <div class="issue-group-title">
                <span class="issue-group-label">Warnings</span>
                <span class="issue-group-desc">Should be reviewed when possible</span>
              </div>
            </div>
            <div class="issue-group-count issue-group-count--warning">{{ warningCount }}</div>
          </div>
          <div class="issue-cards">
            <div
              v-for="(issue, idx) in results.issues.warning"
              :key="'warning-' + idx"
              class="issue-card issue-card--warning"
            >
              <div class="issue-card-header" @click="toggleIssue('warning', idx)">
                <div class="issue-card-header-left">
                  <span class="issue-card-title">{{ issue.title }}</span>
                  <span v-if="issue.posts?.length" class="issue-card-affected">
                    {{ issue.posts.length }} post{{ issue.posts.length > 1 ? 's' : '' }} affected
                  </span>
                </div>
                <div class="issue-card-header-right">
                  <a-tag color="warning" class="issue-card-tag">Warning</a-tag>
                  <DownOutlined class="issue-card-chevron" :class="{ 'issue-card-chevron--expanded': expandedIssues.warning?.includes(idx) }" />
                </div>
              </div>
              <div v-if="expandedIssues.warning?.includes(idx)" class="issue-card-body">
                <p class="issue-card-message">{{ issue.message }}</p>
                <div v-if="issue.posts?.length" class="issue-posts-list">
                  <div class="issue-posts-header">
                    <span>Post</span>
                    <span>Details</span>
                  </div>
                  <div
                    v-for="post in issue.posts.slice(0, showAllPosts.warning?.[idx] ? undefined : 5)"
                    :key="post.id"
                    class="issue-post-row"
                  >
                    <a v-if="post.edit" :href="post.edit" class="issue-post-link">{{ post.title }}</a>
                    <span v-else class="issue-post-title">{{ post.title }}</span>
                    <span class="issue-post-detail">{{ post.detail || '—' }}</span>
                  </div>
                  <button
                    v-if="issue.posts.length > 5"
                    class="issue-show-more"
                    @click="toggleShowAllPosts('warning', idx)"
                  >
                    {{ showAllPosts.warning?.[idx] ? 'Show less' : `Show all ${issue.posts.length} posts` }}
                    <DownOutlined class="issue-show-more-icon" :class="{ 'issue-show-more-icon--expanded': showAllPosts.warning?.[idx] }" />
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Info -->
        <div v-if="results.issues?.info?.length" class="issue-group">
          <div class="issue-group-header-bar issue-group-header-bar--info">
            <div class="issue-group-header-left">
              <div class="issue-group-icon">
                <InfoCircleOutlined />
              </div>
              <div class="issue-group-title">
                <span class="issue-group-label">Information</span>
                <span class="issue-group-desc">Suggestions for improvement</span>
              </div>
            </div>
            <div class="issue-group-count issue-group-count--info">{{ infoCount }}</div>
          </div>
          <div class="issue-cards">
            <div
              v-for="(issue, idx) in results.issues.info"
              :key="'info-' + idx"
              class="issue-card issue-card--info"
            >
              <div class="issue-card-header" @click="toggleIssue('info', idx)">
                <div class="issue-card-header-left">
                  <span class="issue-card-title">{{ issue.title }}</span>
                </div>
                <div class="issue-card-header-right">
                  <a-tag color="processing" class="issue-card-tag">Info</a-tag>
                  <DownOutlined class="issue-card-chevron" :class="{ 'issue-card-chevron--expanded': expandedIssues.info?.includes(idx) }" />
                </div>
              </div>
              <div v-if="expandedIssues.info?.includes(idx)" class="issue-card-body">
                <p class="issue-card-message">{{ issue.message }}</p>
              </div>
            </div>
          </div>
        </div>
      </div>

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
  DownOutlined,
} from '@ant-design/icons-vue'
import { Modal, message } from 'ant-design-vue'
import api from '@/js/api'

const emit = defineEmits(['audit-started', 'audit-progress', 'audit-finished'])

const status = ref({ state: 'idle', total: 0, completed: 0, current: '' })
const results = ref({})
const starting = ref(false)
const cancelling = ref(false)
const auditError = ref(false)
const expandedIssues = ref({ critical: [], warning: [], info: [] })
const showAllPosts = ref({ critical: {}, warning: {}, info: {} })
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

function toggleIssue(severity, idx) {
  const list = expandedIssues.value[severity]
  const pos = list.indexOf(idx)
  if (pos === -1) {
    list.push(idx)
  } else {
    list.splice(pos, 1)
  }
}

function toggleShowAllPosts(severity, idx) {
  const current = showAllPosts.value[severity][idx]
  showAllPosts.value[severity][idx] = !current
}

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
    try {
      // Call process-next to advance the audit synchronously (doesn't rely on wp-cron).
      const { data } = await api.post('/site-audit/process-next')
      status.value = { ...status.value, ...data }
    } catch (e) {
      await fetchStatus()
    }
    if (status.value.state === 'running') {
      emit('audit-progress', {
        completed: status.value.completed,
        total: status.value.total,
        current: status.value.current,
      })
    } else {
      stopPolling()
      emit('audit-finished')
      await fetchResults()
    }
  }, 2000)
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
      emit('audit-started')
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
    emit('audit-finished')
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
    emit('audit-started')
    emit('audit-progress', {
      completed: status.value.completed,
      total: status.value.total,
      current: status.value.current,
    })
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

/* Issues Section - New Design */
.issues-section {
  display: flex;
  flex-direction: column;
  gap: var(--seo-space-6);
}

.issues-summary-bar {
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: var(--seo-space-4);
  padding: var(--seo-space-5) var(--seo-space-6);
  background: var(--seo-gradient-card);
  border-radius: var(--seo-radius-lg);
  border: 1px solid var(--seo-gray-200);
  box-shadow: var(--seo-shadow-sm);
}

.issues-summary-title {
  font-size: var(--seo-font-size-lg);
  font-weight: var(--seo-font-weight-semibold);
  color: var(--seo-gray-900);
  margin: 0;
}

.issues-summary-counts {
  display: flex;
  gap: var(--seo-space-3);
  flex-wrap: wrap;
}

.issue-summary-chip {
  display: inline-flex;
  align-items: center;
  gap: var(--seo-space-2);
  padding: var(--seo-space-2) var(--seo-space-3);
  border-radius: var(--seo-radius-md);
  font-size: var(--seo-font-size-sm);
  font-weight: var(--seo-font-weight-medium);
}

.issue-summary-chip--critical {
  background: var(--seo-error-light);
  color: var(--seo-error);
}

.issue-summary-chip--warning {
  background: var(--seo-warning-light);
  color: var(--seo-warning-dark);
}

.issue-summary-chip--info {
  background: var(--seo-info-light);
  color: var(--seo-info);
}

/* Issue Groups */
.issue-group {
  display: flex;
  flex-direction: column;
  gap: var(--seo-space-3);
}

.issue-group-header-bar {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: var(--seo-space-4) var(--seo-space-5);
  border-radius: var(--seo-radius-lg);
  transition: background-color var(--seo-transition-fast);
}

.issue-group-header-bar--critical {
  background: linear-gradient(135deg, var(--seo-error-light) 0%, oklch(97% 0.015 25) 100%);
  border-left: 4px solid var(--seo-error);
}

.issue-group-header-bar--warning {
  background: linear-gradient(135deg, var(--seo-warning-light) 0%, oklch(97% 0.015 85) 100%);
  border-left: 4px solid var(--seo-warning);
}

.issue-group-header-bar--info {
  background: linear-gradient(135deg, var(--seo-info-light) 0%, oklch(97% 0.015 250) 100%);
  border-left: 4px solid var(--seo-info);
}

.issue-group-header-left {
  display: flex;
  align-items: center;
  gap: var(--seo-space-3);
}

.issue-group-icon {
  width: 40px;
  height: 40px;
  border-radius: var(--seo-radius-md);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 18px;
}

.issue-group-header-bar--critical .issue-group-icon {
  background: var(--seo-error);
  color: #fff;
  box-shadow: var(--seo-shadow-error);
}

.issue-group-header-bar--warning .issue-group-icon {
  background: var(--seo-warning);
  color: #fff;
  box-shadow: var(--seo-shadow-warning);
}

.issue-group-header-bar--info .issue-group-icon {
  background: var(--seo-info);
  color: #fff;
  box-shadow: 0 4px 12px oklch(60% 0.15 250 / 0.25);
}

.issue-group-title {
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.issue-group-label {
  font-size: var(--seo-font-size-md);
  font-weight: var(--seo-font-weight-semibold);
  color: var(--seo-gray-900);
}

.issue-group-desc {
  font-size: var(--seo-font-size-sm);
  color: var(--seo-gray-500);
}

.issue-group-count {
  font-size: var(--seo-font-size-2xl);
  font-weight: var(--seo-font-weight-bold);
  padding: var(--seo-space-2) var(--seo-space-4);
  border-radius: var(--seo-radius-md);
  min-width: 50px;
  text-align: center;
}

.issue-group-count--critical {
  background: var(--seo-error);
  color: #fff;
  box-shadow: var(--seo-shadow-error);
}

.issue-group-count--warning {
  background: var(--seo-warning);
  color: #fff;
  box-shadow: var(--seo-shadow-warning);
}

.issue-group-count--info {
  background: var(--seo-info);
  color: #fff;
  box-shadow: 0 4px 12px oklch(60% 0.15 250 / 0.25);
}

/* Issue Cards */
.issue-cards {
  display: flex;
  flex-direction: column;
  gap: var(--seo-space-3);
}

.issue-card {
  background: #fff;
  border-radius: var(--seo-radius-lg);
  border: 1px solid var(--seo-gray-200);
  overflow: hidden;
  transition: box-shadow var(--seo-transition-normal), border-color var(--seo-transition-fast);
}

.issue-card:hover {
  box-shadow: var(--seo-shadow-md);
}

.issue-card--critical {
  border-left: 3px solid var(--seo-error);
}

.issue-card--warning {
  border-left: 3px solid var(--seo-warning);
}

.issue-card--info {
  border-left: 3px solid var(--seo-info);
}

.issue-card-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: var(--seo-space-4) var(--seo-space-5);
  cursor: pointer;
  user-select: none;
  transition: background-color var(--seo-transition-fast);
}

.issue-card-header:hover {
  background: var(--seo-gray-50);
}

.issue-card-header-left {
  display: flex;
  flex-direction: column;
  gap: 4px;
  min-width: 0;
  flex: 1;
}

.issue-card-title {
  font-size: var(--seo-font-size-base);
  font-weight: var(--seo-font-weight-medium);
  color: var(--seo-gray-900);
}

.issue-card-affected {
  font-size: var(--seo-font-size-sm);
  color: var(--seo-gray-500);
}

.issue-card-header-right {
  display: flex;
  align-items: center;
  gap: var(--seo-space-3);
  flex-shrink: 0;
}

.issue-card-tag {
  font-size: var(--seo-font-size-xs);
  font-weight: var(--seo-font-weight-medium);
}

.issue-card-chevron {
  font-size: 12px;
  color: var(--seo-gray-400);
  transition: transform var(--seo-transition-fast);
}

.issue-card-chevron--expanded {
  transform: rotate(180deg);
}

.issue-card-body {
  padding: 0 var(--seo-space-5) var(--seo-space-5);
  border-top: 1px solid var(--seo-gray-100);
  animation: seo-fade-in 0.2s ease;
}

.issue-card-message {
  margin: var(--seo-space-4) 0;
  font-size: var(--seo-font-size-base);
  color: var(--seo-gray-600);
  line-height: var(--seo-line-height-relaxed);
}

/* Posts List */
.issue-posts-list {
  background: var(--seo-gray-50);
  border-radius: var(--seo-radius-md);
  overflow: hidden;
}

.issue-posts-header {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: var(--seo-space-4);
  padding: var(--seo-space-3) var(--seo-space-4);
  background: var(--seo-gray-100);
  font-size: var(--seo-font-size-sm);
  font-weight: var(--seo-font-weight-semibold);
  color: var(--seo-gray-600);
  text-transform: uppercase;
  letter-spacing: 0.5px;
}

.issue-post-row {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: var(--seo-space-4);
  padding: var(--seo-space-3) var(--seo-space-4);
  border-top: 1px solid var(--seo-gray-200);
  transition: background-color var(--seo-transition-fast);
}

.issue-post-row:hover {
  background: #fff;
}

.issue-post-link {
  color: var(--seo-primary);
  font-weight: var(--seo-font-weight-medium);
  text-decoration: none;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.issue-post-link:hover {
  text-decoration: underline;
}

.issue-post-title {
  color: var(--seo-gray-900);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.issue-post-detail {
  font-size: var(--seo-font-size-sm);
  color: var(--seo-gray-500);
}

.issue-show-more {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: var(--seo-space-2);
  width: 100%;
  padding: var(--seo-space-3);
  background: transparent;
  border: none;
  border-top: 1px solid var(--seo-gray-200);
  color: var(--seo-primary);
  font-size: var(--seo-font-size-sm);
  font-weight: var(--seo-font-weight-medium);
  cursor: pointer;
  transition: background-color var(--seo-transition-fast);
}

.issue-show-more:hover {
  background: var(--seo-primary-light);
}

.issue-show-more-icon {
  font-size: 10px;
  transition: transform var(--seo-transition-fast);
}

.issue-show-more-icon--expanded {
  transform: rotate(180deg);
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

  .issues-summary-bar {
    flex-direction: column;
    align-items: flex-start;
    padding: var(--seo-space-4);
  }

  .issues-summary-counts {
    width: 100%;
  }

  .issue-group-header-bar {
    padding: var(--seo-space-3);
  }

  .issue-group-icon {
    width: 32px;
    height: 32px;
    font-size: 14px;
  }

  .issue-group-count {
    font-size: var(--seo-font-size-lg);
    padding: var(--seo-space-1) var(--seo-space-3);
  }

  .issue-card-header {
    padding: var(--seo-space-3) var(--seo-space-4);
  }

  .issue-card-body {
    padding: 0 var(--seo-space-4) var(--seo-space-4);
  }

  .issue-posts-header {
    grid-template-columns: 1fr;
    gap: var(--seo-space-1);
  }

  .issue-post-row {
    grid-template-columns: 1fr;
    gap: var(--seo-space-1);
    padding: var(--seo-space-3);
  }

  .issue-post-detail {
    font-size: var(--seo-font-size-xs);
  }
}
</style>
