<template>
  <div class="scheduled-actions fade-in">

    <!-- Page header -->
    <div class="card" style="margin-bottom: 24px; padding: 22px;">
      <div class="card__head">
        <h2 class="h2">{{ __( 'Scheduled Actions', 'statute-seo' ) }}</h2>
        <div class="row" style="gap: 10px; align-items: center;">
          <a-switch v-model:checked="autoRefresh" size="small" aria-label="Toggle auto-refresh" />
          <span class="dim" style="font-size: 13px;">{{ __( 'Auto-refresh', 'statute-seo' ) }}</span>
          <button class="btn btn--ghost btn--sm" :disabled="loading" @click="fetchJobs">
            <Icon name="refresh" :size="12" />
          </button>
        </div>
      </div>
      <p class="dim" style="margin: 0; font-size: 13px;">
        {{ __( 'Background jobs queued for execution. Failed or stuck jobs can be cancelled.', 'statute-seo' ) }}
      </p>
    </div>

    <!-- Bulk toolbar -->
    <div v-if="selectedIds.length" class="card" style="margin-bottom: 16px; padding: 12px 22px;">
      <div class="row" style="gap: 10px;">
        <span class="dim">{{ sprintf( /* translators: %d: number of selected items */ _n( '%d selected', '%d selected', selectedIds.length, 'statute-seo' ), selectedIds.length ) }}</span>
        <a-popconfirm
          :title="sprintf( /* translators: %d: number of pending actions to run */ _n( 'Run %d pending action now?', 'Run %d pending actions now?', selectableRunCount, 'statute-seo' ), selectableRunCount )"
          :ok-text="__( 'Run now', 'statute-seo' )"
          :disabled="!selectableRunCount"
          @confirm="bulkRun"
        >
          <button class="btn btn--sm" :disabled="!selectableRunCount || bulkBusy === 'run'">
            {{ __( 'Run', 'statute-seo' ) }}
          </button>
        </a-popconfirm>
        <a-popconfirm
          :title="sprintf( /* translators: %d: number of actions to cancel */ _n( 'Cancel %d action?', 'Cancel %d actions?', selectableCancelCount, 'statute-seo' ), selectableCancelCount )"
          :ok-text="__( 'Cancel them', 'statute-seo' )"
          :disabled="!selectableCancelCount"
          @confirm="bulkCancel"
        >
          <button class="btn btn--sm" :disabled="!selectableCancelCount || bulkBusy === 'cancel'">
            {{ __( 'Cancel', 'statute-seo' ) }}
          </button>
        </a-popconfirm>
        <a-popconfirm
          :title="sprintf( /* translators: %d: number of actions to permanently delete */ _n( 'Permanently delete %d action?', 'Permanently delete %d actions?', selectedIds.length, 'statute-seo' ), selectedIds.length )"
          :ok-text="__( 'Delete', 'statute-seo' )"
          @confirm="bulkDelete"
        >
          <button class="btn btn--ghost btn--sm" :disabled="bulkBusy === 'delete'">
            {{ __( 'Delete', 'statute-seo' ) }}
          </button>
        </a-popconfirm>
        <button class="btn btn--ghost btn--sm" @click="clearSelection">{{ __( 'Clear', 'statute-seo' ) }}</button>
      </div>
    </div>

    <!-- Jobs table -->
    <div class="card" style="padding: 0; overflow: hidden;">
      <div style="overflow-x: auto;">
        <table class="table" style="width: 100%;">
          <thead>
            <tr>
              <th style="width: 32px;">
                <input type="checkbox" :checked="allSelected" @change="toggleAll" />
              </th>
              <th>{{ __( 'Name', 'statute-seo' ) }}</th>
              <th style="width: 120px;">{{ __( 'Status', 'statute-seo' ) }}</th>
              <th style="width: 180px;">{{ __( 'Next Run', 'statute-seo' ) }}</th>
              <th style="width: 200px;">{{ __( 'Last Result', 'statute-seo' ) }}</th>
              <th style="width: 160px; text-align: right;">{{ __( 'Actions', 'statute-seo' ) }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="loading">
              <td colspan="6" style="text-align: center; padding: 32px;" class="dim">{{ __( 'Loading…', 'statute-seo' ) }}</td>
            </tr>
            <template v-else>
              <tr v-for="job in jobs" :key="job.id">
                <td>
                  <input type="checkbox" :value="job.id" v-model="selectedIds" />
                </td>
                <td>
                  <span style="font-weight: 500;">{{ job.name }}</span>
                </td>
                <td>
                  <Pill :tone="statusTone(job.status)">{{ job.status }}</Pill>
                </td>
                <td>
                  <span class="dim" style="font-size: 12.5px;">{{ localDateTime(job.next_run) || '—' }}</span>
                </td>
                <td>
                  <span class="dim" style="font-size: 12.5px;">{{ job.last_result || '—' }}</span>
                </td>
                <td style="text-align: right;">
                  <button
                    v-if="job.status === 'pending' && job.can_run !== false"
                    class="btn btn--ghost btn--sm"
                    :title="__( 'Run now', 'statute-seo' )"
                    :disabled="runningId === job.id"
                    @click="runNow(job)"
                  >
                    <Icon name="play" :size="12" />
                  </button>
                  <a-popconfirm
                    v-if="job.status === 'pending' || job.status === 'running'"
                    :title="__( 'Cancel this scheduled action?', 'statute-seo' )"
                    :ok-text="__( 'Yes', 'statute-seo' )"
                    @confirm="cancelJob(job)"
                  >
                    <button
                      class="btn btn--ghost btn--sm"
                      :title="__( 'Cancel', 'statute-seo' )"
                      :disabled="cancellingId === job.id"
                    >
                      <Icon name="x" :size="12" />
                    </button>
                  </a-popconfirm>
                  <a-popconfirm
                    :title="__( 'Delete this action row?', 'statute-seo' )"
                    :ok-text="__( 'Delete', 'statute-seo' )"
                    @confirm="deleteJob(job)"
                  >
                    <button
                      class="btn btn--ghost btn--sm"
                      :title="__( 'Delete', 'statute-seo' )"
                      :disabled="deletingId === job.id"
                    >
                      <Icon name="trash" :size="12" />
                    </button>
                  </a-popconfirm>
                </td>
              </tr>
              <tr v-if="!jobs.length">
                <td colspan="6" style="text-align: center; padding: 32px;" class="dim">
                  {{ __( 'No scheduled actions. Action Scheduler jobs will appear here when Statute SEO queues background work.', 'statute-seo' ) }}
                </td>
              </tr>
            </template>
          </tbody>
        </table>
      </div>
    </div>

  </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
import { __, sprintf, _n } from '@wordpress/i18n'
import api from '@/js/api'
import { message } from 'ant-design-vue'
import Pill from '@/js/components/ui/Pill.vue'
import Icon from '@/js/components/ui/Icon.vue'
import { localDateTime } from '@/js/lib/localDateTime'

const jobs = ref([])
const loading = ref(false)
const autoRefresh = ref(false)
const runningId = ref(null)
const cancellingId = ref(null)
const deletingId = ref(null)
const selectedIds = ref([])
const bulkBusy = ref(null)
let refreshTimer = null

const allSelected = computed(
  () => jobs.value.length > 0 && selectedIds.value.length === jobs.value.length,
)

function toggleAll(e) {
  selectedIds.value = e.target.checked ? jobs.value.map((j) => j.id) : []
}

function statusTone(status) {
  if (status === 'completed' || status === 'complete') return 'green'
  if (status === 'failed') return 'red'
  if (status === 'running') return 'accent'
  return 'gold'
}

// Running a migration action needs manage_options; the server says per action whether this user may run it.
const runnableSelectedIds = computed(() =>
  selectedIds.value.filter((id) => jobs.value.find((j) => j.id === id)?.can_run !== false)
)

const selectableRunCount = computed(() =>
  jobs.value.filter((j) => runnableSelectedIds.value.includes(j.id) && j.status === 'pending').length
)

const selectableCancelCount = computed(() =>
  jobs.value.filter((j) => selectedIds.value.includes(j.id) && (j.status === 'pending' || j.status === 'running')).length
)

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
    /* translators: %s is the job name */
    message.success( sprintf( __( 'Job "%s" triggered', 'statute-seo' ), job.name ) )
    await fetchJobs()
  } catch (e) {
    message.error( e.response?.data?.message || __( 'Failed to run job', 'statute-seo' ) )
  } finally {
    runningId.value = null
  }
}

