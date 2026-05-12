<template>
  <div class="migrations">
    <!-- Detection -->
    <div class="seo-card seo-mb-6">
      <div class="seo-card-header seo-flex-between">
        <span>Detected SEO Plugins</span>
        <a-button size="small" :loading="detecting" @click="detect">
          <template #icon><SyncOutlined /></template>
          Rescan
        </a-button>
      </div>
      <div class="seo-card-body">
        <a-spin :spinning="detecting">
          <template v-if="activePlugins.length">
            <a-list
              :data-source="activePlugins"
              item-layout="horizontal"
              :bordered="false"
            >
              <template #renderItem="{ item: plugin }">
                <a-list-item>
                  <a-list-item-meta>
                    <template #avatar>
                      <img
                        v-if="pluginLogo(plugin.key)"
                        :src="pluginLogo(plugin.key)"
                        :alt="plugin.name + ' logo'"
                        class="plugin-logo"
                      />
                      <div v-else class="plugin-logo plugin-logo--placeholder" :aria-label="plugin.name + ' logo'">
                        {{ plugin.name.charAt(0).toUpperCase() }}
                      </div>
                    </template>
                    <template #title>
                      <span class="plugin-name seo-font-medium">{{ plugin.name }}</span>
                      <a-tag color="green" class="plugin-status-tag">Active</a-tag>
                    </template>
                    <template #description>
                      <span class="seo-text-sm seo-text-muted">
                        Import SEO metadata (titles, descriptions, keywords, redirects) into SEO Maestro.
                      </span>
                    </template>
                  </a-list-item-meta>
                  <template #actions>
                    <a-button
                      type="primary"
                      :loading="migrating === plugin.key"
                      @click="confirmMigration(plugin)"
                    >
                      Migrate
                    </a-button>
                  </template>
                  <!-- Progress bar during migration -->
                  <div v-if="migrating === plugin.key" class="migration-progress seo-mt-2">
                    <a-progress
                      :percent="migrationProgress"
                      :status="migrationProgress < 100 ? 'active' : 'success'"
                      :stroke-color="'var(--seo-primary)'"
                      size="small"
                      aria-label="Migration progress"
                    />
                    <span class="seo-text-xs seo-text-muted">Migrating data...</span>
                  </div>
                </a-list-item>
              </template>
            </a-list>
          </template>
          <div v-else-if="detectError && !detecting" class="seo-error-state">
            <div class="seo-error-state-icon"><WarningOutlined /></div>
            <div class="seo-error-state-title">Detection failed</div>
            <div class="seo-error-state-text">Could not scan for installed SEO plugins.</div>
            <a-button type="primary" @click="detect">Retry</a-button>
          </div>
          <div v-else-if="!detecting" class="seo-empty-state">
            <div class="seo-empty-state-icon">
              <SwapOutlined />
            </div>
            <div class="seo-empty-state-title">No SEO plugins detected</div>
            <div class="seo-empty-state-text">
              No other SEO plugins were found on this site. If you recently installed one, click Rescan above.
            </div>
          </div>
        </a-spin>
      </div>
    </div>

    <!-- Migration History -->
    <div class="seo-card">
      <div class="seo-card-header">Migration History</div>
      <div class="seo-card-body">
        <template v-if="history.length">
          <a-timeline>
            <a-timeline-item
              v-for="entry in history"
              :key="entry.date"
              :color="'green'"
            >
              <div class="seo-font-medium">{{ entry.plugin_key }}</div>
              <div class="seo-text-sm seo-text-muted">{{ entry.date }}</div>
              <div class="seo-text-sm">{{ entry.count }} posts migrated</div>
            </a-timeline-item>
          </a-timeline>
        </template>
        <div v-else class="seo-empty-state">
          <div class="seo-empty-state-icon">
            <HistoryOutlined />
          </div>
          <div class="seo-empty-state-title">No migration history</div>
          <div class="seo-empty-state-text">Completed migrations will appear here.</div>
        </div>
      </div>
    </div>

    <!-- Confirmation Modal -->
    <a-modal
      v-model:open="confirmVisible"
      title="Confirm Migration"
      ok-text="Start Migration"
      ok-type="primary"
      :confirm-loading="migrating != null"
      @ok="executeMigration"
      @cancel="confirmVisible = false"
    >
      <p>
        Are you sure you want to migrate data from
        <strong>{{ confirmPlugin?.name }}</strong>?
      </p>
      <p class="seo-text-sm seo-text-muted">
        This will import SEO metadata into SEO Maestro. Existing SEO Maestro data for affected posts will be overwritten.
      </p>
    </a-modal>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import api from '@/js/api'
