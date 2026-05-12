<template>
  <div class="status-tools">
    <!-- Audit Progress Banner (above tabs when audit is running) -->
    <div v-if="auditRunning" class="audit-progress-banner seo-card seo-mb-6">
      <div class="seo-card-header seo-flex-between">
        <span class="seo-font-semibold">Audit in Progress</span>
        <a-button size="small" danger :loading="cancelling" @click="cancelAudit">Cancel</a-button>
      </div>
      <div class="seo-card-body">
        <a-progress
          :percent="auditProgress.percent"
          status="active"
          :stroke-color="{ from: 'var(--seo-primary)', to: 'var(--seo-success)' }"
          :stroke-width="10"
        />
        <div class="progress-info seo-flex-between seo-mt-2">
          <span class="seo-text-sm seo-text-muted">
            {{ auditProgress.completed }} / {{ auditProgress.total }} posts processed
          </span>
          <span v-if="auditProgress.current" class="seo-text-sm seo-text-muted">
            Auditing: <strong>{{ auditProgress.current }}</strong>
          </span>
        </div>
      </div>
    </div>

    <!-- Two-column layout -->
    <div class="seo-settings-layout">
      <!-- Desktop Sidebar -->
      <aside class="seo-settings-sidebar sidebar-desktop">
        <a-menu
          v-model:selectedKeys="selectedKeys"
          mode="inline"
          class="seo-menu-no-border"
          @click="onMenuClick"
        >
          <a-menu-item key="site-auditor">
            <template #icon><AuditOutlined /></template>
            <span>Site Auditor</span>
          </a-menu-item>
          <a-menu-item v-if="modules.instantIndexing" key="instant-indexing">
            <template #icon><ThunderboltOutlined /></template>
            <span>Instant Indexing</span>
          </a-menu-item>
          <a-menu-item v-if="modules.monitor404" key="404-monitor">
            <template #icon><WarningOutlined /></template>
            <span>404 Monitor</span>
          </a-menu-item>
          <a-menu-item key="robots-txt">
            <template #icon><RobotOutlined /></template>
            <span>Robots.txt Editor</span>
          </a-menu-item>
          <a-menu-item key="migrations">
            <template #icon><SwapOutlined /></template>
            <span>Migrations</span>
          </a-menu-item>
          <a-menu-item key="logs">
            <template #icon><FileTextOutlined /></template>
            <span>Logs</span>
          </a-menu-item>
          <a-menu-item key="scheduled">
            <template #icon><ClockCircleOutlined /></template>
            <span>Scheduled Actions</span>
          </a-menu-item>
        </a-menu>
      </aside>

      <!-- Mobile Tabs -->
      <div class="tabs-mobile">
        <a-tabs :active-key="activeTab" type="card" size="small" @change="setTab">
          <a-tab-pane key="site-auditor" tab="Site Auditor" />
          <a-tab-pane v-if="modules.instantIndexing" key="instant-indexing" tab="Instant Indexing" />
          <a-tab-pane v-if="modules.monitor404" key="404-monitor" tab="404 Monitor" />
          <a-tab-pane key="robots-txt" tab="Robots.txt" />
          <a-tab-pane key="migrations" tab="Migrations" />
          <a-tab-pane key="logs" tab="Logs" />
          <a-tab-pane key="scheduled" tab="Scheduled Actions" />
        </a-tabs>
      </div>

      <!-- Content Area -->
      <main class="seo-settings-content">
        <SiteAuditor
          v-if="activeTab === 'site-auditor'"
          @audit-started="onAuditStarted"
          @audit-progress="onAuditProgress"
          @audit-finished="onAuditFinished"
        />
        <InstantIndexing v-else-if="activeTab === 'instant-indexing'" />
        <Monitor404 v-else-if="activeTab === '404-monitor'" />
        <RobotsTxtEditor v-else-if="activeTab === 'robots-txt'" />
        <Migrations v-else-if="activeTab === 'migrations'" />
        <Logs v-else-if="activeTab === 'logs'" />
        <ScheduledActions v-else-if="activeTab === 'scheduled'" />
      </main>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { AuditOutlined, SwapOutlined, FileTextOutlined, ClockCircleOutlined, ThunderboltOutlined, WarningOutlined, RobotOutlined } from '@ant-design/icons-vue'
