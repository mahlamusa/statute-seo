<template>
  <div class="dashboard" :class="{ 'dashboard--visible': mounted }">
    <!-- Error state -->
    <div v-if="fetchError" class="seo-error-state">
      <div class="seo-error-state-icon"><ExclamationCircleOutlined /></div>
      <div class="seo-error-state-title">Failed to load dashboard</div>
      <div class="seo-error-state-text">
        Something went wrong while fetching dashboard data. Please try again.
      </div>
      <a-button type="primary" @click="retryFetch">
        <template #icon><ReloadOutlined /></template>
        Retry
      </a-button>
    </div>

    <template v-else>
    <!-- Two Column Layout -->
    <a-row :gutter="[24, 24]">
      <!-- Left Column - Larger Cards -->
      <a-col :xs="24" :lg="15">
        <!-- Stats Row - 3 Column -->
        <div class="stats-row seo-mb-6">
          <a-skeleton :loading="loading" active :paragraph="{ rows: 1 }">
            <div class="compact-stat-card">
              <div class="compact-stat-icon compact-stat-icon--success">
                <CheckCircleOutlined />
              </div>
              <div class="compact-stat-content">
                <span class="compact-stat-value">{{ stats.optimized }}</span>
                <span class="compact-stat-label">Posts Optimized</span>
              </div>
            </div>
          </a-skeleton>
          <a-skeleton :loading="loading" active :paragraph="{ rows: 1 }">
            <div class="compact-stat-card">
              <div class="compact-stat-icon" :class="'compact-stat-icon--' + scoreColorClass(stats.avgScore)">
                <span class="compact-stat-score-inner">{{ stats.avgScore }}</span>
              </div>
              <div class="compact-stat-content">
                <span class="compact-stat-value">{{ stats.avgScore }}<small>/100</small></span>
                <span class="compact-stat-label">Avg SEO Score</span>
              </div>
            </div>
          </a-skeleton>
          <a-skeleton :loading="loading" active :paragraph="{ rows: 1 }">
            <div class="compact-stat-card">
              <div class="compact-stat-icon compact-stat-icon--default">
                <BarChartOutlined />
              </div>
              <div class="compact-stat-content">
                <span class="compact-stat-value">{{ contentHealth.total }}</span>
                <span class="compact-stat-label">Posts Tracked</span>
              </div>
            </div>
          </a-skeleton>
        </div>

        <!-- SEO Score Distribution -->
        <a-card title="SEO Score Distribution" class="seo-mb-6">
          <a-skeleton :loading="loadingScores" active :paragraph="{ rows: 5 }">
            <div v-if="scoreTotalCount === 0" class="seo-empty-state">
              <div class="seo-empty-state-icon"><BarChartOutlined /></div>
              <div class="seo-empty-state-title">No scored posts yet</div>
              <div class="seo-empty-state-text">
                Optimize some content to see the score distribution chart here.
              </div>
              <a-button type="primary" @click="navigateToOptimizer">
                <template #icon><ThunderboltOutlined /></template>
                Start Optimizing
              </a-button>
            </div>
            <div v-else class="score-chart">
              <div
                v-for="range in scoreDistribution"
                :key="range.label"
                class="seo-bar-row"
              >
                <span class="seo-bar-label">{{ range.label }}</span>
                <a-tooltip :title="range.count + ' posts (' + barPercent(range.count) + '%)'">
                  <div class="seo-bar-track">
                    <div
                      class="seo-bar-fill"
                      :style="{ width: barWidth(range.count) + '%', backgroundColor: range.color }"
                    ></div>
                  </div>
                </a-tooltip>
                <span class="seo-bar-count">{{ range.count }}</span>
              </div>
            </div>
          </a-skeleton>
        </a-card>

        <!-- Site Audit Summary -->
        <a-card title="Site Audit Summary" class="seo-mb-6">
          <template #extra>
            <a-button
              type="link"
              :href="siteAuditorUrl"
              size="small"
            >View Full Report</a-button>
          </template>
          <a-skeleton :loading="loadingAudit" active :paragraph="{ rows: 2 }">
            <div v-if="!auditResults || !auditResults.completed_at" class="seo-empty-state">
              <div class="seo-empty-state-icon"><AuditOutlined /></div>
              <div class="seo-empty-state-title">No audit run yet</div>
              <div class="seo-empty-state-text">
                Run a site audit to check for SEO issues across all your content.
              </div>
              <a-button type="primary" :loading="actions.audit" @click="confirmAction('audit')">
                <template #icon><SearchOutlined /></template>
                Run First Audit
              </a-button>
            </div>
            <div v-else>
              <a-row :gutter="16">
                <a-col :xs="12" :sm="6">
                  <a-statistic
                    title="Total Issues"
                    :value="auditResults.total_issues || 0"
                    class="audit-stat"
                  />
                </a-col>
                <a-col :xs="12" :sm="6">
                  <a-statistic
                    title="Critical"
                    :value="auditResults.critical || 0"
                    class="audit-stat audit-stat--error"
                  />
                </a-col>
                <a-col :xs="12" :sm="6">
                  <a-statistic
                    title="Warnings"
                    :value="auditResults.warnings || 0"
                    class="audit-stat audit-stat--warning"
                  />
                </a-col>
                <a-col :xs="12" :sm="6">
                  <a-statistic
                    title="Passed"
                    :value="auditResults.passed || 0"
                    class="audit-stat audit-stat--success"
                  />
                </a-col>
              </a-row>
              <div class="audit-meta">
                Last audit: {{ relativeTime(auditResults.completed_at) }}
              </div>
            </div>
          </a-skeleton>
        </a-card>

        <!-- Recent Activity - Card Table Format -->
        <a-card title="Recent Activity">
          <a-skeleton :loading="loading" active :paragraph="{ rows: 4 }">
            <div v-if="recentActivity.length === 0" class="seo-empty-state">
              <div class="seo-empty-state-icon"><ClockCircleOutlined /></div>
              <div class="seo-empty-state-title">No recent activity</div>
              <div class="seo-empty-state-text">
                Optimization and audit activity will appear here as you use the plugin.
              </div>
            </div>
            <div v-else class="activity-table">
              <div class="activity-header">
                <span class="activity-col activity-col--title">Activity</span>
                <span class="activity-col activity-col--type">Type</span>
                <span class="activity-col activity-col--status">Status</span>
                <span class="activity-col activity-col--time">Time</span>
              </div>
              <div class="activity-body">
                <div
                  v-for="(entry, idx) in recentActivity"
                  :key="idx"
                  class="activity-row"
                >
                  <div class="activity-col activity-col--title">
                    <span class="activity-title" v-html="decodeHtml(entry.title)"></span>
                  </div>
                  <div class="activity-col activity-col--type">
                    <a-tag :color="actionTagColor(entry.action)" size="small">{{ formatAction(entry.action) }}</a-tag>
                  </div>
                  <div class="activity-col activity-col--status">
                    <span class="activity-status" :class="'activity-status--' + entry.status">
                      <CheckCircleOutlined v-if="entry.status === 'success'" />
                      <CloseCircleOutlined v-else />
                      <span>{{ entry.status }}</span>
                    </span>
                  </div>
                  <div class="activity-col activity-col--time">
                    <a-tooltip :title="entry.date">
                      <span class="activity-time">{{ relativeTime(entry.date) }}</span>
                    </a-tooltip>
                  </div>
                </div>
              </div>
            </div>
          </a-skeleton>
        </a-card>
      </a-col>

      <!-- Right Column - Smaller Cards -->
      <a-col :xs="24" :lg="9">
        <!-- Quick Actions - At Top -->
        <a-card title="Quick Actions" class="seo-mb-6">
          <div class="quick-actions">
            <a-button
              type="primary"
              block
              :loading="actions.audit"
              @click="confirmAction('audit')"
            >
              <template #icon><SearchOutlined /></template>
              Run Site Audit
            </a-button>
            <a-button
              block
              :loading="actions.bulkOptimize"
              @click="confirmAction('bulkOptimize')"
            >
              <template #icon><ThunderboltOutlined /></template>
              Bulk Optimize All
            </a-button>
            <a-button
              block
              @click="navigateToWarnings"
            >
              <template #icon><WarningOutlined /></template>
              View Warnings
            </a-button>
          </div>
        </a-card>

        <!-- Content Health -->
        <a-card title="Content Health">
          <a-skeleton :loading="loadingHealth" active :paragraph="{ rows: 4 }">
            <div class="health-grid">
              <div
                v-for="item in healthItems"
                :key="item.key"
                class="health-item"
              >
                <svg viewBox="0 0 36 36" class="seo-ring" role="img" :aria-label="item.label + ': ' + item.percent + '%'">
                  <path
                    class="seo-ring-bg"
                    d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"
                  />
                  <path
                    class="seo-ring-fill"
                    :stroke="item.color"
                    :stroke-dasharray="item.percent + ', 100'"
                    d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"
                  />
                  <text x="18" y="20.35" class="seo-ring-text">{{ item.percent }}%</text>
                </svg>
                <span class="health-label">{{ item.label }}</span>
                <span class="health-count">{{ item.count }} posts</span>
              </div>
            </div>
          </a-skeleton>
        </a-card>
      </a-col>
    </a-row>
    </template>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { Modal, message } from 'ant-design-vue'
