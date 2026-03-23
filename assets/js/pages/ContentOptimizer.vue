<template>
  <div class="optimizer">
    <a-card title="Content optimizer">
      <!-- Filter Bar -->
      <div style="display: flex; flex-wrap: wrap; gap: 12px; margin-bottom: 16px; align-items: center">
        <a-input-search
          v-model:value="filters.search"
          placeholder="Search by title..."
          style="width: 240px"
          allow-clear
          @search="applyFilters"
        />
        <a-select
          v-model:value="filters.post_type"
          style="width: 140px"
          placeholder="Post type"
          @change="applyFilters"
        >
          <a-select-option value="">All types</a-select-option>
          <a-select-option v-for="pt in postTypes" :key="pt" :value="pt">{{ pt }}</a-select-option>
        </a-select>
        <a-select
          v-model:value="filters.scoreRange"
          style="width: 160px"
          placeholder="Score range"
          @change="applyFilters"
        >
          <a-select-option value="">All scores</a-select-option>
          <a-select-option value="0-40">Poor (0-40)</a-select-option>
          <a-select-option value="41-70">Average (41-70)</a-select-option>
          <a-select-option value="71-100">Good (71-100)</a-select-option>
        </a-select>
        <a-select
          v-model:value="filters.optimization_status"
          style="width: 170px"
          placeholder="Status"
          @change="applyFilters"
        >
          <a-select-option value="">All statuses</a-select-option>
          <a-select-option value="optimized">Optimized</a-select-option>
          <a-select-option value="not_optimized">Not optimized</a-select-option>
        </a-select>
        <a-button @click="clearFilters" :disabled="!hasActiveFilters">Clear filters</a-button>
        <div style="flex: 1" />
        <a-button @click="exportCsv" :loading="exporting">Export CSV</a-button>
      </div>

      <!-- Action Bar -->
      <a-space style="margin-bottom: 16px">
        <a-button type="primary" :disabled="!selectedRowKeys.length" :loading="bulkLoading" @click="bulkOptimize">
          Optimize selected ({{ selectedRowKeys.length }})
        </a-button>
        <a-button @click="loadPosts">Refresh</a-button>
      </a-space>

      <!-- Posts Table -->
      <a-table
        :columns="columns"
        :data-source="posts"
        :loading="loading"
        :pagination="paginationConfig"
        :row-selection="{ selectedRowKeys, onChange: onSelectChange }"
        :expanded-row-keys="expandedRowKeys"
        row-key="id"
        @change="handleTableChange"
        @expand="handleExpand"
      >
        <template #bodyCell="{ column, record }">
          <template v-if="column.key === 'seoScore'">
            <a-tag
              :color="record.seoScore >= 80 ? 'green' : record.seoScore >= 50 ? 'orange' : 'red'"
              style="cursor: pointer"
              @click="toggleExpand(record.id)"
            >
              {{ record.seoScore || '---' }}
            </a-tag>
          </template>
          <template v-if="column.key === 'optimized'">
            <a-tag :color="record.optimized ? 'green' : 'default'">
              {{ record.optimized ? 'Yes' : 'No' }}
            </a-tag>
          </template>
          <template v-if="column.key === 'actions'">
            <a-space>
              <a-button size="small" @click="audit(record.id)">Audit</a-button>
              <a-button size="small" type="primary" @click="optimize(record.id)">Optimize</a-button>
            </a-space>
          </template>
        </template>

        <!-- Expandable Audit Details -->
        <template #expandedRowRender="{ record }">
          <div v-if="auditDetails[record.id]" style="padding: 8px 0">
            <a-descriptions :title="'Audit details: ' + record.title" bordered size="small" :column="1">
              <a-descriptions-item label="SEO Title">{{ auditDetails[record.id].seoTitle || '(not set)' }}</a-descriptions-item>
              <a-descriptions-item label="Meta Description">{{ auditDetails[record.id].metaDesc || '(not set)' }}</a-descriptions-item>
              <a-descriptions-item label="Keywords">{{ formatKeywords(auditDetails[record.id].keywords) || '(not set)' }}</a-descriptions-item>
            </a-descriptions>
            <div v-for="(items, section) in auditDetails[record.id].criteria" :key="section" style="margin-top: 12px">
              <h4 style="text-transform: capitalize; margin-bottom: 8px">{{ section.replace(/_/g, ' ') }}</h4>
              <div v-if="items.length === 0" style="color: #999; font-size: 12px">No criteria audited yet</div>
              <div v-for="(item, idx) in items" :key="idx" style="display: flex; align-items: center; gap: 8px; padding: 4px 0">
                <a-tag
                  :color="item.status === 'pass' ? 'green' : item.status === 'fail' ? 'red' : item.status === 'warning' ? 'orange' : 'blue'"
                  size="small"
                >
                  {{ item.status || 'info' }}
                </a-tag>
                <span>{{ item.label || item.name || item.message || 'Criterion' }}</span>
              </div>
            </div>
          </div>
          <div v-else style="padding: 16px; text-align: center">
            <a-spin tip="Loading audit details..." />
          </div>
        </template>
      </a-table>
    </a-card>

    <!-- Before/After Comparison Drawer -->
    <a-drawer
      v-model:open="comparisonDrawerVisible"
      title="Optimization comparison"
      :width="640"
      placement="right"
    >
      <template v-if="comparisonData">
        <a-descriptions bordered :column="1" size="small">
          <a-descriptions-item label="SEO Title (before)">
            <span class="diff-removed">{{ comparisonData.before?.title || '(empty)' }}</span>
          </a-descriptions-item>
          <a-descriptions-item label="SEO Title (after)">
            <span class="diff-added">{{ comparisonData.after?.title || '(empty)' }}</span>
          </a-descriptions-item>
          <a-descriptions-item label="Meta Description (before)">
            <span class="diff-removed">{{ comparisonData.before?.meta_description || '(empty)' }}</span>
          </a-descriptions-item>
          <a-descriptions-item label="Meta Description (after)">
            <span class="diff-added">{{ comparisonData.after?.meta_description || '(empty)' }}</span>
          </a-descriptions-item>
          <a-descriptions-item label="Keywords (before)">
            <span class="diff-removed">{{ formatKeywords(comparisonData.before?.focus_keywords) || '(empty)' }}</span>
          </a-descriptions-item>
          <a-descriptions-item label="Keywords (after)">
            <span class="diff-added">{{ formatKeywords(comparisonData.after?.focus_keywords) || '(empty)' }}</span>
          </a-descriptions-item>
          <a-descriptions-item label="Score (before)">
            <a-tag :color="scoreColor(comparisonData.before?.score)">{{ comparisonData.before?.score ?? '---' }}</a-tag>
          </a-descriptions-item>
          <a-descriptions-item label="Score (after)">
            <a-tag :color="scoreColor(comparisonData.after?.score)">{{ comparisonData.after?.score ?? '---' }}</a-tag>
          </a-descriptions-item>
        </a-descriptions>
        <div style="margin-top: 24px; display: flex; gap: 12px; justify-content: flex-end">
          <a-button @click="revertOptimization" :loading="reverting" danger>Revert</a-button>
          <a-button type="primary" @click="acceptOptimization">Accept</a-button>
        </div>
      </template>
    </a-drawer>

    <!-- Bulk Progress Modal -->
    <a-modal
      v-model:open="bulkProgressVisible"
      title="Bulk optimization progress"
      :footer="null"
      :closable="!bulkActive"
      :maskClosable="false"
    >
      <template v-if="bulkProgress">
        <a-progress
          :percent="bulkProgress.total > 0 ? Math.round(((bulkProgress.completed + bulkProgress.failed) / bulkProgress.total) * 100) : 0"
          :status="bulkProgress.cancelled ? 'exception' : (bulkProgress.completed + bulkProgress.failed) >= bulkProgress.total ? 'success' : 'active'"
        />
        <p style="margin-top: 12px">
          Optimizing {{ bulkProgress.completed + bulkProgress.failed }} / {{ bulkProgress.total }}
          <span v-if="bulkProgress.failed > 0" style="color: #ff4d4f"> ({{ bulkProgress.failed }} failed)</span>
        </p>

        <div v-if="bulkProgress.post_statuses" style="max-height: 200px; overflow-y: auto; margin-top: 8px">
          <div v-for="(status, postId) in bulkProgress.post_statuses" :key="postId" style="display: flex; align-items: center; gap: 8px; padding: 4px 0">
            <a-tag
              :color="status === 'completed' ? 'green' : status === 'failed' ? 'red' : status === 'in_progress' ? 'blue' : 'default'"
              size="small"
            >
              {{ status }}
            </a-tag>
            <span>Post #{{ postId }}</span>
          </div>
        </div>

        <div style="margin-top: 16px; display: flex; gap: 12px; justify-content: flex-end">
          <a-button v-if="bulkActive" @click="cancelBulk" danger>Cancel</a-button>
          <a-button v-else @click="closeBulkProgress" type="primary">Close</a-button>
        </div>

        <div v-if="!bulkActive && !bulkProgress.cancelled" style="margin-top: 12px; padding: 8px; background: #f6ffed; border-radius: 4px">
          {{ bulkProgress.completed }} succeeded, {{ bulkProgress.failed }} failed
        </div>
        <div v-if="bulkProgress.cancelled" style="margin-top: 12px; padding: 8px; background: #fff2e8; border-radius: 4px">
          Operation cancelled. {{ bulkProgress.completed }} completed before cancellation.
        </div>
      </template>
    </a-modal>
  </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted, onUnmounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import api from '@/js/api'