async function cancelJob(job) {
  cancellingId.value = job.id
  try {
    await api.post('/scheduled-actions/cancel', { id: job.id })
    /* translators: %s is the job name */
    message.success( sprintf( __( 'Job "%s" cancelled', 'statute-seo' ), job.name ) )
    await fetchJobs()
  } catch (e) {
    message.error( e.response?.data?.message || e.response?.data?.error || __( 'Failed to cancel job', 'statute-seo' ) )
  } finally {
    cancellingId.value = null
  }
}

async function deleteJob(job) {
  deletingId.value = job.id
  try {
    await api.post('/scheduled-actions/delete', { id: job.id })
    /* translators: %s is the job name */
    message.success( sprintf( __( 'Job "%s" deleted', 'statute-seo' ), job.name ) )
    selectedIds.value = selectedIds.value.filter((id) => id !== job.id)
    await fetchJobs()
  } catch (e) {
    message.error( e.response?.data?.message || e.response?.data?.error || __( 'Failed to delete job', 'statute-seo' ) )
  } finally {
    deletingId.value = null
  }
}

function clearSelection() {
  selectedIds.value = []
}

async function runBulkOperation(operation, buildMessages, ids = selectedIds.value) {
  if (!ids.length) return
  bulkBusy.value = operation
  try {
    const { data } = await api.post(`/scheduled-actions/bulk-${operation}`, { ids })
    const succeeded = data?.succeeded ?? 0
    const failed = data?.failed ?? 0
    if (failed === 0) {
      message.success( buildMessages.success(succeeded) )
    } else if (succeeded === 0) {
      message.error( buildMessages.allFailed(failed) )
    } else {
      message.warning( buildMessages.partial(succeeded, failed) )
    }
    selectedIds.value = []
    await fetchJobs()
  } catch (e) {
    message.error( e.response?.data?.message || buildMessages.error() )
  } finally {
    bulkBusy.value = null
  }
}