import {
  CheckCircleOutlined,
  CloseCircleOutlined,
  BarChartOutlined,
  SearchOutlined,
  ThunderboltOutlined,
  WarningOutlined,
  ClockCircleOutlined,
  AuditOutlined,
  ExclamationCircleOutlined,
  ReloadOutlined,
} from '@ant-design/icons-vue'
import api from '@/js/api'

const mounted = ref(false)
const stats = ref({ optimized: 0, avgScore: 0, activeJobs: 0 })
const recentActivity = ref([])
const loading = ref(false)
const loadingScores = ref(false)
const loadingHealth = ref(false)
const loadingAudit = ref(false)
const fetchError = ref(false)

const scoreDistribution = ref([])
const contentHealth = ref({
  total: 0,
  optimized: 0,
  missingMeta: 0,
  lowScore: 0,
  noFocusKeyword: 0,
  percentages: { optimized: 0, missingMeta: 0, lowScore: 0, noFocusKeyword: 0 },
})
const auditResults = ref(null)

const actions = ref({ audit: false, bulkOptimize: false })

const siteAuditorUrl = computed(() => {
  const config = typeof window !== 'undefined' ? window.seoMaestroConfig : {}
  return config?.siteAuditorUrl || '#'
})

const scoreTotalCount = computed(() => {
  return scoreDistribution.value.reduce((sum, r) => sum + r.count, 0)
})

