<template>
  <div class="status-tools">
    <a-tabs v-model:activeKey="activeTab" type="line" size="large">
      <a-tab-pane key="migrations">
        <template #tab>
          <span class="seo-flex-center seo-gap-2">
            <SwapOutlined />
            Migrations
          </span>
        </template>
        <div class="tab-content">
          <Migrations />
        </div>
      </a-tab-pane>
      <a-tab-pane key="logs">
        <template #tab>
          <span class="seo-flex-center seo-gap-2">
            <FileTextOutlined />
            Logs
          </span>
        </template>
        <div class="tab-content">
          <Logs />
        </div>
      </a-tab-pane>
      <a-tab-pane key="scheduled">
        <template #tab>
          <span class="seo-flex-center seo-gap-2">
            <ClockCircleOutlined />
            Scheduled Actions
          </span>
        </template>
        <div class="tab-content">
          <ScheduledActions />
        </div>
      </a-tab-pane>
    </a-tabs>
  </div>
</template>

<script setup>
import { ref } from 'vue'
import { SwapOutlined, FileTextOutlined, ClockCircleOutlined } from '@ant-design/icons-vue'
import Migrations from './Migrations.vue'
import Logs from './Logs.vue'
import ScheduledActions from './ScheduledActions.vue'

const activeTab = ref('migrations')
</script>

<style scoped>
.status-tools {
  padding: 0;
}

.tab-content {
  padding-top: var(--seo-space-4);
}

.status-tools :deep(.ant-tabs-nav) {
  margin-bottom: 0;
}

.status-tools :deep(.ant-tabs-tab) {
  font-size: var(--seo-font-size-md);
  padding: var(--seo-space-3) var(--seo-space-1);
}

.status-tools :deep(.ant-tabs-ink-bar) {
  background: var(--seo-primary);
  height: 3px;
  border-radius: 3px 3px 0 0;
}
</style>
