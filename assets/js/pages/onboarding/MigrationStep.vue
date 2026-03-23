<template>
  <div class="migration-step">
    <h2>Migration</h2>
    <p class="step-description">
      We can detect and import settings from other SEO plugins you may have installed.
    </p>

    <a-spin :spinning="detecting">
      <div v-if="detected && plugins.length > 0" class="plugin-list">
        <div v-for="plugin in plugins" :key="plugin.key" class="plugin-item">
          <div class="plugin-info">
            <strong>{{ plugin.name }}</strong>
            <span v-if="plugin.post_count" class="post-count">
              ({{ plugin.post_count }} posts)
            </span>
          </div>
          <a-button
            v-if="!migrated[plugin.key]"
            type="primary"
            size="small"
            :loading="migrating[plugin.key]"
            @click="migratePlugin(plugin.key)"
          >
            Migrate
          </a-button>
          <a-tag v-else color="success">
            <CheckCircleOutlined /> Migrated
          </a-tag>
        </div>
      </div>

      <div v-else-if="detected" class="no-plugins">
        <InfoCircleOutlined :style="{ fontSize: '24px', color: '#1890ff' }" />
        <p>No SEO plugins detected. You can skip this step.</p>
      </div>
    </a-spin>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted } from 'vue'
import { message } from 'ant-design-vue'
import { CheckCircleOutlined, InfoCircleOutlined } from '@ant-design/icons-vue'
import api from '@/js/api'

const detecting = ref(true)
const detected = ref(false)
const plugins = ref([])
const migrating = reactive({})
const migrated = reactive({})

onMounted(async () => {
  try {
    const { data } = await api.post('/migrations/detect')
    plugins.value = data.plugins || []
  } catch (e) {
    message.error('Failed to detect SEO plugins')
  } finally {
    detecting.value = false
    detected.value = true
  }
})

async function migratePlugin(pluginKey) {
  migrating[pluginKey] = true
  try {
    await api.post('/migrations/start', { plugin_key: pluginKey })
    migrated[pluginKey] = true
    message.success('Migration started successfully')
  } catch (e) {
    message.error(e.response?.data?.message || 'Migration failed')
  } finally {
    migrating[pluginKey] = false
  }
}
</script>

<style scoped>
.migration-step h2 {
  font-size: 20px;
  font-weight: 600;
  margin-bottom: 8px;
}

.step-description {
  color: rgba(0, 0, 0, 0.65);
  margin-bottom: 24px;
  line-height: 1.6;
}

.plugin-list {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.plugin-item {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 12px 16px;
  border: 1px solid #f0f0f0;
  border-radius: 4px;
}

.plugin-info {
  display: flex;
  align-items: center;
  gap: 8px;
}

.post-count {
  color: rgba(0, 0, 0, 0.45);
  font-size: 13px;
}

.no-plugins {
  text-align: center;
  padding: 24px;
  color: rgba(0, 0, 0, 0.65);
}

.no-plugins p {
  margin-top: 8px;
}
</style>