const healthItems = computed(() => [
  {
    key: 'optimized',
    label: 'Optimized',
    count: contentHealth.value.optimized,
    percent: contentHealth.value.percentages.optimized,
    color: 'var(--seo-success)',
  },
  {
    key: 'missingMeta',
    label: 'Missing Meta',
    count: contentHealth.value.missingMeta,
    percent: contentHealth.value.percentages.missingMeta,
    color: 'var(--seo-error)',
  },
  {
    key: 'lowScore',
    label: 'Low Score (<40)',
    count: contentHealth.value.lowScore,
    percent: contentHealth.value.percentages.lowScore,
    color: 'var(--seo-score-poor)',
  },
  {
    key: 'noFocusKeyword',
    label: 'No Focus Keyword',
    count: contentHealth.value.noFocusKeyword,
    percent: contentHealth.value.percentages.noFocusKeyword,
    color: 'var(--seo-warning)',
  },
])

function barWidth(count) {
  if (scoreTotalCount.value === 0) return 0
  return Math.max(2, (count / scoreTotalCount.value) * 100)
}

function barPercent(count) {
  if (scoreTotalCount.value === 0) return 0
  return Math.round((count / scoreTotalCount.value) * 100)
}

function scoreColor(score) {
  if (score >= 90) return 'var(--seo-score-excellent)'
  if (score >= 70) return 'var(--seo-score-good)'
  if (score >= 50) return 'var(--seo-score-average)'
  if (score >= 30) return 'var(--seo-score-poor)'
  return 'var(--seo-score-critical)'
}

