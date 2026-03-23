<template>
  <div class="site-auditor">
    <!-- Status / Progress -->
    <a-card v-if="status.state === 'running'" class="mb-24">
      <template #title><span>Audit in Progress</span></template>
      <a-progress :percent="progressPercent" :status="'active'" />
      <p style="margin: 12px 0 4px">
        {{ status.completed }} / {{ status.total }} posts processed
      </p>
      <p v-if="status.current" style="color: rgba(0,0,0,0.45); margin: 0">
        Currently auditing: {{ status.current }}
      </p>
      <template #extra>
        <a-button danger :loading="cancelling" @click="cancelAudit">Cancel</a-button>
      </template>
    </a-card>

    <!-- Idle / Results Header -->
    <a-card v-else class="mb-24">
      <template #title><span>Site Auditor</span></template>
      <template #extra>
        <a-button type="primary" :loading="starting" @click="runAudit">Run Audit</a-button>
      </template>
      <p v-if="!hasResults" style="color: rgba(0,0,0,0.45); margin: 0">
        Run a site-wide SEO audit to analyse all published content.
      </p>
      <p v-else style="color: rgba(0,0,0,0.45); margin: 0">
        Last audit: {{ results.completed_at }}
      </p>
    </a-card>

    <!-- Results -->
    <template v-if="hasResults && status.state !== 'running'">
      <!-- Score Overview -->
      <a-row :gutter="24" class="mb-24">
        <a-col :xs="24" :md="8">
          <a-card>
            <a-statistic title="Site Health Score" :value="results.health_score" suffix="/ 100"
              :value-style="{ color: scoreColor(results.health_score) }" />
          </a-card>
        </a-col>
        <a-col :xs="24" :md="8">
          <a-card>
            <a-statistic title="Average Post Score" :value="results.avg_post_score" suffix="/ 100" />
          </a-card>
        </a-col>
        <a-col :xs="24" :md="8">
          <a-card>
            <a-statistic title="Posts Audited" :value="results.total_posts" />
          </a-card>
        </a-col>
      </a-row>

      <!-- Score Distribution -->
      <a-card class="mb-24">
        <template #title><span>Score Distribution</span></template>
        <a-row :gutter="16">
          <a-col :span="8">
            <a-statistic title="Good (70+)" :value="results.distribution?.good || 0" :value-style="{ color: '#52c41a' }" />
          </a-col>
          <a-col :span="8">
            <a-statistic title="OK (40-69)" :value="results.distribution?.ok || 0" :value-style="{ color: '#faad14' }" />
          </a-col>
          <a-col :span="8">
            <a-statistic title="Poor (<40)" :value="results.distribution?.poor || 0" :value-style="{ color: '#ff4d4f' }" />
          </a-col>
        </a-row>
      </a-card>

      <!-- Issues -->
      <a-card v-if="hasIssues" class="mb-24">
        <template #title><span>Issues Found</span></template>

        <!-- Critical -->
        <template v-if="results.issues?.critical?.length">
          <h4 style="color: #ff4d4f; margin-bottom: 8px">Critical Issues</h4>
          <a-collapse>
            <a-collapse-panel
              v-for="(issue, idx) in results.issues.critical"
              :key="'critical-' + idx"
              :header="issue.title"
            >
              <template #extra>
                <a-tag color="red">Critical</a-tag>
              </template>
              <p>{{ issue.message }}</p>
              <a-table
                v-if="issue.posts?.length"
                :columns="postColumns"
                :data-source="issue.posts"
                :pagination="issue.posts.length > 10 ? { pageSize: 10 } : false"
                size="small"
                row-key="id"
              >
                <template #bodyCell="{ column, record }">
                  <template v-if="column.key === 'title'">
                    <a v-if="record.edit" :href="record.edit">{{ record.title }}</a>
                    <span v-else>{{ record.title }}</span>
                  </template>
                  <template v-if="column.key === 'detail'">
                    {{ record.detail || '' }}
                  </template>
                </template>
              </a-table>
            </a-collapse-panel>
          </a-collapse>
        </template>

        <!-- Warnings -->
        <template v-if="results.issues?.warning?.length">
          <h4 style="color: #faad14; margin: 16px 0 8px">Warnings</h4>
          <a-collapse>
            <a-collapse-panel
              v-for="(issue, idx) in results.issues.warning"
              :key="'warning-' + idx"
              :header="issue.title"
            >
              <template #extra>
                <a-tag color="orange">Warning</a-tag>
              </template>
              <p>{{ issue.message }}</p>
              <a-table
                v-if="issue.posts?.length"
                :columns="postColumns"
                :data-source="issue.posts"
                :pagination="issue.posts.length > 10 ? { pageSize: 10 } : false"
                size="small"
                row-key="id"
              >
                <template #bodyCell="{ column, record }">
                  <template v-if="column.key === 'title'">
                    <a v-if="record.edit" :href="record.edit">{{ record.title }}</a>
                    <span v-else>{{ record.title }}</span>
                  </template>
                  <template v-if="column.key === 'detail'">
                    {{ record.detail || '' }}
                  </template>
                </template>
              </a-table>
            </a-collapse-panel>
          </a-collapse>
        </template>

        <!-- Info -->
        <template v-if="results.issues?.info?.length">
          <h4 style="color: #1890ff; margin: 16px 0 8px">Information</h4>
          <a-collapse>
            <a-collapse-panel
              v-for="(issue, idx) in results.issues.info"
              :key="'info-' + idx"
              :header="issue.title"
            >
              <template #extra>
                <a-tag color="blue">Info</a-tag>
              </template>
              <p>{{ issue.message }}</p>
            </a-collapse-panel>
          </a-collapse>
        </template>
      </a-card>

      <a-card v-else class="mb-24">
        <a-result status="success" title="No issues found" sub-title="Your site SEO looks great!" />
      </a-card>
    </template>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import api from '@/js/api'

