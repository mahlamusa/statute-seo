<template>
  <div class="logs">
    <a-card title="Logs">
      <a-table
        :columns="columns"
        :data-source="logs"
        :loading="loading"
        :pagination="{ pageSize: 20 }"
        row-key="timestamp"
      >
        <template #bodyCell="{ column, record }">
          <template v-if="column.key === 'status'">
            <a-tag :color="statusColor(record.status)">{{ record.status }}</a-tag>
          </template>
          <template v-else-if="column.key === 'data'">
            <span style="font-size: 12px">{{ formatData(record.data) }}</span>
          </template>
        </template>
      </a-table>
    </a-card>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import api from '@/js/api'

const logs = ref([])
const loading = ref(false)

const columns = [
  { title: 'Action', dataIndex: 'action', key: 'action', width: 120 },
  { title: 'Status', dataIndex: 'status', key: 'status', width: 100 },
  { title: 'Time', dataIndex: 'timestamp', key: 'timestamp', width: 180 },
  { title: 'Data', key: 'data', ellipsis: true },
]

function statusColor(status) {
  if (!status) return 'orange'
  const s = String(status).toLowerCase()
  if (s === 'error') return 'red'
  if (['success', 'sent', 'save_post'].includes(s)) return 'green'
  if (['start', 'queued', 'received'].includes(s)) return 'blue'
  if (s === 'skipped') return 'orange'
  return 'orange'
}

function formatData(data) {
  if (!data || typeof data !== 'object') return '—'
  const parts = []
  if (data.post_id != null) parts.push(`Post #${data.post_id}`)
  if (data.message) parts.push(data.message)
  if (data.plugin_key) parts.push(data.plugin_key)
  if (data.count != null) parts.push(`${data.count} items`)
  if (data.async != null) parts.push(`async: ${data.async}`)
  if (data.score != null) parts.push(`score: ${data.score}`)
  if (data.webhook_url) parts.push(`webhook: ${data.webhook_url}`)
  if (data.reason) parts.push(data.reason)
  if (data.title) parts.push(`title: ${data.title}`)
  if (data.settings != null) parts.push(`settings: ${data.settings}`)
  if (data.posts) parts.push(`posts: ${data.posts}`)
  if (data.terms) parts.push(`terms: ${data.terms}`)
  if (data.users) parts.push(`users: ${data.users}`)
  // Include any other keys so all $data is visible.
  const known = ['post_id', 'message', 'plugin_key', 'count', 'async', 'score', 'webhook_url', 'reason', 'title', 'settings', 'posts', 'terms', 'users']
  const rest = Object.keys(data).filter(k => !known.includes(k))
  if (rest.length) parts.push(JSON.stringify(Object.fromEntries(rest.map(k => [k, data[k]]))))
  return parts.length ? parts.join(' · ') : '—'
}

onMounted(async () => {
  loading.value = true
  try {
    const { data } = await api.get('/logs', { params: { limit: 100 } })
    logs.value = data.logs || []
  } catch (e) {
    console.error(e)
  } finally {
    loading.value = false
  }
})
</script>
