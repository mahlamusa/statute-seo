<template>
  <div class="optimizer">
    <a-card title="Content optimizer">
      <a-space style="margin-bottom: 16px">
        <a-button type="primary" :disabled="!selectedRowKeys.length" :loading="bulkLoading" @click="bulkOptimize">
          Optimize selected ({{ selectedRowKeys.length }})
        </a-button>
        <a-button @click="loadPosts">Refresh</a-button>
      </a-space>
      <a-table
        :columns="columns"
        :data-source="posts"
        :loading="loading"
        :pagination="{ pageSize: 20, showTotal: (t) => `Total ${t} items` }"
        :row-selection="{ selectedRowKeys, onChange: onSelectChange }"
        row-key="id"
      >
        <template #bodyCell="{ column, record }">
          <template v-if="column.key === 'seoScore'">
            <a-tag :color="record.seoScore >= 80 ? 'green' : record.seoScore >= 50 ? 'orange' : 'red'">
              {{ record.seoScore || '—' }}
            </a-tag>
          </template>
          <template v-if="column.key === 'actions'">
            <a-space>
              <a-button size="small" @click="audit(record.id)">Audit</a-button>
              <a-button size="small" type="primary" @click="optimize(record.id)">Optimize</a-button>
            </a-space>
          </template>
        </template>
      </a-table>
    </a-card>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import api from '@/js/api'
import { message } from 'ant-design-vue'

const posts = ref([])
const loading = ref(false)
const bulkLoading = ref(false)
const selectedRowKeys = ref([])
const total = ref(0)

const columns = [
  { title: 'Title', dataIndex: 'title', key: 'title' },
  { title: 'Type', dataIndex: 'type', key: 'type', width: 100 },
  { title: 'SEO score', dataIndex: 'seoScore', key: 'seoScore', width: 100 },
  { title: 'Actions', key: 'actions', width: 180 },
]

function onSelectChange(keys) {
  selectedRowKeys.value = keys
}

async function loadPosts(page = 1) {
  loading.value = true
  try {
    const { data } = await api.get('/posts', { params: { page } })
    posts.value = data.posts || []
    total.value = data.total || 0
  } catch (e) {
    console.error(e)
  } finally {
    loading.value = false
  }
}

async function audit(id) {
  try {
    await api.post(`/posts/${id}/audit`)
    message.success('Audit completed')
    loadPosts()
  } catch (e) {
    message.error(e.response?.data?.message || 'Audit failed')
  }
}

async function optimize(id) {
  try {
    await api.post(`/posts/${id}/optimize`)
    message.success('Optimization queued')
    loadPosts()
  } catch (e) {
    message.error(e.response?.data?.message || 'Failed')
  }
}

async function bulkOptimize() {
  if (!selectedRowKeys.value.length) return
  bulkLoading.value = true
  try {
    await api.post('/posts/bulk-optimize', { post_ids: selectedRowKeys.value })
    message.success(`${selectedRowKeys.value.length} posts queued for optimization`)
    selectedRowKeys.value = []
    loadPosts()
  } catch (e) {
    message.error(e.response?.data?.message || 'Bulk optimize failed')
  } finally {
    bulkLoading.value = false
  }
}

onMounted(() => loadPosts())
</script>