function scoreColorClass(score) {
  if (score >= 90) return 'seo-score-excellent'
  if (score >= 70) return 'seo-score-good'
  if (score >= 50) return 'seo-score-average'
  if (score >= 30) return 'seo-score-poor'
  return 'seo-score-critical'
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

function actionTagColor(action) {
  const map = { optimize: 'blue', audit: 'purple', migrate: 'cyan' }
  return map[action] || 'default'
}

function formatAction(action) {
  const actionMap = {
    'site_audit': 'Site Audit',
    'site_audit_batch': 'Batch Audit',
    'rate_limit': 'Rate Limit',
    'optimize': 'Optimize',
    'audit': 'Audit',
    'migrate': 'Migrate',
    'bulk_optimize': 'Bulk Optimize',
    'content_optimize': 'Content Optimize',
  }
  return actionMap[action] || action.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase())
}

function decodeHtml(html) {
  if (!html) return ''
  const txt = document.createElement('textarea')
  txt.innerHTML = html
  return txt.value
}

function confirmAction(type) {
  const config = {
    audit: {
      title: 'Run Site Audit?',
      content: 'This will start a full site-wide SEO audit. It may take a few minutes depending on the number of posts.',
      action: runSiteAudit,
    },
    bulkOptimize: {
      title: 'Bulk Optimize All Posts?',
      content: 'This will queue AI optimization for all unoptimized posts. This may take a while.',
      action: runBulkOptimize,
    },
  }
  const c = config[type]
  if (!c) return
  Modal.confirm({
    title: c.title,
    content: c.content,
    okText: 'Proceed',
    onOk: c.action,
  })
}

async function runSiteAudit() {
  actions.value.audit = true
  try {
    await api.post('/site-audit/run')
    message.success('Site audit started')
    fetchAuditResults()
  } catch (e) {
    message.error(e.response?.data?.message || 'Failed to start audit')
  } finally {
    actions.value.audit = false
  }
}

async function runBulkOptimize() {
  actions.value.bulkOptimize = true
  try {
    const { data } = await api.get('/posts', { params: { optimization_status: 'not_optimized', per_page: -1 } })
    const postIds = (data.posts || data || []).map(p => p.id || p.ID).filter(Boolean)
    if (postIds.length === 0) {
      message.info('All posts are already optimized')
      return
    }
    await api.post('/posts/bulk-optimize', { post_ids: postIds })
    message.success('Bulk optimization started for ' + postIds.length + ' posts')
  } catch (e) {
    message.error(e.response?.data?.message || 'Failed to start bulk optimization')
  } finally {
    actions.value.bulkOptimize = false
  }
}

function navigateToWarnings() {
  const config = typeof window !== 'undefined' ? window.seoMaestroConfig : {}
  if (config?.adminUrl) {
    window.location.href = config.adminUrl + 'admin.php?page=seo-maestro#/optimizer?filter=low-score'
  }
}

function navigateToOptimizer() {
  const config = typeof window !== 'undefined' ? window.seoMaestroConfig : {}
  if (config?.adminUrl) {
    window.location.href = config.adminUrl + 'admin.php?page=seo-maestro#/optimizer'
  }
}

async function fetchStats() {
  loading.value = true
  try {
    const { data } = await api.get('/dashboard/stats')
    stats.value = data.stats || {}
    recentActivity.value = data.recent || []
    fetchError.value = false
  } catch (e) {
    console.error('Failed to load dashboard stats', e)
    fetchError.value = true
  } finally {
    loading.value = false
  }
}

function retryFetch() {
  fetchError.value = false
  fetchStats()
  fetchScoreDistribution()
  fetchContentHealth()
  fetchAuditResults()
}

async function fetchScoreDistribution() {
  loadingScores.value = true
  try {
    const { data } = await api.get('/dashboard/score-distribution')
    scoreDistribution.value = data.ranges || []
  } catch (e) {
    console.error('Failed to load score distribution', e)
  } finally {
    loadingScores.value = false
  }
}

