<template>
  <div class="migrations">
    <a-card title="Migrations">
      <a-button type="primary" :loading="detecting" @click="detect" style="margin-bottom: 16px">Detect SEO plugins</a-button>
      <a-table :columns="columns" :data-source="plugins" :loading="detecting" :pagination="false" row-key="key">
        <template #bodyCell="{ column, record }">
          <template v-if="column.key === 'active'">
            <a-tag :color="record.active ? 'green' : 'default'">{{ record.active ? 'Active' : 'Inactive' }}</a-tag>
          </template>
          <template v-if="column.key === 'actions'">
            <a-button size="small" type="primary" :loading="migrating === record.key" @click="startMigration(record.key)">
              Migrate
            </a-button>
          </template>
        </template>
      </a-table>
    </a-card>
    <a-card title="Migration history" style="margin-top: 24px">
      <a-table :columns="historyColumns" :data-source="history" :pagination="false" row-key="date" />
    </a-card>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import api from '@/js/api'
import { message } from 'ant-design-vue'

const plugins = ref([])
const history = ref([])
const detecting = ref(false)
const migrating = ref(null)

const columns = [
  { title: 'Plugin', dataIndex: 'name', key: 'name' },
  { title: 'Status', dataIndex: 'active', key: 'active' },
  { title: 'Actions', key: 'actions' },
]
const historyColumns = [
  { title: 'Plugin', dataIndex: 'plugin_key', key: 'plugin_key' },
  { title: 'Date', dataIndex: 'date', key: 'date' },
  { title: 'Posts migrated', dataIndex: 'count', key: 'count' },
]

async function detect() {
  detecting.value = true
  try {
    const { data } = await api.post('/migrations/detect')
    plugins.value = data.plugins || []
  } catch (e) {
    message.error('Failed to detect plugins')
  } finally {
    detecting.value = false
  }
}

async function startMigration(pluginKey) {
  migrating.value = pluginKey
  try {
    await api.post('/migrations/start', { plugin_key: pluginKey })
    message.success('Migration started')
    loadStatus()
  } catch (e) {
    message.error(e.response?.data?.message || 'Migration failed')
  } finally {
    migrating.value = null
  }
}

async function loadStatus() {
  try {
    const { data } = await api.get('/migrations/status')
    history.value = (data.history || []).reverse()
  } catch (e) {
    console.error(e)
  }
}

onMounted(() => {
  detect()
  loadStatus()
})
</script>