const status = ref({ state: 'idle', total: 0, completed: 0, current: '' })
const results = ref({})
const starting = ref(false)
const cancelling = ref(false)
let pollTimer = null

const progressPercent = computed(() => {
  if (!status.value.total) return 0
  return Math.round((status.value.completed / status.value.total) * 100)
})

const hasResults = computed(() => {
  return results.value && results.value.health_score !== undefined
})

const hasIssues = computed(() => {
  const issues = results.value?.issues
  if (!issues) return false
  return (issues.critical?.length || 0) + (issues.warning?.length || 0) + (issues.info?.length || 0) > 0
})

const postColumns = [
  { title: 'Post', dataIndex: 'title', key: 'title' },
  { title: 'Detail', dataIndex: 'detail', key: 'detail' },
]

function scoreColor(score) {
  if (score >= 70) return '#52c41a'
  if (score >= 40) return '#faad14'
  return '#ff4d4f'
}

async function fetchStatus() {
  try {
    const { data } = await api.get('/site-audit/status')
    status.value = data
  } catch (e) {
    console.error('Failed to fetch audit status', e)
  }
}

async function fetchResults() {
  try {
    const { data } = await api.get('/site-audit/results')
    if (data && data.health_score !== undefined) {
      results.value = data
    }
  } catch (e) {
    console.error('Failed to fetch audit results', e)
  }
}

function startPolling() {
  stopPolling()
  pollTimer = setInterval(async () => {
    await fetchStatus()
    if (status.value.state !== 'running') {
      stopPolling()
      await fetchResults()
    }
  }, 3000)
}

function stopPolling() {
  if (pollTimer) {
    clearInterval(pollTimer)
    pollTimer = null
  }
}

async function runAudit() {
  starting.value = true
  try {
    await api.post('/site-audit/run')
    await fetchStatus()
    if (status.value.state === 'running') {
      startPolling()
    }
  } catch (e) {
    console.error('Failed to start audit', e)
  } finally {
    starting.value = false
  }
}

async function cancelAudit() {
  cancelling.value = true
  try {
    await api.post('/site-audit/cancel')
    stopPolling()
    await fetchStatus()
  } catch (e) {
    console.error('Failed to cancel audit', e)
  } finally {
    cancelling.value = false
  }
}

onMounted(async () => {
  await Promise.all([fetchStatus(), fetchResults()])
  if (status.value.state === 'running') {
    startPolling()
  }
})

onBeforeUnmount(() => {
  stopPolling()
})
</script>

<style scoped>
.site-auditor {
  padding: 0;
}
.mb-24 {
  margin-bottom: 24px;
}
</style>