import api from '@/js/api'
import { message } from 'ant-design-vue'
import SiteAuditor from './SiteAuditor.vue'
import InstantIndexing from './InstantIndexing.vue'
import Monitor404 from './Monitor404.vue'
import RobotsTxtEditor from './RobotsTxtEditor.vue'
import Migrations from './Migrations.vue'
import Logs from './Logs.vue'
import ScheduledActions from './ScheduledActions.vue'

const config = window.seoMaestroConfig || {}
const modules = config.modules || { instantIndexing: false, monitor404: false }

const VALID_TABS = ['site-auditor', 'instant-indexing', '404-monitor', 'robots-txt', 'migrations', 'logs', 'scheduled']

function readTabFromUrl() {
  if (typeof window === 'undefined') return null
  const params = new URLSearchParams(window.location.search)
  const tab = params.get('tab')
  return tab && VALID_TABS.includes(tab) ? tab : null
}

const activeTab = ref(readTabFromUrl() || 'site-auditor')

const selectedKeys = computed({
  get: () => [activeTab.value],
  set: (val) => setTab(val[0] || 'site-auditor'),
})

function setTab(tab) {
  activeTab.value = tab
  if (typeof window === 'undefined' || !window.history?.replaceState) return
  const url = new URL(window.location.href)
  if (tab === 'site-auditor') {
    url.searchParams.delete('tab')
  } else {
    url.searchParams.set('tab', tab)
  }
  window.history.replaceState(null, '', url)
}

function onMenuClick({ key }) {
  setTab(key)
}

function applyTabFromUrl() {
  const tab = readTabFromUrl()
  if (tab && tab !== activeTab.value) activeTab.value = tab
}

onMounted(() => {
  // WP admin bar covers the top 32px (46px on mobile) — keep toasts below it.
  message.config({ top: '60px' })
  window.addEventListener('popstate', applyTabFromUrl)
})

onBeforeUnmount(() => {
  window.removeEventListener('popstate', applyTabFromUrl)
})

// Audit progress state (managed here, above the tabs)
const auditRunning = ref(false)
const cancelling = ref(false)
const auditProgress = ref({ percent: 0, completed: 0, total: 0, current: '' })

function onAuditStarted() {
  auditRunning.value = true
  auditProgress.value = { percent: 0, completed: 0, total: 0, current: '' }
}

function onAuditProgress(data) {
  auditRunning.value = true
  auditProgress.value = {
    percent: data.total > 0 ? Math.round((data.completed / data.total) * 100) : 0,
    completed: data.completed,
    total: data.total,
    current: data.current || '',
  }
}

function onAuditFinished() {
  auditRunning.value = false
  auditProgress.value = { percent: 0, completed: 0, total: 0, current: '' }
}

async function cancelAudit() {
  cancelling.value = true
  try {
    await api.post('/site-audit/cancel')
    message.success('Audit cancelled')
    auditRunning.value = false
  } catch (e) {
    message.error('Failed to cancel audit')
  } finally {
    cancelling.value = false
  }
}
</script>

<style scoped>
.status-tools {
  padding: 0;
}

.audit-progress-banner {
  animation: seo-fade-in 0.3s ease;
}

.progress-info {
  flex-wrap: wrap;
  gap: var(--seo-space-2);
}

/* Desktop: show sidebar, hide mobile tabs */
.sidebar-desktop {
  display: block;
}
.tabs-mobile {
  display: none !important;
}

/* Mobile: hide sidebar, show tabs */
@media (max-width: 782px) {
  .sidebar-desktop {
    display: none;
  }
  .tabs-mobile {
    display: block;
    margin-bottom: var(--seo-space-4);
  }
}
</style>