import { message } from 'ant-design-vue'

const route = useRoute()
const router = useRouter()

const posts = ref([])
const loading = ref(false)
const bulkLoading = ref(false)
const selectedRowKeys = ref([])
const total = ref(0)
const pages = ref(0)
const currentPage = ref(1)
const expandedRowKeys = ref([])
const auditDetails = reactive({})
const postTypes = ref(['post', 'page'])
const exporting = ref(false)

// Filters
const filters = reactive({
  search: '',
  post_type: '',
  scoreRange: '',
  optimization_status: '',
  orderby: 'date',
  order: 'desc',
})

// Before/After comparison
const comparisonDrawerVisible = ref(false)
const comparisonData = ref(null)
const comparisonPostId = ref(null)
const reverting = ref(false)

// Bulk progress
const bulkProgressVisible = ref(false)
const bulkProgress = ref(null)
const bulkActive = ref(false)
let bulkPollInterval = null

// Debounce timer for search
let searchTimer = null

const hasActiveFilters = computed(() => {
  return filters.search || filters.post_type || filters.scoreRange || filters.optimization_status
})

const columns = [
  { title: 'Title', dataIndex: 'title', key: 'title', sorter: true, ellipsis: true },
  { title: 'Type', dataIndex: 'type', key: 'type', width: 100, sorter: true },
  { title: 'SEO score', dataIndex: 'seoScore', key: 'seoScore', width: 110, sorter: true },
  { title: 'Optimized', dataIndex: 'optimized', key: 'optimized', width: 100 },
  { title: 'Actions', key: 'actions', width: 180 },
]

