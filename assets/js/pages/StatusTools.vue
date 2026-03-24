<template>
  <div class="status-tools">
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
        <a-tabs v-model:activeKey="activeTab" type="card" size="small">
          <a-tab-pane key="site-auditor" tab="Site Auditor" />
          <a-tab-pane key="migrations" tab="Migrations" />
          <a-tab-pane key="logs" tab="Logs" />
          <a-tab-pane key="scheduled" tab="Scheduled Actions" />
        </a-tabs>
      </div>

      <!-- Content Area -->
      <main class="seo-settings-content">
        <SiteAuditor v-if="activeTab === 'site-auditor'" />
        <Migrations v-else-if="activeTab === 'migrations'" />
        <Logs v-else-if="activeTab === 'logs'" />
        <ScheduledActions v-else-if="activeTab === 'scheduled'" />
      </main>
    </div>
  </div>
</template>

<script setup>
import { ref, computed } from 'vue'
import { AuditOutlined, SwapOutlined, FileTextOutlined, ClockCircleOutlined } from '@ant-design/icons-vue'
import SiteAuditor from './SiteAuditor.vue'
import Migrations from './Migrations.vue'
import Logs from './Logs.vue'
import ScheduledActions from './ScheduledActions.vue'

const activeTab = ref('site-auditor')
const selectedKeys = computed({
  get: () => [activeTab.value],
  set: (val) => { activeTab.value = val[0] || 'site-auditor' }
})

function onMenuClick({ key }) {
  activeTab.value = key
}
</script>

<style scoped>
.status-tools {
  padding: 0;
}

/* Desktop: show sidebar, hide mobile tabs */
.sidebar-desktop {
  display: block;
}
.tabs-mobile {
  display: none;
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
