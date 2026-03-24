<template>
  <div class="scheduled-actions">
    <div class="seo-card">
      <div class="seo-card-header seo-flex-between">
        <span>Scheduled Actions</span>
        <div class="seo-flex seo-gap-3 seo-items-center">
          <a-switch v-model:checked="autoRefresh" size="small" aria-label="Toggle auto-refresh" />
          <span class="seo-text-sm seo-text-muted">Auto-refresh</span>
          <a-button size="small" :loading="loading" @click="fetchJobs">
            <template #icon><SyncOutlined /></template>
          </a-button>
        </div>
      </div>
      <div class="seo-card-body">
        <a-table
          :columns="columns"
          :data-source="jobs"
          :loading="loading"
          :pagination="{ pageSize: 15, showSizeChanger: false }"
          row-key="id"
          size="middle"
          aria-label="Scheduled background actions"
        >
          <template #bodyCell="{ column, record }">
            <template v-if="column.key === 'name'">
              <span class="seo-font-medium">{{ record.name }}</span>
            </template>
            <template v-else-if="column.key === 'status'">
              <a-tag :color="jobStatusColor(record.status)">
                <span class="seo-flex-center seo-gap-1">
                    <SyncOutlined v-if="record.status === 'running'" spin aria-label="Job is running" />
                  <ClockCircleOutlined v-else-if="record.status === 'pending'" />
                  <CheckCircleOutlined v-else-if="record.status === 'complete'" />
                  <CloseCircleOutlined v-else-if="record.status === 'failed'" />
                  {{ record.status }}
                </span>
              </a-tag>
            </template>
            <template v-else-if="column.key === 'next_run'">
              <span class="seo-text-sm">{{ record.next_run || '\u2014' }}</span>
            </template>
            <template v-else-if="column.key === 'last_result'">
              <span class="seo-text-sm">{{ record.last_result || '\u2014' }}</span>
            </template>
            <template v-else-if="column.key === 'actions'">
              <a-space>
                <a-button
                  v-if="record.status === 'pending'"
                  size="small"
                  type="link"
                  :loading="runningId === record.id"
                  @click="runNow(record)"
                >
                  <template #icon><PlayCircleOutlined /></template>
                  Run Now
                </a-button>
                <a-popconfirm
                  v-if="record.status === 'pending' || record.status === 'running'"
                  title="Cancel this scheduled action?"
                  ok-text="Yes"
                  @confirm="cancelJob(record)"
                >
                  <a-button
                    size="small"
                    type="link"
                    danger
                    :loading="cancellingId === record.id"
                  >
                    Cancel
                  </a-button>
                </a-popconfirm>
              </a-space>
            </template>
          </template>
          <template #emptyText>
            <div class="seo-empty-state">
              <div class="seo-empty-state-icon">
                <ClockCircleOutlined />
              </div>
              <div class="seo-empty-state-title">No scheduled actions</div>
              <div class="seo-empty-state-text">
                Action Scheduler jobs will appear here when SEO Maestro queues background work.
              </div>
            </div>
          </template>
        </a-table>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, watch, onMounted, onUnmounted } from 'vue'
import api from '@/js/api'
import { message } from 'ant-design-vue'
import {
  SyncOutlined,
  ClockCircleOutlined,
  CheckCircleOutlined,
  CloseCircleOutlined,
  PlayCircleOutlined,
} from '@ant-design/icons-vue'

const jobs = ref([])
const loading = ref(false)
const autoRefresh = ref(false)
const runningId = ref(null)
const cancellingId = ref(null)
let refreshTimer = null

const columns = [
  { title: 'Job Name', dataIndex: 'name', key: 'name' },
  { title: 'Status', dataIndex: 'status', key: 'status', width: 120 },
  { title: 'Next Run', dataIndex: 'next_run', key: 'next_run', width: 180 },
  { title: 'Last Result', dataIndex: 'last_result', key: 'last_result', width: 200 },
  { title: 'Actions', key: 'actions', width: 180 },
]

function jobStatusColor(status) {
  const map = {
    pending: 'blue',
    running: 'processing',
    complete: 'green',
    failed: 'red',
    cancelled: 'default',
  }
  return map[status] || 'default'
}

async function fetchJobs() {
  loading.value = true
  try {
    const { data } = await api.get('/scheduled-actions')
    jobs.value = data.jobs || []
  } catch (e) {
    console.error(e)
  } finally {
    loading.value = false
  }
}

async function runNow(job) {
  runningId.value = job.id
  try {
    await api.post('/scheduled-actions/run', { id: job.id })
    message.success(`Job "${job.name}" triggered`)
    await fetchJobs()
  } catch (e) {
    message.error(e.response?.data?.message || 'Failed to run job')
  } finally {
    runningId.value = null
  }
}

async function cancelJob(job) {
  cancellingId.value = job.id
  try {
    await api.post('/scheduled-actions/cancel', { id: job.id })
    message.success(`Job "${job.name}" cancelled`)
    await fetchJobs()
  } catch (e) {
    message.error(e.response?.data?.message || 'Failed to cancel job')
  } finally {
    cancellingId.value = null
  }
}

watch(autoRefresh, (val) => {
  if (val) {
    refreshTimer = setInterval(fetchJobs, 10000)
  } else {
    clearInterval(refreshTimer)
    refreshTimer = null
  }
})

// Auto-enable refresh if any jobs are running
watch(jobs, (val) => {
  const hasRunning = val.some((j) => j.status === 'running')
  if (hasRunning && !autoRefresh.value) {
    autoRefresh.value = true
  }
}, { deep: true })

onMounted(fetchJobs)

onUnmounted(() => {
  if (refreshTimer) clearInterval(refreshTimer)
})
</script>

<style scoped>
.scheduled-actions {
  padding: 0;
}
</style>
