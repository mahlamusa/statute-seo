<template>
  <div class="dashboard">
    <!-- Top Stats Row -->
    <a-row :gutter="[24, 24]" class="mb-24">
      <a-col :xs="24" :md="12" :lg="8">
        <a-card>
          <a-statistic title="Posts optimized" :value="stats.optimized" :value-style="{ color: '#08979c' }">
            <template #prefix><CheckCircleOutlined /></template>
          </a-statistic>
        </a-card>
      </a-col>
      <a-col :xs="24" :md="12" :lg="8">
        <a-card>
          <a-statistic title="Average SEO score" :value="stats.avgScore" suffix="/ 100" />
        </a-card>
      </a-col>
      <a-col :xs="24" :md="12" :lg="8">
        <a-card>
          <a-statistic title="Total posts tracked" :value="contentHealth.total" />
        </a-card>
      </a-col>
    </a-row>

    <!-- Score Distribution + Content Health -->
    <a-row :gutter="[24, 24]" class="mb-24">
      <a-col :xs="24" :lg="14">
        <a-card title="SEO Score Distribution" :loading="loadingScores">
          <div v-if="scoreTotalCount === 0" class="empty-state">
            <BarChartOutlined style="font-size: 48px; color: #d9d9d9" />
            <p>No scored posts yet. Optimize some content to see the distribution.</p>
          </div>
          <div v-else class="score-chart">
            <div v-for="range in scoreDistribution" :key="range.label" class="score-bar-row">
              <span class="score-bar-label">{{ range.label }}</span>
              <div class="score-bar-track">
                <div
                  class="score-bar-fill"
                  :style="{ width: barWidth(range.count) + '%', backgroundColor: range.color }"
                ></div>
              </div>
              <span class="score-bar-count">{{ range.count }}</span>
            </div>
          </div>
        </a-card>
      </a-col>
      <a-col :xs="24" :lg="10">
        <a-card title="Content Health" :loading="loadingHealth">
          <div class="health-grid">
            <div class="health-item">
              <svg viewBox="0 0 36 36" class="health-ring">
                <path
                  class="health-ring-bg"
                  d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"
                />
                <path
                  class="health-ring-fill"
                  :stroke="'#00a32a'"
                  :stroke-dasharray="contentHealth.percentages.optimized + ', 100'"
                  d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"
                />
                <text x="18" y="20.35" class="health-ring-text">{{ contentHealth.percentages.optimized }}%</text>
              </svg>
              <span class="health-label">Optimized</span>
              <span class="health-count">{{ contentHealth.optimized }} posts</span>
            </div>
            <div class="health-item">
              <svg viewBox="0 0 36 36" class="health-ring">
                <path
                  class="health-ring-bg"
                  d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"
                />
                <path
                  class="health-ring-fill"
                  :stroke="'#d63638'"
                  :stroke-dasharray="contentHealth.percentages.missingMeta + ', 100'"
                  d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"
                />
                <text x="18" y="20.35" class="health-ring-text">{{ contentHealth.percentages.missingMeta }}%</text>
              </svg>
              <span class="health-label">Missing Meta</span>
              <span class="health-count">{{ contentHealth.missingMeta }} posts</span>
            </div>
            <div class="health-item">
              <svg viewBox="0 0 36 36" class="health-ring">
                <path
                  class="health-ring-bg"
                  d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"
                />
                <path
                  class="health-ring-fill"
                  :stroke="'#e65100'"
                  :stroke-dasharray="contentHealth.percentages.lowScore + ', 100'"
                  d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"
                />
                <text x="18" y="20.35" class="health-ring-text">{{ contentHealth.percentages.lowScore }}%</text>
              </svg>
              <span class="health-label">Low Score (&lt;40)</span>
              <span class="health-count">{{ contentHealth.lowScore }} posts</span>
            </div>
            <div class="health-item">
              <svg viewBox="0 0 36 36" class="health-ring">
                <path
                  class="health-ring-bg"
                  d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"
                />
                <path
                  class="health-ring-fill"
                  :stroke="'#dba617'"
                  :stroke-dasharray="contentHealth.percentages.noFocusKeyword + ', 100'"
                  d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"
                />
                <text x="18" y="20.35" class="health-ring-text">{{ contentHealth.percentages.noFocusKeyword }}%</text>
              </svg>
              <span class="health-label">No Focus Keyword</span>
              <span class="health-count">{{ contentHealth.noFocusKeyword }} posts</span>
            </div>
          </div>
        </a-card>
      </a-col>
    </a-row>

    <!-- Site Audit Summary + Quick Actions -->
    <a-row :gutter="[24, 24]" class="mb-24">
      <a-col :xs="24" :lg="14">
        <a-card title="Site Audit Summary" :loading="loadingAudit">
          <template #extra>
            <a-button
              type="link"
              :href="siteAuditorUrl"
              size="small"
            >View Full Report</a-button>
          </template>
          <div v-if="!auditResults || !auditResults.completed_at" class="empty-state">
            <AuditOutlined style="font-size: 48px; color: #d9d9d9" />
            <p>No audit has been run yet. Run a site audit to see results here.</p>
          </div>
          <div v-else>
            <a-row :gutter="16">
              <a-col :span="6">
                <a-statistic title="Total Issues" :value="auditResults.total_issues || 0" :value-style="{ fontSize: '24px' }" />
              </a-col>
              <a-col :span="6">
                <a-statistic title="Critical" :value="auditResults.critical || 0" :value-style="{ fontSize: '24px', color: '#d63638' }" />
              </a-col>
              <a-col :span="6">
                <a-statistic title="Warnings" :value="auditResults.warnings || 0" :value-style="{ fontSize: '24px', color: '#dba617' }" />
              </a-col>
              <a-col :span="6">
                <a-statistic title="Passed" :value="auditResults.passed || 0" :value-style="{ fontSize: '24px', color: '#00a32a' }" />
              </a-col>
            </a-row>
            <div style="margin-top: 12px; color: rgba(0,0,0,0.45); font-size: 13px">
              Last audit: {{ auditResults.completed_at }}
            </div>
          </div>
        </a-card>
      </a-col>
      <a-col :xs="24" :lg="10">
        <a-card title="Quick Actions">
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
      </a-col>
    </a-row>

    <!-- Activity Timeline -->
    <a-card title="Recent Activity" :loading="loading" class="mb-24">
      <div v-if="recentActivity.length === 0" class="empty-state">
        <ClockCircleOutlined style="font-size: 48px; color: #d9d9d9" />
        <p>No recent activity to display.</p>
      </div>
      <a-timeline v-else>
        <a-timeline-item
          v-for="(entry, idx) in recentActivity"
          :key="idx"
          :color="entry.status === 'success' ? 'green' : 'red'"
        >
          <template #dot>
            <CheckCircleOutlined v-if="entry.status === 'success'" style="font-size: 16px" />
            <CloseCircleOutlined v-else style="font-size: 16px" />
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
              <a-tag :color="entry.status === 'success' ? 'green' : 'red'" size="small">
                {{ entry.status }}
              </a-tag>
            </div>
          </div>
        </a-timeline-item>
      </a-timeline>
    </a-card>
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
} from '@ant-design/icons-vue'
import api from '@/js/api'

