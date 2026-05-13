<template>
  <div class="scheduled-actions fade-in">

    <!-- Page header -->
    <div class="card" style="margin-bottom: 24px; padding: 22px;">
      <div class="card__head">
        <h2 class="h2">{{ __( 'Scheduled Actions', 'seo-maestro' ) }}</h2>
        <div class="row" style="gap: 10px; align-items: center;">
          <a-switch v-model:checked="autoRefresh" size="small" aria-label="Toggle auto-refresh" />
          <span class="dim" style="font-size: 13px;">{{ __( 'Auto-refresh', 'seo-maestro' ) }}</span>
          <button class="btn btn--ghost btn--sm" :disabled="loading" @click="fetchJobs">
            <Icon name="refresh" :size="12" />
          </button>
        </div>
      </div>
      <p class="dim" style="margin: 0; font-size: 13px;">
        {{ __( 'Background jobs queued for execution. Failed or stuck jobs can be cancelled.', 'seo-maestro' ) }}
      </p>
    </div>

    <!-- Bulk toolbar -->
    <div v-if="selectedIds.length" class="card" style="margin-bottom: 16px; padding: 12px 22px;">
      <div class="row" style="gap: 10px;">
        <!-- translators: %d is the number of selected items -->
        <span class="dim">{{ sprintf( _n( '%d selected', '%d selected', selectedIds.length, 'seo-maestro' ), selectedIds.length ) }}</span>
        <!-- translators: %d is the number of pending actions to run -->
        <a-popconfirm
          :title="sprintf( _n( 'Run %d pending action now?', 'Run %d pending actions now?', selectableRunCount, 'seo-maestro' ), selectableRunCount )"
          :ok-text="__( 'Run now', 'seo-maestro' )"
          :disabled="!selectableRunCount"
          @confirm="bulkRun"
        >
          <button class="btn btn--sm" :disabled="!selectableRunCount || bulkBusy === 'run'">
            {{ __( 'Run', 'seo-maestro' ) }}
          </button>
        </a-popconfirm>
        <!-- translators: %d is the number of actions to cancel -->
        <a-popconfirm
          :title="sprintf( _n( 'Cancel %d action?', 'Cancel %d actions?', selectableCancelCount, 'seo-maestro' ), selectableCancelCount )"
          :ok-text="__( 'Cancel them', 'seo-maestro' )"
          :disabled="!selectableCancelCount"
          @confirm="bulkCancel"
        >
          <button class="btn btn--sm" :disabled="!selectableCancelCount || bulkBusy === 'cancel'">
            {{ __( 'Cancel', 'seo-maestro' ) }}
          </button>
        </a-popconfirm>
        <!-- translators: %d is the number of actions to permanently delete -->
        <a-popconfirm
          :title="sprintf( _n( 'Permanently delete %d action?', 'Permanently delete %d actions?', selectedIds.length, 'seo-maestro' ), selectedIds.length )"
          :ok-text="__( 'Delete', 'seo-maestro' )"
          @confirm="bulkDelete"
        >
          <button class="btn btn--ghost btn--sm" :disabled="bulkBusy === 'delete'">
            {{ __( 'Delete', 'seo-maestro' ) }}
          </button>
        </a-popconfirm>
        <button class="btn btn--ghost btn--sm" @click="clearSelection">{{ __( 'Clear', 'seo-maestro' ) }}</button>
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
              <th>{{ __( 'Name', 'seo-maestro' ) }}</th>
              <th style="width: 120px;">{{ __( 'Status', 'seo-maestro' ) }}</th>
              <th style="width: 180px;">{{ __( 'Next Run', 'seo-maestro' ) }}</th>
              <th style="width: 200px;">{{ __( 'Last Result', 'seo-maestro' ) }}</th>
              <th style="width: 160px; text-align: right;">{{ __( 'Actions', 'seo-maestro' ) }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="loading">
              <td colspan="6" style="text-align: center; padding: 32px;" class="dim">{{ __( 'Loading…', 'seo-maestro' ) }}</td>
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
                  <span class="dim" style="font-size: 12.5px;">{{ job.next_run || '—' }}</span>
                </td>
                <td>
                  <span class="dim" style="font-size: 12.5px;">{{ job.last_result || '—' }}</span>
                </td>
                <td style="text-align: right;">
                  <button
                    v-if="job.status === 'pending'"
                    class="btn btn--ghost btn--sm"
                    :title="__( 'Run now', 'seo-maestro' )"
                    :disabled="runningId === job.id"
                    @click="runNow(job)"
                  >
                    <Icon name="play" :size="12" />
                  </button>
                  <a-popconfirm
                    v-if="job.status === 'pending' || job.status === 'running'"
                    :title="__( 'Cancel this scheduled action?', 'seo-maestro' )"
                    :ok-text="__( 'Yes', 'seo-maestro' )"
                    @confirm="cancelJob(job)"
                  >
                    <button
                      class="btn btn--ghost btn--sm"
                      :title="__( 'Cancel', 'seo-maestro' )"
                      :disabled="cancellingId === job.id"
                    >
                      <Icon name="x" :size="12" />
                    </button>
                  </a-popconfirm>
                  <a-popconfirm
                    :title="__( 'Delete this action row?', 'seo-maestro' )"
                    :ok-text="__( 'Delete', 'seo-maestro' )"
                    @confirm="deleteJob(job)"
                  >
                    <button
                      class="btn btn--ghost btn--sm"
                      :title="__( 'Delete', 'seo-maestro' )"
                      :disabled="deletingId === job.id"
                    >
                      <Icon name="trash" :size="12" />
                    </button>
                  </a-popconfirm>
                </td>
              </tr>
              <tr v-if="!jobs.length">
                <td colspan="6" style="text-align: center; padding: 32px;" class="dim">
                  {{ __( 'No scheduled actions. Action Scheduler jobs will appear here when SEO Maestro queues background work.', 'seo-maestro' ) }}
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

const selectableRunCount = computed(() =>
  jobs.value.filter((j) => selectedIds.value.includes(j.id) && j.status === 'pending').length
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
    message.success( sprintf( __( 'Job "%s" triggered', 'seo-maestro' ), job.name ) )
    await fetchJobs()
  } catch (e) {
    message.error( e.response?.data?.message || __( 'Failed to run job', 'seo-maestro' ) )
  } finally {
    runningId.value = null
  }
}