import { message } from 'ant-design-vue'
import {
  SwapOutlined,
  SyncOutlined,
  HistoryOutlined,
  WarningOutlined,
} from '@ant-design/icons-vue'

const plugins = ref([])
const history = ref([])
const detecting = ref(false)
const detectError = ref(false)
const migrating = ref(null)
const migrationProgress = ref(0)
const confirmVisible = ref(false)
const confirmPlugin = ref(null)

// Only show active plugins (migration only makes sense for active ones).
const activePlugins = computed(() => plugins.value.filter(p => p.active))

const pluginsUrl = (window.seoMaestroConfig?.pluginsUrl || '/wp-content/plugins/')

// Falls back to a generated initial-letter avatar (see template) for sources
// without a stable static logo path.
const logoMap = {
  rankmath: pluginsUrl + 'seo-by-rank-math/assets/admin/img/logo.svg',
  yoast: pluginsUrl + 'wordpress-seo/packages/yoast-seo-integration/assets/logo.svg',
  aio: pluginsUrl + 'all-in-one-seo-pack/app/Common/Assets/images/aioseo-logo.svg',
}

function pluginLogo(key) {
  return logoMap[key] || ''
}

async function detect() {
  detecting.value = true
  detectError.value = false
  try {
    const { data } = await api.post('/migrations/detect')
    plugins.value = data.plugins || []
  } catch (e) {
    detectError.value = true
    message.error('Failed to detect plugins')
  } finally {
    detecting.value = false
  }
}

function confirmMigration(plugin) {
  confirmPlugin.value = plugin
  confirmVisible.value = true
}

async function executeMigration() {
  const pluginKey = confirmPlugin.value?.key
  if (!pluginKey) return
  confirmVisible.value = false
  migrating.value = pluginKey
  migrationProgress.value = 0

  // Simulate progress animation
  const progressInterval = setInterval(() => {
    if (migrationProgress.value < 90) {
      migrationProgress.value += Math.random() * 15
    }
  }, 500)

  try {
    await api.post('/migrations/start', { plugin_key: pluginKey })
    migrationProgress.value = 100
    message.success('Migration completed')
    loadStatus()
  } catch (e) {
    message.error(e.response?.data?.message || 'Migration failed')
  } finally {
    clearInterval(progressInterval)
    setTimeout(() => {
      migrating.value = null
      migrationProgress.value = 0
    }, 1000)
  }
}

async function loadStatus() {
  try {
    const { data } = await api.get('/migrations/status')
    history.value = [...(data.history || [])].reverse()
  } catch (e) {
    console.error(e)
  }
}

onMounted(() => {
  detect()
  loadStatus()
})
</script>

<style scoped>
.migrations {
  padding: 0;
}

.plugin-logo {
  width: 40px;
  height: 40px;
  object-fit: contain;
  border-radius: var(--seo-radius-md);
}

.plugin-logo--placeholder {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: var(--seo-primary, #2271b1);
  color: #fff;
  font-weight: var(--seo-font-weight-semibold);
  font-size: 18px;
}

.plugin-name {
  margin: 0;
  font-size: inherit;
}

.plugin-status-tag {
  margin-left: var(--seo-space-2);
  font-size: 18px;
  flex-shrink: 0;
}

.migration-progress {
  padding: var(--seo-space-2) var(--seo-space-5) var(--seo-space-4);
  display: flex;
  flex-direction: column;
  gap: var(--seo-space-1);
}
</style>
