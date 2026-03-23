<template>
  <div class="migration-step">
    <h2 class="step-heading">Migration</h2>
    <p class="seo-description seo-mb-6">
      We can detect and import settings from other SEO plugins you may have installed.
    </p>

    <a-spin :spinning="detecting">
      <div v-if="detected && plugins.length > 0" class="plugin-list">
        <div v-for="plugin in plugins" :key="plugin.key" class="plugin-item">
          <div class="seo-flex-center seo-gap-3">
            <div class="plugin-icon-box">
              <AppstoreOutlined />
            </div>
            <div>
              <strong>{{ plugin.name }}</strong>
              <span v-if="plugin.post_count" class="seo-text-sm seo-text-muted" style="margin-left: 8px">
                ({{ plugin.post_count }} posts)
              </span>
            </div>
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
          <span v-else class="migrated-badge seo-flex-center seo-gap-1">
            <CheckCircleOutlined class="migrated-icon" />
            Migrated
          </span>
        </div>
      </div>

      <div v-else-if="detected" class="seo-empty-state">
        <div class="seo-empty-state-icon">
          <InfoCircleOutlined />
        </div>
        <div class="seo-empty-state-title">No SEO plugins detected</div>
        <div class="seo-empty-state-text">You can skip this step and proceed.</div>
      </div>
    </a-spin>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted } from 'vue'
import { message } from 'ant-design-vue'
import { CheckCircleOutlined, InfoCircleOutlined, AppstoreOutlined } from '@ant-design/icons-vue'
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
.step-heading {
  font-size: var(--seo-font-size-xl);
  font-weight: var(--seo-font-weight-semibold);
  color: var(--seo-gray-800);
  margin-bottom: var(--seo-space-2);
}

.plugin-list {
  display: flex;
  flex-direction: column;
  gap: var(--seo-space-3);
}

.plugin-item {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: var(--seo-space-3) var(--seo-space-4);
  border: 1px solid var(--seo-gray-200);
  border-radius: var(--seo-radius-md);
  transition: border-color var(--seo-transition-fast);
}

.plugin-item:hover {
  border-color: var(--seo-gray-300);
}

.plugin-icon-box {
  width: 36px;
  height: 36px;
  border-radius: var(--seo-radius-md);
  background: var(--seo-primary-light);
  color: var(--seo-primary);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 16px;
  flex-shrink: 0;
}

.migrated-badge {
  color: var(--seo-success);
  font-weight: var(--seo-font-weight-medium);
  font-size: var(--seo-font-size-md);
}

.migrated-icon {
  font-size: 18px;
  animation: check-pop 0.3s ease;
}

@keyframes check-pop {
  0% { transform: scale(0); }
  50% { transform: scale(1.3); }
  100% { transform: scale(1); }
}
</style>