const stats = ref({ optimized: 0, avgScore: 0, activeJobs: 0 })
const recentActivity = ref([])
const loading = ref(false)
const loadingScores = ref(false)
const loadingHealth = ref(false)
const loadingAudit = ref(false)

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

function barWidth(count) {
  if (scoreTotalCount.value === 0) return 0
  return Math.max(2, (count / scoreTotalCount.value) * 100)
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

async function fetchStats() {
  loading.value = true
  try {
    const { data } = await api.get('/dashboard/stats')
    stats.value = data.stats || {}
    recentActivity.value = data.recent || []
  } catch (e) {
    console.error('Failed to load dashboard stats', e)
  } finally {
    loading.value = false
  }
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
})
</script>

<style scoped>
.dashboard { padding: 0; }
.mb-24 { margin-bottom: 24px; }

/* Score Distribution Bar Chart */
.score-chart { display: flex; flex-direction: column; gap: 12px; }
.score-bar-row { display: flex; align-items: center; gap: 12px; }
.score-bar-label { width: 140px; font-size: 13px; color: rgba(0, 0, 0, 0.65); flex-shrink: 0; text-align: right; }
.score-bar-track { flex: 1; height: 24px; background: #f5f5f5; border-radius: 4px; overflow: hidden; }
.score-bar-fill { height: 100%; border-radius: 4px; transition: width 0.6s ease; min-width: 2px; }
.score-bar-count { width: 36px; font-size: 13px; font-weight: 600; text-align: right; flex-shrink: 0; }

/* Content Health Ring Charts */
.health-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 24px; }
.health-item { display: flex; flex-direction: column; align-items: center; text-align: center; }
.health-ring { width: 80px; height: 80px; }
.health-ring-bg {
  fill: none;
  stroke: #f0f0f0;
  stroke-width: 3;
}
.health-ring-fill {
  fill: none;
  stroke-width: 3;
  stroke-linecap: round;
  stroke-dashoffset: 25;
  transition: stroke-dasharray 0.6s ease;
}
.health-ring-text {
  fill: rgba(0, 0, 0, 0.85);
  font-size: 8px;
  font-weight: 600;
  text-anchor: middle;
}
.health-label { margin-top: 8px; font-size: 13px; color: rgba(0, 0, 0, 0.65); }
.health-count { font-size: 12px; color: rgba(0, 0, 0, 0.45); }

/* Quick Actions */
.quick-actions { display: flex; flex-direction: column; gap: 12px; }

/* Activity Timeline */
.timeline-entry { display: flex; flex-direction: column; gap: 4px; }
.timeline-header { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.timeline-title { font-weight: 500; }
.timeline-meta { display: flex; align-items: center; gap: 8px; }
.timeline-time { font-size: 12px; color: rgba(0, 0, 0, 0.45); }

/* Empty State */
.empty-state { text-align: center; padding: 32px 0; }
.empty-state p { margin-top: 12px; color: rgba(0, 0, 0, 0.45); }

/* Responsive */
@media (max-width: 768px) {
  .score-bar-label { width: 100px; font-size: 12px; }
  .health-grid { grid-template-columns: repeat(2, 1fr); gap: 16px; }
  .health-ring { width: 64px; height: 64px; }
}
@media (max-width: 480px) {
  .score-bar-label { width: 80px; font-size: 11px; }
}
</style>
