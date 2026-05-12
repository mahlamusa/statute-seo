<template>
  <div class="dashboard" :class="{ 'dashboard--visible': mounted }">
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
      <!-- Hero: Overall SEO Health -->
      <a-card class="seo-mb-6 hero-card">
        <a-skeleton :loading="loading || loadingHealth" active :paragraph="{ rows: 2 }">
          <div class="hero-inner">
            <div class="hero-score-block">
              <div class="hero-score-number" :style="{ color: scoreColor(stats.avgScore) }">
                {{ stats.avgScore }}
              </div>
              <div class="hero-score-denom">/100</div>
              <div class="hero-verdict">
                <span class="hero-severity-dot" :style="{ background: scoreColor(stats.avgScore) }"></span>
                {{ scoreVerdict(stats.avgScore) }}
              </div>
            </div>
            <div class="hero-meta">
              <div class="hero-meta-label">Overall SEO Health</div>
              <div class="hero-meta-sub seo-text-muted">
                Based on {{ contentHealth.total }} tracked posts
              </div>
              <a-button
                type="primary"
                class="hero-audit-btn"
                :loading="actions.audit"
                @click="confirmAction('audit')"
              >
                <template #icon><SearchOutlined /></template>
                Run Site Audit
              </a-button>
            </div>
          </div>
        </a-skeleton>
      </a-card>

      <!-- Where You Stand: 4 KPIs -->
      <a-card class="seo-mb-6">
        <a-skeleton :loading="loadingHealth" active :paragraph="{ rows: 3 }">
          <div class="kpi-row">
            <div
              v-for="item in healthItems"
              :key="item.key"
              class="kpi-item"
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
              <span class="kpi-label">{{ item.label }}</span>
              <span class="kpi-count seo-text-muted">{{ item.count }} posts</span>
            </div>
          </div>
        </a-skeleton>
      </a-card>

      <!-- Recent Activity -->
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
    </template>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { Modal, message } from 'ant-design-vue'
import {
  CheckCircleOutlined,
  CloseCircleOutlined,
  SearchOutlined,
  ClockCircleOutlined,
  ExclamationCircleOutlined,
  ReloadOutlined,
} from '@ant-design/icons-vue'
import api from '@/js/api'

const mounted = ref(false)
const stats = ref({ optimized: 0, avgScore: 0, activeJobs: 0 })
const recentActivity = ref([])
const loading = ref(false)
const loadingHealth = ref(false)
const fetchError = ref(false)

const contentHealth = ref({
  total: 0,
  optimized: 0,
  missingMeta: 0,
  lowScore: 0,
  noFocusKeyword: 0,
  percentages: { optimized: 0, missingMeta: 0, lowScore: 0, noFocusKeyword: 0 },
})

const actions = ref({ audit: false })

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
    color: 'var(--seo-gray-400)',
  },
  {
    key: 'lowScore',
    label: 'Low Score (<40)',
    count: contentHealth.value.lowScore,
    percent: contentHealth.value.percentages.lowScore,
    color: 'var(--seo-gray-400)',
  },
  {
    key: 'noFocusKeyword',
    label: 'No Focus Keyword',
    count: contentHealth.value.noFocusKeyword,
    percent: contentHealth.value.percentages.noFocusKeyword,
    color: 'var(--seo-gray-400)',
  },
])

function scoreColor(score) {
  if (score >= 70) return 'var(--seo-score-good)'
  if (score >= 50) return 'var(--seo-score-average)'
  if (score >= 30) return 'var(--seo-score-poor)'
  return 'var(--seo-gray-500)'
}

function scoreVerdict(score) {
  if (score >= 70) return 'Healthy'
  if (score >= 50) return 'Needs work'
  return 'Critical'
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
  if (type !== 'audit') return
  Modal.confirm({
    title: 'Run Site Audit?',
    content: 'This will start a full site-wide SEO audit. It may take a few minutes depending on the number of posts.',
    okText: 'Proceed',
    onOk: runSiteAudit,
  })
}

async function runSiteAudit() {
  actions.value.audit = true
  try {
    await api.post('/site-audit/run')
    message.success('Site audit started')
  } catch (e) {
    message.error(e.response?.data?.message || 'Failed to start audit')
  } finally {
    actions.value.audit = false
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
  fetchContentHealth()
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

onMounted(() => {
  fetchStats()
  fetchContentHealth()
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

/* Hero card */
.hero-card {
  border-radius: var(--seo-radius-lg);
}

.hero-inner {
  display: flex;
  align-items: center;
  gap: var(--seo-space-8);
}

.hero-score-block {
  display: flex;
  align-items: baseline;
  gap: var(--seo-space-1);
  flex-shrink: 0;
  flex-wrap: wrap;
}

.hero-score-number {
  font-size: 64px;
  font-weight: var(--seo-font-weight-bold);
  line-height: 1;
}

.hero-score-denom {
  font-size: var(--seo-font-size-xl);
  color: var(--seo-gray-400);
  align-self: flex-end;
  padding-bottom: 6px;
}

.hero-verdict {
  width: 100%;
  display: flex;
  align-items: center;
  gap: var(--seo-space-2);
  font-size: var(--seo-font-size-base);
  font-weight: var(--seo-font-weight-medium);
  color: var(--seo-gray-600);
  margin-top: var(--seo-space-1);
}

.hero-severity-dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  flex-shrink: 0;
}

.hero-meta {
  flex: 1;
}

.hero-meta-label {
  font-size: var(--seo-font-size-lg);
  font-weight: var(--seo-font-weight-semibold);
  color: var(--seo-gray-900);
  margin-bottom: var(--seo-space-1);
}

.hero-meta-sub {
  font-size: var(--seo-font-size-sm);
  margin-bottom: var(--seo-space-4);
}

.hero-audit-btn {
  min-width: 160px;
}

@media (max-width: 576px) {
  .hero-inner {
    flex-direction: column;
    align-items: flex-start;
    gap: var(--seo-space-4);
  }

  .hero-score-number {
    font-size: 48px;
  }
}

/* KPI row */
.kpi-row {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: var(--seo-space-4);
}

@media (max-width: 992px) {
  .kpi-row {
    grid-template-columns: repeat(2, 1fr);
  }
}

@media (max-width: 576px) {
  .kpi-row {
    grid-template-columns: repeat(2, 1fr);
    gap: var(--seo-space-3);
  }
}

.kpi-item {
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;
}

.kpi-label {
  margin-top: var(--seo-space-2);
  font-size: var(--seo-font-size-base);
  color: var(--seo-gray-600);
  font-weight: var(--seo-font-weight-medium);
}

.kpi-count {
  font-size: var(--seo-font-size-sm);
}

/* Activity table */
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

@media (max-width: 782px) {
  .activity-header {
    display: none;
  }

  .activity-row {
    display: flex;
    flex-direction: column;
    gap: var(--seo-space-2);
    padding: var(--seo-space-4);
  }

  .activity-col--title { order: 1; }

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
}
</style>