const paginationConfig = computed(() => ({
  current: currentPage.value,
  pageSize: 50,
  total: total.value,
  showTotal: (t) => `Total ${t} items`,
}))

function scoreColor(score) {
  if (score >= 80) return 'green'
  if (score >= 50) return 'orange'
  return 'red'
}

function formatKeywords(keywords) {
  if (!keywords) return ''
  if (Array.isArray(keywords)) return keywords.join(', ')
  return String(keywords)
}

function parseScoreRange(range) {
  if (!range) return { min: -1, max: -1 }
  const parts = range.split('-')
  return { min: parseInt(parts[0], 10), max: parseInt(parts[1], 10) }
}

function onSelectChange(keys) {
  selectedRowKeys.value = keys
}

// URL query param sync
function syncFiltersToUrl() {
  const query = {}
  if (filters.search) query.search = filters.search
  if (filters.post_type) query.post_type = filters.post_type
  if (filters.scoreRange) query.scoreRange = filters.scoreRange
  if (filters.optimization_status) query.status = filters.optimization_status
  if (filters.orderby !== 'date') query.orderby = filters.orderby
  if (filters.order !== 'desc') query.order = filters.order
  if (currentPage.value > 1) query.page = String(currentPage.value)
  router.replace({ query }).catch(() => {})
}

