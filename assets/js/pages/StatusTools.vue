<template>
  <div class="status-tools">
    <a-tabs v-model:activeKey="activeTab" type="card">
      <a-tab-pane key="migrations" tab="Migrations">
        <Migrations />
      </a-tab-pane>
      <a-tab-pane key="logs" tab="Logs">
        <Logs />
      </a-tab-pane>
      <a-tab-pane key="scheduled" tab="Scheduled Actions">
        <ScheduledActions />
      </a-tab-pane>
    </a-tabs>
  </div>
</template>

<script setup>
import { ref } from 'vue'
import Migrations from './Migrations.vue'
import Logs from './Logs.vue'
import ScheduledActions from './ScheduledActions.vue'

const activeTab = ref('migrations')
</script>

<style scoped>
.status-tools {
  padding: 0;
}
</style>
