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
    <!-- Top Stats Row -->
    <a-row :gutter="[24, 24]" class="seo-mb-6">
      <a-col :xs="24" :md="12" :lg="8">
        <a-skeleton :loading="loading" active :paragraph="{ rows: 1 }">
          <a-card class="stat-card seo-fade-in">
            <a-statistic
              title="Posts Optimized"
              :value="stats.optimized"
              class="stat-value-success"
            >
              <template #prefix><CheckCircleOutlined /></template>
            </a-statistic>
          </a-card>
        </a-skeleton>
      </a-col>
      <a-col :xs="24" :md="12" :lg="8">
        <a-skeleton :loading="loading" active :paragraph="{ rows: 1 }">
          <a-card class="stat-card seo-fade-in">
            <a-statistic
              title="Average SEO Score"
              :value="stats.avgScore"
              suffix="/ 100"
              :class="'stat-value-score ' + scoreColorClass(stats.avgScore)"
            />
            <span class="score-text-label">{{ stats.avgScore >= 70 ? 'Good' : stats.avgScore >= 50 ? 'Average' : 'Needs work' }}</span>
          </a-card>
        </a-skeleton>
      </a-col>
      <a-col :xs="24" :md="12" :lg="8">
        <a-skeleton :loading="loading" active :paragraph="{ rows: 1 }">
          <a-card class="stat-card seo-fade-in">
            <a-statistic
              title="Total Posts Tracked"
              :value="contentHealth.total"
              class="stat-value-default"
            />
          </a-card>
        </a-skeleton>
      </a-col>
    </a-row>

    <!-- Score Distribution + Content Health -->
    <a-row :gutter="[24, 24]" class="seo-mb-6">
      <a-col :xs="24" :lg="14">
        <a-card title="SEO Score Distribution">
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
      </a-col>
      <a-col :xs="24" :lg="10">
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

    <!-- Site Audit Summary + Quick Actions -->
    <a-row :gutter="[24, 24]" class="seo-mb-6">
      <a-col :xs="24" :lg="14">
        <a-card title="Site Audit Summary">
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
      </a-col>
      <a-col :xs="24" :lg="10">
        <a-card title="Quick Actions">
          <div class="quick-actions">
            <a-button
              type="primary"
              block
              size="large"
              :loading="actions.audit"
              @click="confirmAction('audit')"
            >
              <template #icon><SearchOutlined /></template>
              Run Site Audit
            </a-button>
            <a-button
              block
              size="large"
              :loading="actions.bulkOptimize"
              @click="confirmAction('bulkOptimize')"
            >
              <template #icon><ThunderboltOutlined /></template>
              Bulk Optimize All
            </a-button>
            <a-button
              block
              size="large"
              @click="navigateToWarnings"
            >
              <template #icon><WarningOutlined /></template>
              View Warnings
            </a-button>
          </div>
        </a-card>
      </a-col>
    </a-row>

    <!-- Activity Timeline -->
    <a-card title="Recent Activity">
      <a-skeleton :loading="loading" active :paragraph="{ rows: 4 }">
        <div v-if="recentActivity.length === 0" class="seo-empty-state">
          <div class="seo-empty-state-icon"><ClockCircleOutlined /></div>
          <div class="seo-empty-state-title">No recent activity</div>
          <div class="seo-empty-state-text">
            Optimization and audit activity will appear here as you use the plugin.
          </div>
        </div>
        <a-timeline v-else>
          <a-timeline-item
            v-for="(entry, idx) in recentActivity"
            :key="idx"
            :color="entry.status === 'success' ? 'var(--seo-success)' : 'var(--seo-error)'"
          >
            <template #dot>
              <CheckCircleOutlined v-if="entry.status === 'success'" class="timeline-dot timeline-dot--success" />
              <CloseCircleOutlined v-else class="timeline-dot timeline-dot--error" />
            </template>
            <div class="timeline-entry">
              <div class="timeline-header">
                <span class="timeline-title">{{ entry.title }}</span>
                <a-tag :color="actionTagColor(entry.action)" size="small">{{ entry.action }}</a-tag>
              </div>
              <div class="timeline-meta">
                <a-tooltip :title="entry.date">
                  <span class="timeline-time">{{ relativeTime(entry.date) }}</span>
                </a-tooltip>
                <span
                  class="seo-status-dot"
                  :class="entry.status === 'success' ? 'seo-status-dot--success' : 'seo-status-dot--error'"
                ></span>
                <span class="timeline-status">{{ entry.status }}</span>
              </div>
            </div>
          </a-timeline-item>
        </a-timeline>
      </a-skeleton>
    </a-card>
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