async function fetchContentHealth() {
  loadingHealth.value = true
  try {
    const { data } = await api.get('/dashboard/content-health')
    contentHealth.value = {
      total: data.total || 0,
      optimized: data.optimized || 0,
      missingMeta: data.missingMeta || 0,
      lowScore: data.lowScore || 0,
      noFocusKeyword: data.noFocusKeyword || 0,
      percentages: data.percentages || { optimized: 0, missingMeta: 0, lowScore: 0, noFocusKeyword: 0 },
    }
  } catch (e) {
    console.error('Failed to load content health', e)
  } finally {
    loadingHealth.value = false
  }
}

async function fetchAuditResults() {
  loadingAudit.value = true
  try {
    const { data } = await api.get('/site-audit/results')
    auditResults.value = data
  } catch (e) {
    console.error('Failed to load audit results', e)
  } finally {
    loadingAudit.value = false
  }
}

onMounted(() => {
  fetchStats()
  fetchScoreDistribution()
  fetchContentHealth()
  fetchAuditResults()
  requestAnimationFrame(() => { mounted.value = true })
})
</script>

<style scoped>
.dashboard {
  opacity: 0;
  transform: translateY(8px);
  transition: opacity 0.4s cubic-bezier(0.16, 1, 0.3, 1),
              transform 0.4s cubic-bezier(0.16, 1, 0.3, 1);
}

.dashboard--visible {
  opacity: 1;
  transform: translateY(0);
}

@media (prefers-reduced-motion: reduce) {
  .dashboard {
    opacity: 1;
    transform: none;
    transition: none;
  }
}

/* Stats Row - 3 Column Layout */
.stats-row {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: var(--seo-space-4);
}

@media (max-width: 992px) {
  .stats-row {
    grid-template-columns: repeat(2, 1fr);
  }
}

@media (max-width: 576px) {
  .stats-row {
    grid-template-columns: 1fr;
  }
}

/* Compact Stat Cards */
.compact-stat-card {
  display: flex;
  align-items: center;
  gap: var(--seo-space-3);
  padding: var(--seo-space-4);
  background: var(--seo-gradient-card);
  border-radius: var(--seo-radius-lg);
  border: 1px solid var(--seo-gray-200);
  transition: box-shadow var(--seo-transition-normal), transform var(--seo-transition-normal);
}

.compact-stat-card:hover {
  box-shadow: var(--seo-shadow-md);
  transform: translateY(-1px);
}

@media (prefers-reduced-motion: reduce) {
  .compact-stat-card {
    transition: none;
  }
}

.compact-stat-icon {
  width: 44px;
  height: 44px;
  border-radius: var(--seo-radius-md);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 18px;
  flex-shrink: 0;
}

.compact-stat-icon--success {
  background: var(--seo-success-light);
  color: var(--seo-success);
}

.compact-stat-icon--default {
  background: var(--seo-gray-200);
  color: var(--seo-gray-600);
}

.compact-stat-icon--seo-score-excellent {
  background: var(--seo-score-excellent-bg);
  color: var(--seo-score-excellent);
}

.compact-stat-icon--seo-score-good {
  background: var(--seo-score-good-bg);
  color: var(--seo-score-good);
}

.compact-stat-icon--seo-score-average {
  background: var(--seo-score-average-bg);
  color: var(--seo-score-average);
}

.compact-stat-icon--seo-score-poor {
  background: var(--seo-score-poor-bg);
  color: var(--seo-score-poor);
}

.compact-stat-icon--seo-score-critical {
  background: var(--seo-score-critical-bg);
  color: var(--seo-score-critical);
}

.compact-stat-score-inner {
  font-weight: var(--seo-font-weight-bold);
  font-size: 14px;
}

.compact-stat-content {
  display: flex;
  flex-direction: column;
  min-width: 0;
  flex: 1;
}

.compact-stat-value {
  font-size: var(--seo-font-size-lg);
  font-weight: var(--seo-font-weight-bold);
  color: var(--seo-gray-900);
  line-height: 1.2;
}

.compact-stat-value small {
  font-size: var(--seo-font-size-xs);
  font-weight: var(--seo-font-weight-normal);
  color: var(--seo-gray-500);
  margin-left: 2px;
}

