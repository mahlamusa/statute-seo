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
        <div v-if="selectedIds.length" class="bulk-toolbar">
          <span class="bulk-toolbar__count">
            {{ selectedIds.length }} selected
          </span>
          <a-space>
            <a-popconfirm
              :title="`Run ${selectableRunCount} pending action(s) now?`"
              ok-text="Run now"
              :disabled="!selectableRunCount"
              @confirm="bulkRun"
            >
              <a-button size="small" :disabled="!selectableRunCount" :loading="bulkBusy === 'run'">
                <template #icon><PlayCircleOutlined /></template>
                Run selected
              </a-button>
            </a-popconfirm>
            <a-popconfirm
              :title="`Cancel ${selectableCancelCount} action(s)?`"
              ok-text="Cancel them"
              :disabled="!selectableCancelCount"
              @confirm="bulkCancel"
            >
              <a-button size="small" :disabled="!selectableCancelCount" :loading="bulkBusy === 'cancel'">
                <template #icon><StopOutlined /></template>
                Cancel selected
              </a-button>
            </a-popconfirm>
            <a-popconfirm
              :title="`Permanently delete ${selectedIds.length} action(s)?`"
              ok-text="Delete"
              ok-type="danger"
              @confirm="bulkDelete"
            >
              <a-button size="small" danger :loading="bulkBusy === 'delete'">
                <template #icon><DeleteOutlined /></template>
                Delete selected
              </a-button>
            </a-popconfirm>
            <a-button size="small" type="link" @click="clearSelection">Clear</a-button>
          </a-space>
        </div>

        <a-table
          :columns="columns"
          :data-source="jobs"
          :loading="loading"
          :pagination="{ pageSize: 15, showSizeChanger: false }"
          :row-selection="rowSelection"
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
                <a-popconfirm
                  title="Delete this action row?"
                  ok-text="Delete"
                  ok-type="danger"
                  @confirm="deleteJob(record)"
                >
                  <a-button
                    size="small"
                    type="link"
                    danger
                    :loading="deletingId === record.id"
                  >
                    Delete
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
import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
import api from '@/js/api'
import { message } from 'ant-design-vue'
import {
  SyncOutlined,
  ClockCircleOutlined,
  CheckCircleOutlined,
  CloseCircleOutlined,
  PlayCircleOutlined,
  StopOutlined,
  DeleteOutlined,
} from '@ant-design/icons-vue'

const jobs = ref([])
const loading = ref(false)
const autoRefresh = ref(false)
const runningId = ref(null)
const cancellingId = ref(null)
const deletingId = ref(null)
const selectedIds = ref([])
const bulkBusy = ref(null)
let refreshTimer = null

const rowSelection = computed(() => ({
  selectedRowKeys: selectedIds.value,
  onChange: (keys) => { selectedIds.value = keys },
}))

const selectableRunCount = computed(() =>
  jobs.value.filter((j) => selectedIds.value.includes(j.id) && j.status === 'pending').length
)

const selectableCancelCount = computed(() =>
  jobs.value.filter((j) => selectedIds.value.includes(j.id) && (j.status === 'pending' || j.status === 'running')).length
)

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
    message.error(e.response?.data?.message || e.response?.data?.error || 'Failed to cancel job')
  } finally {
    cancellingId.value = null
  }
}

async function deleteJob(job) {
  deletingId.value = job.id
  try {
    await api.post('/scheduled-actions/delete', { id: job.id })
    message.success(`Job "${job.name}" deleted`)
    selectedIds.value = selectedIds.value.filter((id) => id !== job.id)
    await fetchJobs()
  } catch (e) {
    message.error(e.response?.data?.message || e.response?.data?.error || 'Failed to delete job')
  } finally {
    deletingId.value = null
  }
}

function clearSelection() {
  selectedIds.value = []
}

async function runBulkOperation(operation, label) {
  if (!selectedIds.value.length) return
  bulkBusy.value = operation
  try {
    const { data } = await api.post(`/scheduled-actions/bulk-${operation}`, { ids: selectedIds.value })
    const succeeded = data?.succeeded ?? 0
    const failed = data?.failed ?? 0
    if (failed === 0) {
      message.success(`${label} ${succeeded} action${succeeded === 1 ? '' : 's'}`)
    } else if (succeeded === 0) {
      message.error(`Failed to ${operation} ${failed} action${failed === 1 ? '' : 's'}`)
    } else {
      message.warning(`${label} ${succeeded}; ${failed} failed`)
    }
    selectedIds.value = []
    await fetchJobs()
  } catch (e) {
    message.error(e.response?.data?.message || `Bulk ${operation} failed`)
  } finally {
    bulkBusy.value = null
  }
}

const bulkRun = () => runBulkOperation('run', 'Ran')
const bulkCancel = () => runBulkOperation('cancel', 'Cancelled')
const bulkDelete = () => runBulkOperation('delete', 'Deleted')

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

.bulk-toolbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: var(--seo-space-3);
  padding: var(--seo-space-3) var(--seo-space-4);
  margin-bottom: var(--seo-space-3);
  background: var(--seo-gray-50);
  border: 1px solid var(--seo-gray-200);
  border-radius: var(--seo-radius-md);
}

.bulk-toolbar__count {
  font-size: var(--seo-font-size-sm);
  font-weight: var(--seo-font-weight-medium);
  color: var(--seo-gray-700);
}
</style>