const bulkRun = () => runBulkOperation('run', {
  /* translators: %d is the number of actions that were run */
  success: (n) => sprintf( _n( 'Ran %d action', 'Ran %d actions', n, 'statute-seo' ), n ),
  /* translators: %d is the number of actions that failed */
  allFailed: (n) => sprintf( _n( 'Failed to run %d action', 'Failed to run %d actions', n, 'statute-seo' ), n ),
  /* translators: 1: number of succeeded actions, 2: number of failed actions */
  partial: (s, f) => sprintf( __( 'Ran %1$d; %2$d failed', 'statute-seo' ), s, f ),
  error: () => __( 'Bulk run failed', 'statute-seo' ),
}, runnableSelectedIds.value)

const bulkCancel = () => runBulkOperation('cancel', {
  /* translators: %d is the number of actions that were cancelled */
  success: (n) => sprintf( _n( 'Cancelled %d action', 'Cancelled %d actions', n, 'statute-seo' ), n ),
  /* translators: %d is the number of actions that failed to cancel */
  allFailed: (n) => sprintf( _n( 'Failed to cancel %d action', 'Failed to cancel %d actions', n, 'statute-seo' ), n ),
  /* translators: 1: number of succeeded cancellations, 2: number of failed cancellations */
  partial: (s, f) => sprintf( __( 'Cancelled %1$d; %2$d failed', 'statute-seo' ), s, f ),
  error: () => __( 'Bulk cancel failed', 'statute-seo' ),
})

const bulkDelete = () => runBulkOperation('delete', {
  /* translators: %d is the number of actions that were deleted */
  success: (n) => sprintf( _n( 'Deleted %d action', 'Deleted %d actions', n, 'statute-seo' ), n ),
  /* translators: %d is the number of actions that failed to delete */
  allFailed: (n) => sprintf( _n( 'Failed to delete %d action', 'Failed to delete %d actions', n, 'statute-seo' ), n ),
  /* translators: 1: number of succeeded deletions, 2: number of failed deletions */
  partial: (s, f) => sprintf( __( 'Deleted %1$d; %2$d failed', 'statute-seo' ), s, f ),
  error: () => __( 'Bulk delete failed', 'statute-seo' ),
})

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