.compact-stat-label {
  font-size: var(--seo-font-size-xs);
  color: var(--seo-gray-500);
  margin-top: 2px;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

/* Quick Actions */
.quick-actions {
  display: flex;
  flex-direction: column;
  gap: var(--seo-space-3);
}

/* Compact Stats */
.compact-stats {
  display: flex;
  flex-direction: column;
  gap: var(--seo-space-3);
}

.compact-stat-card {
  display: flex;
  align-items: center;
  gap: var(--seo-space-4);
  padding: var(--seo-space-4);
  background: var(--seo-gradient-card);
  border-radius: var(--seo-radius-lg);
  border: 1px solid var(--seo-gray-200);
  transition: box-shadow var(--seo-transition-normal), transform var(--seo-transition-normal);
}

.compact-stat-card:hover {
  box-shadow: var(--seo-shadow-md);
  transform: translateY(-1px);
}

@media (prefers-reduced-motion: reduce) {
  .compact-stat-card {
    transition: none;
  }
}

.compact-stat-icon {
  width: 48px;
  height: 48px;
  border-radius: var(--seo-radius-md);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 20px;
  flex-shrink: 0;
}

.compact-stat-icon--success {
  background: var(--seo-success-light);
  color: var(--seo-success);
}

.compact-stat-icon--default {
  background: var(--seo-gray-200);
  color: var(--seo-gray-600);
}

.compact-stat-icon--seo-score-excellent {
  background: var(--seo-score-excellent-bg);
  color: var(--seo-score-excellent);
}

.compact-stat-icon--seo-score-good {
  background: var(--seo-score-good-bg);
  color: var(--seo-score-good);
}

.compact-stat-icon--seo-score-average {
  background: var(--seo-score-average-bg);
  color: var(--seo-score-average);
}

.compact-stat-icon--seo-score-poor {
  background: var(--seo-score-poor-bg);
  color: var(--seo-score-poor);
}

.compact-stat-icon--seo-score-critical {
  background: var(--seo-score-critical-bg);
  color: var(--seo-score-critical);
}

.compact-stat-score-inner {
  font-weight: var(--seo-font-weight-bold);
  font-size: 16px;
}

.compact-stat-content {
  display: flex;
  flex-direction: column;
  min-width: 0;
}

.compact-stat-value {
  font-size: var(--seo-font-size-xl);
  font-weight: var(--seo-font-weight-bold);
  color: var(--seo-gray-900);
  line-height: 1.2;
}

.compact-stat-value small {
  font-size: var(--seo-font-size-sm);
  font-weight: var(--seo-font-weight-normal);
  color: var(--seo-gray-500);
  margin-left: 2px;
}

.compact-stat-label {
  font-size: var(--seo-font-size-sm);
  color: var(--seo-gray-500);
  margin-top: 2px;
}

/* Content Health Grid */
.health-grid {
  display: grid;
  grid-template-columns: repeat(2, 1fr);
  gap: var(--seo-space-6);
}

.health-item {
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;
}

.health-label {
  margin-top: var(--seo-space-2);
  font-size: var(--seo-font-size-base);
  color: var(--seo-gray-600);
  font-weight: var(--seo-font-weight-medium);
}

.health-count {
  font-size: var(--seo-font-size-sm);
  color: var(--seo-gray-500);
}

/* Score Distribution Chart */
.score-chart {
  display: flex;
  flex-direction: column;
  gap: var(--seo-space-3);
}

.score-chart :deep(.seo-bar-row) {
  display: flex;
  align-items: center;
  gap: var(--seo-space-3);
}

.score-chart :deep(.seo-bar-label) {
  width: 110px;
  flex-shrink: 0;
  text-align: right;
  font-size: var(--seo-font-size-sm);
  color: var(--seo-gray-600);
}

.score-chart :deep(.seo-bar-track) {
  flex: 1;
  height: 20px;
  min-width: 60px;
  background: var(--seo-gray-100);
  border-radius: var(--seo-radius-md);
  overflow: hidden;
  cursor: pointer;
}

.score-chart :deep(.seo-bar-fill) {
  height: 100%;
  border-radius: var(--seo-radius-md);
  transition: width 0.5s ease;
  min-width: 2px;
}

.score-chart :deep(.seo-bar-count) {
  width: 32px;
  flex-shrink: 0;
  text-align: right;
  font-size: var(--seo-font-size-sm);
  font-weight: var(--seo-font-weight-semibold);
  color: var(--seo-gray-700);
}

/* Activity Table - Card-based elegant format */
.activity-table {
  border: 1px solid var(--seo-gray-200);
  border-radius: var(--seo-radius-lg);
  overflow: hidden;
}

.activity-header {
  display: grid;
  grid-template-columns: 1fr 80px 90px 70px;
  gap: var(--seo-space-2);
  padding: var(--seo-space-3) var(--seo-space-4);
  background: var(--seo-gray-50);
  border-bottom: 1px solid var(--seo-gray-200);
  font-size: var(--seo-font-size-sm);
  font-weight: var(--seo-font-weight-medium);
  color: var(--seo-gray-600);
  text-transform: uppercase;
  letter-spacing: 0.5px;
}

.activity-body {
  display: flex;
  flex-direction: column;
}

.activity-row {
  display: grid;
  grid-template-columns: 1fr 80px 90px 70px;
  gap: var(--seo-space-2);
  padding: var(--seo-space-4);
  border-bottom: 1px solid var(--seo-gray-100);
  background: #fff;
  transition: background-color var(--seo-transition-fast);
}

.activity-row:last-child {
  border-bottom: none;
}

.activity-row:hover {
  background: var(--seo-gray-50);
}

.activity-col--title {
  min-width: 0;
}

.activity-title {
  font-weight: var(--seo-font-weight-medium);
  color: var(--seo-gray-900);
  display: block;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.activity-status {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  font-size: var(--seo-font-size-sm);
  text-transform: capitalize;
}

.activity-status--success {
  color: var(--seo-success);
}

.activity-status--error {
  color: var(--seo-error);
}

.activity-time {
  font-size: var(--seo-font-size-sm);
  color: var(--seo-gray-500);
}

/* Audit meta */
.audit-meta {
  margin-top: var(--seo-space-3);
  color: var(--seo-gray-500);
  font-size: var(--seo-font-size-base);
}

/* Audit stat classes */
.audit-stat :deep(.ant-statistic-content-value) {
  font-size: var(--seo-font-size-2xl);
  font-weight: var(--seo-font-weight-bold);
}
.audit-stat--error :deep(.ant-statistic-content-value) { color: var(--seo-error); }
.audit-stat--warning :deep(.ant-statistic-content-value) { color: var(--seo-warning); }
.audit-stat--success :deep(.ant-statistic-content-value) { color: var(--seo-success); }

/* Responsive */
@media (max-width: 782px) {
  .health-grid {
    grid-template-columns: 1fr;
    gap: var(--seo-space-4);
  }

  .activity-header {
    display: none;
  }

  .activity-row {
    display: flex;
    flex-direction: column;
    gap: var(--seo-space-2);
    padding: var(--seo-space-4);
  }

  .activity-col--title {
    order: 1;
  }

  .activity-col--type {
    order: 2;
    display: flex;
    align-items: center;
    gap: var(--seo-space-2);
  }

  .activity-col--type::before {
    content: 'Type:';
    font-size: var(--seo-font-size-xs);
    color: var(--seo-gray-500);
    text-transform: uppercase;
  }

  .activity-col--status {
    order: 3;
    display: flex;
    align-items: center;
    gap: var(--seo-space-2);
  }

  .activity-col--status::before {
    content: 'Status:';
    font-size: var(--seo-font-size-xs);
    color: var(--seo-gray-500);
    text-transform: uppercase;
  }

  .activity-col--time {
    order: 4;
    display: flex;
    align-items: center;
    gap: var(--seo-space-2);
  }

  .activity-col--time::before {
    content: 'Time:';
    font-size: var(--seo-font-size-xs);
    color: var(--seo-gray-500);
    text-transform: uppercase;
  }

  .compact-stat-card {
    padding: var(--seo-space-3);
  }

  .compact-stat-icon {
    width: 40px;
    height: 40px;
    font-size: 18px;
  }

  .compact-stat-value {
    font-size: var(--seo-font-size-lg);
  }
}
</style>