async function cancelJob(job) {
  cancellingId.value = job.id
  try {
    await api.post('/scheduled-actions/cancel', { id: job.id })
    /* translators: %s is the job name */
    message.success( sprintf( __( 'Job "%s" cancelled', 'seo-maestro' ), job.name ) )
    await fetchJobs()
  } catch (e) {
    message.error( e.response?.data?.message || e.response?.data?.error || __( 'Failed to cancel job', 'seo-maestro' ) )
  } finally {
    cancellingId.value = null
  }
}

async function deleteJob(job) {
  deletingId.value = job.id
  try {
    await api.post('/scheduled-actions/delete', { id: job.id })
    /* translators: %s is the job name */
    message.success( sprintf( __( 'Job "%s" deleted', 'seo-maestro' ), job.name ) )
    selectedIds.value = selectedIds.value.filter((id) => id !== job.id)
    await fetchJobs()
  } catch (e) {
    message.error( e.response?.data?.message || e.response?.data?.error || __( 'Failed to delete job', 'seo-maestro' ) )
  } finally {
    deletingId.value = null
  }
}

function clearSelection() {
  selectedIds.value = []
}

async function runBulkOperation(operation, buildMessages) {
  if (!selectedIds.value.length) return
  bulkBusy.value = operation
  try {
    const { data } = await api.post(`/scheduled-actions/bulk-${operation}`, { ids: selectedIds.value })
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
  success: (n) => sprintf( _n( 'Ran %d action', 'Ran %d actions', n, 'seo-maestro' ), n ),
  /* translators: %d is the number of actions that failed */
  allFailed: (n) => sprintf( _n( 'Failed to run %d action', 'Failed to run %d actions', n, 'seo-maestro' ), n ),
  /* translators: 1: number of succeeded actions, 2: number of failed actions */
  partial: (s, f) => sprintf( __( 'Ran %1$d; %2$d failed', 'seo-maestro' ), s, f ),
  error: () => __( 'Bulk run failed', 'seo-maestro' ),
})

const bulkCancel = () => runBulkOperation('cancel', {
  /* translators: %d is the number of actions that were cancelled */
  success: (n) => sprintf( _n( 'Cancelled %d action', 'Cancelled %d actions', n, 'seo-maestro' ), n ),
  /* translators: %d is the number of actions that failed to cancel */
  allFailed: (n) => sprintf( _n( 'Failed to cancel %d action', 'Failed to cancel %d actions', n, 'seo-maestro' ), n ),
  /* translators: 1: number of succeeded cancellations, 2: number of failed cancellations */
  partial: (s, f) => sprintf( __( 'Cancelled %1$d; %2$d failed', 'seo-maestro' ), s, f ),
  error: () => __( 'Bulk cancel failed', 'seo-maestro' ),
})

const bulkDelete = () => runBulkOperation('delete', {
  /* translators: %d is the number of actions that were deleted */
  success: (n) => sprintf( _n( 'Deleted %d action', 'Deleted %d actions', n, 'seo-maestro' ), n ),
  /* translators: %d is the number of actions that failed to delete */
  allFailed: (n) => sprintf( _n( 'Failed to delete %d action', 'Failed to delete %d actions', n, 'seo-maestro' ), n ),
  /* translators: 1: number of succeeded deletions, 2: number of failed deletions */
  partial: (s, f) => sprintf( __( 'Deleted %1$d; %2$d failed', 'seo-maestro' ), s, f ),
  error: () => __( 'Bulk delete failed', 'seo-maestro' ),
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