/* Stat cards */
.stat-card {
  transition: box-shadow var(--seo-transition-normal), transform var(--seo-transition-normal);
}
.stat-card:hover {
  box-shadow: var(--seo-shadow-md);
  transform: translateY(-1px);
}

@media (prefers-reduced-motion: reduce) {
  .stat-card {
    transition: none;
  }
}

/* Score Distribution */
.score-chart {
  display: flex;
  flex-direction: column;
  gap: var(--seo-space-3);
}

.score-chart :deep(.seo-bar-track) {
  cursor: default;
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

/* Quick Actions */
.quick-actions {
  display: flex;
  flex-direction: column;
  gap: var(--seo-space-3);
}

/* Audit meta */
.audit-meta {
  margin-top: var(--seo-space-3);
  color: var(--seo-gray-500);
  font-size: var(--seo-font-size-base);
}

/* Activity Timeline */
.timeline-dot {
  font-size: 16px;
}
.timeline-dot--success { color: var(--seo-success); }
.timeline-dot--error { color: var(--seo-error); }

.timeline-entry {
  display: flex;
  flex-direction: column;
  gap: var(--seo-space-1);
}

.timeline-header {
  display: flex;
  align-items: center;
  gap: var(--seo-space-2);
  flex-wrap: wrap;
}

.timeline-title {
  font-weight: var(--seo-font-weight-medium);
}

.timeline-meta {
  display: flex;
  align-items: center;
  gap: var(--seo-space-2);
}

.timeline-time {
  font-size: var(--seo-font-size-sm);
  color: var(--seo-gray-500);
}

.timeline-status {
  font-size: var(--seo-font-size-sm);
  color: var(--seo-gray-500);
  text-transform: capitalize;
}

/* Audit stat classes */
.audit-stat :deep(.ant-statistic-content-value) {
  font-size: var(--seo-font-size-2xl);
  font-weight: var(--seo-font-weight-bold);
}
.audit-stat--error :deep(.ant-statistic-content-value) { color: var(--seo-error); }
.audit-stat--warning :deep(.ant-statistic-content-value) { color: var(--seo-warning); }
.audit-stat--success :deep(.ant-statistic-content-value) { color: var(--seo-success); }

/* Stat value classes */
.stat-value-success :deep(.ant-statistic-content-value) {
  color: var(--seo-success);
  font-weight: var(--seo-font-weight-bold);
}
.stat-value-default :deep(.ant-statistic-content-value) {
  font-weight: var(--seo-font-weight-bold);
}
.stat-value-score :deep(.ant-statistic-content-value) {
  font-weight: var(--seo-font-weight-bold);
}
.seo-score-excellent :deep(.ant-statistic-content-value) { color: var(--seo-score-excellent); }
.seo-score-good :deep(.ant-statistic-content-value) { color: var(--seo-score-good); }
.seo-score-average :deep(.ant-statistic-content-value) { color: var(--seo-score-average); }
.seo-score-poor :deep(.ant-statistic-content-value) { color: var(--seo-score-poor); }
.seo-score-critical :deep(.ant-statistic-content-value) { color: var(--seo-score-critical); }

/* Score text label alongside color */
.score-text-label {
  font-size: var(--seo-font-size-sm);
  color: var(--seo-gray-500);
  margin-top: var(--seo-space-1);
  display: block;
}

/* Responsive */
@media (max-width: 782px) {
  .health-grid {
    grid-template-columns: 1fr;
    gap: var(--seo-space-4);
  }
}
</style>
