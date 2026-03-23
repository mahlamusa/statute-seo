<template>
  <div class="dashboard">
    <a-row :gutter="24">
      <a-col :xs="24" :md="12" :lg="8">
        <a-card>
          <a-statistic title="Posts optimized" :value="stats.optimized" :value-style="{ color: '#08979c' }">
            <template #prefix><CheckCircleOutlined /></template>
          </a-statistic>
        </a-card>
      </a-col>
      <a-col :xs="24" :md="12" :lg="8">
        <a-card>
          <a-statistic title="Average SEO score" :value="stats.avgScore" suffix="/ 100" />
        </a-card>
      </a-col>
      <a-col :xs="24" :md="12" :lg="8">
        <a-card>
          <a-statistic title="Active jobs" :value="stats.activeJobs" />
        </a-card>
      </a-col>
    </a-row>
    <a-divider />
    <h3>Recent activity</h3>
    <a-table
      :columns="columns"
      :data-source="recentOptimizations"
      :loading="loading"
      :pagination="false"
      row-key="date"
    >
      <template #bodyCell="{ column, record }">
        <template v-if="column.key === 'status'">
          <a-tag :color="record.status === 'success' ? 'green' : 'red'">{{ record.status }}</a-tag>
        </template>
      </template>
    </a-table>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import api from '@/js/api'
import { CheckCircleOutlined } from '@ant-design/icons-vue'

const stats = ref({ optimized: 0, avgScore: 0, activeJobs: 0 })
const recentOptimizations = ref([])
const loading = ref(false)

const columns = [
  { title: 'Post', dataIndex: 'title', key: 'title' },
  { title: 'Action', dataIndex: 'action', key: 'action' },
  { title: 'Status', dataIndex: 'status', key: 'status' },
  { title: 'Date', dataIndex: 'date', key: 'date' },
]

onMounted(async () => {
  loading.value = true
  try {
    const { data } = await api.get('/dashboard/stats')
    stats.value = data.stats || {}
    recentOptimizations.value = data.recent || []
  } catch (e) {
    console.error(e)
  } finally {
    loading.value = false
  }
})
</script>

<style scoped>
.dashboard { padding: 0; }
</style>