function restoreFiltersFromUrl() {
  const q = route.query
  if (q.search) filters.search = q.search
  if (q.post_type) filters.post_type = q.post_type
  if (q.scoreRange) filters.scoreRange = q.scoreRange
  if (q.status) filters.optimization_status = q.status
  if (q.orderby) filters.orderby = q.orderby
  if (q.order) filters.order = q.order
  if (q.page) currentPage.value = parseInt(q.page, 10) || 1
}

function applyFilters() {
  currentPage.value = 1
  syncFiltersToUrl()
  loadPosts()
}

function clearFilters() {
  filters.search = ''
  filters.post_type = ''
  filters.scoreRange = ''
  filters.optimization_status = ''
  filters.orderby = 'date'
  filters.order = 'desc'
  currentPage.value = 1
  syncFiltersToUrl()
  loadPosts()
}

// Debounced search watcher
watch(() => filters.search, () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    applyFilters()
  }, 300)
})

async function loadPosts() {
  loading.value = true
  try {
    const { min, max } = parseScoreRange(filters.scoreRange)
    const params = {
      page: currentPage.value,
      search: filters.search || undefined,
      post_type: filters.post_type || undefined,
      score_min: min >= 0 ? min : undefined,
      score_max: max >= 0 ? max : undefined,
      optimization_status: filters.optimization_status || undefined,
      orderby: filters.orderby || undefined,
      order: filters.order || undefined,
    }
    // Remove undefined values
    Object.keys(params).forEach((k) => params[k] === undefined && delete params[k])

    const { data } = await api.get('/posts', { params })
    posts.value = data.posts || []
    total.value = data.total || 0
    pages.value = data.pages || 0
  } catch (e) {
    console.error(e)
  } finally {
    loading.value = false
  }
}

function handleTableChange(pagination, _filters, sorter) {
  if (pagination.current) {
    currentPage.value = pagination.current
  }
  if (sorter && sorter.field) {
    const sortMap = { title: 'title', type: 'type', seoScore: 'score' }
    filters.orderby = sortMap[sorter.field] || 'date'
    filters.order = sorter.order === 'ascend' ? 'asc' : 'desc'
  }
  syncFiltersToUrl()
  loadPosts()
}

// Expandable audit details
function toggleExpand(id) {
  const idx = expandedRowKeys.value.indexOf(id)
  if (idx >= 0) {
    expandedRowKeys.value.splice(idx, 1)
  } else {
    expandedRowKeys.value.push(id)
    fetchAuditDetails(id)
  }
}

function handleExpand(expanded, record) {
  if (expanded) {
    fetchAuditDetails(record.id)
  }
}

async function fetchAuditDetails(postId) {
  if (auditDetails[postId]) return
  try {
    const { data } = await api.get(`/posts/${postId}/audit-details`)
    auditDetails[postId] = data
  } catch (e) {
    message.error('Failed to load audit details')
  }
}

// Audit
async function audit(id) {
  try {
    await api.post(`/posts/${id}/audit`)
    message.success('Audit completed')
    delete auditDetails[id]
    loadPosts()
  } catch (e) {
    message.error(e.response?.data?.message || 'Audit failed')
  }
}

// Optimize with comparison
async function optimize(id) {
  try {
    const { data } = await api.post(`/posts/${id}/optimize`)
    message.success('Optimization queued')
    comparisonPostId.value = id

    // Wait briefly for async optimization to complete, then fetch comparison.
    if (data.before) {
      comparisonData.value = { before: data.before, after: data.after }
      comparisonDrawerVisible.value = true
    }

    delete auditDetails[id]
    loadPosts()
  } catch (e) {
    message.error(e.response?.data?.message || 'Failed')
  }
}

function acceptOptimization() {
  comparisonDrawerVisible.value = false
  comparisonData.value = null
  comparisonPostId.value = null
}

async function revertOptimization() {
  if (!comparisonPostId.value) return
  reverting.value = true
  try {
    await api.post(`/posts/${comparisonPostId.value}/revert-optimization`)
    message.success('Optimization reverted')
    comparisonDrawerVisible.value = false
    comparisonData.value = null
    comparisonPostId.value = null
    loadPosts()
  } catch (e) {
    message.error(e.response?.data?.message || 'Revert failed')
  } finally {
    reverting.value = false
  }
}

// Bulk optimize with progress
async function bulkOptimize() {
  if (!selectedRowKeys.value.length) return
  bulkLoading.value = true
  bulkProgressVisible.value = true
  bulkActive.value = true
  bulkProgress.value = {
    total: selectedRowKeys.value.length,
    completed: 0,
    failed: 0,
    cancelled: false,
    post_statuses: {},
  }

  try {
    await api.post('/posts/bulk-optimize', { post_ids: selectedRowKeys.value })
    selectedRowKeys.value = []
    startBulkPolling()
  } catch (e) {
    message.error(e.response?.data?.message || 'Bulk optimize failed')
    bulkActive.value = false
  } finally {
    bulkLoading.value = false
  }
}

function startBulkPolling() {
  bulkPollInterval = setInterval(async () => {
    try {
      const { data } = await api.get('/posts/bulk-status')
      if (data.active === false && !data.total) {
        stopBulkPolling()
        bulkActive.value = false
        return
      }
      bulkProgress.value = data
      if (!data.active) {
        stopBulkPolling()
        bulkActive.value = false
        loadPosts()
      }
    } catch (e) {
      stopBulkPolling()
      bulkActive.value = false
    }
  }, 3000)
}

function stopBulkPolling() {
  if (bulkPollInterval) {
    clearInterval(bulkPollInterval)
    bulkPollInterval = null
  }
}

async function cancelBulk() {
  try {
    await api.post('/posts/bulk-cancel')
    message.info('Cancellation requested')
  } catch (e) {
    message.error('Failed to cancel')
  }
}

function closeBulkProgress() {
  bulkProgressVisible.value = false
  bulkProgress.value = null
  loadPosts()
}

// CSV Export
async function exportCsv() {
  exporting.value = true
  try {
    const { min, max } = parseScoreRange(filters.scoreRange)
    const params = {
      search: filters.search || undefined,
      post_type: filters.post_type || undefined,
      score_min: min >= 0 ? min : undefined,
      score_max: max >= 0 ? max : undefined,
      optimization_status: filters.optimization_status || undefined,
    }
    Object.keys(params).forEach((k) => params[k] === undefined && delete params[k])

    const { data } = await api.get('/posts/export', { params })
    const rows = data.rows || []

    const headers = ['ID', 'Title', 'Type', 'SEO Score', 'SEO Title', 'Meta Description', 'Focus Keywords', 'Optimized', 'Last Audit Date']
    const csvRows = [headers.join(',')]

    for (const row of rows) {
      csvRows.push([
        row.id,
        csvEscape(row.title),
        row.type,
        row.seoScore,
        csvEscape(row.seoTitle),
        csvEscape(row.metaDescription),
        csvEscape(row.focusKeywords),
        row.optimized,
        row.lastAuditDate,
      ].join(','))
    }

    const csvContent = csvRows.join('\n')
    const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' })
    const url = URL.createObjectURL(blob)
    const link = document.createElement('a')
    link.href = url
    link.download = 'seo-maestro-export.csv'
    link.click()
    URL.revokeObjectURL(url)
  } catch (e) {
    message.error('Export failed')
  } finally {
    exporting.value = false
  }
}

function csvEscape(value) {
  if (value == null) return ''
  const str = String(value)
  if (str.includes(',') || str.includes('"') || str.includes('\n')) {
    return '"' + str.replace(/"/g, '""') + '"'
  }
  return str
}

// Lifecycle
onMounted(() => {
  restoreFiltersFromUrl()
  loadPosts()
})

onUnmounted(() => {
  stopBulkPolling()
  clearTimeout(searchTimer)
})
</script>

<style scoped>
.diff-removed {
  background-color: #ffeef0;
  color: #cf222e;
  padding: 2px 4px;
  border-radius: 3px;
}
.diff-added {
  background-color: #e6ffec;
  color: #1a7f37;
  padding: 2px 4px;
  border-radius: 3px;
}
</style>
