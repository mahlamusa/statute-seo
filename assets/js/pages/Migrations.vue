<template>
  <div class="migrations fade-in">

    <!-- Detected SEO Plugins -->
    <div class="card" style="margin-bottom: 24px;">
      <div class="card__head">
        <h2 class="h2">{{ __( 'Detected SEO Plugins', 'statute-seo' ) }}</h2>
        <button class="btn btn--ghost btn--sm" :disabled="detecting" @click="detect({ force: true })">
          <a-spin v-if="detecting" :size="'small'" style="margin-right: 6px;" />
          {{ __( 'Rescan', 'statute-seo' ) }}
        </button>
      </div>

      <a-spin :spinning="detecting">
        <p v-if="activePlugins.length" class="dim migrations__note">
          {{ __( 'Keep the old SEO plugin active until the import finishes. Statute SEO only lists active plugins, and some importers read data the old plugin provides while it runs. Deactivate it afterwards.', 'statute-seo' ) }}
        </p>
        <template v-if="activePlugins.length">
          <div class="audit-list">
            <div v-for="plugin in activePlugins" :key="plugin.key" class="issue">
              <div class="issue__sev" style="background: transparent; border: none; padding: 0;">
                <img
                  v-if="pluginLogo(plugin.key)"
                  :src="pluginLogo(plugin.key)"
                  :alt="plugin.name + ' logo'"
                  class="plugin-logo"
                />
                <div v-else class="plugin-logo plugin-logo--placeholder">
                  {{ plugin.name.charAt(0).toUpperCase() }}
                </div>
              </div>

              <div style="flex: 1; min-width: 0;">
                <div class="issue__title" style="display: flex; align-items: center; gap: 8px;">
                  {{ plugin.name }}
                  <Pill tone="green">{{ __( 'Active', 'statute-seo' ) }}</Pill>
                </div>
                <div class="issue__desc">
                  {{
                    /* translators: %s: comma-separated list of the data this importer brings across */
                    sprintf( __( 'Imports: %s.', 'statute-seo' ), (plugin.imports || []).join( ', ' ) )
                  }}
                </div>
                <div v-if="migrating === plugin.key" class="migration-progress">
                  <Bar :value="migrationProgress" style="margin-bottom: 4px;" />
                  <span class="dim" style="font-size: 12px;">
                    {{
                      /* translators: %d: migration percentage complete */
                      sprintf( __( 'Migrating data… %d%%', 'statute-seo' ), Math.round(migrationProgress) )
                    }}
                  </span>
                </div>
              </div>

              <button
                v-if="migrating !== plugin.key"
                class="btn btn--accent btn--sm"
                @click="confirmMigration(plugin)"
              >
                {{ __( 'Migrate', 'statute-seo' ) }}
              </button>
            </div>
          </div>
        </template>

        <div v-else-if="detectError && !detecting" style="padding: 32px 22px; text-align: center;">
          <div class="dim" style="margin-bottom: 12px;">{{ __( 'Detection failed — could not scan for installed SEO plugins.', 'statute-seo' ) }}</div>
          <button class="btn btn--primary btn--sm" @click="detect">{{ __( 'Retry', 'statute-seo' ) }}</button>
        </div>

        <div v-else-if="!detecting" style="padding: 32px 22px; text-align: center;">
          <p class="dim">{{ __( 'No other SEO plugins were found on this site. If you recently installed one, click Rescan above.', 'statute-seo' ) }}</p>
        </div>
      </a-spin>
    </div>

    <!-- Migration History -->
    <div class="card">
      <div class="card__head">
        <h2 class="h2">{{ __( 'Migration History', 'statute-seo' ) }}</h2>
      </div>

      <template v-if="history.length">
        <div class="audit-list">
          <div v-for="entry in history" :key="entry.date" class="issue">
            <div class="issue__sev" style="background: transparent; border: none; padding: 0;">
              <img
                v-if="pluginLogo(entry.plugin_key)"
                :src="pluginLogo(entry.plugin_key)"
                :alt="pluginDisplayName(entry) + ' logo'"
                class="plugin-logo plugin-logo--small"
              />
              <div v-else class="plugin-logo plugin-logo--small plugin-logo--placeholder">
                {{ pluginDisplayName(entry).charAt(0).toUpperCase() }}
              </div>
            </div>
            <div style="flex: 1;">
              <div class="issue__title">{{ pluginDisplayName(entry) }}</div>
              <div class="issue__desc">{{ historySummary(entry) }}</div>
            </div>
            <span class="dim" style="font-size: 12.5px; white-space: nowrap;">{{ entry.date }}</span>
          </div>
        </div>
      </template>

      <div v-else style="padding: 32px 22px; text-align: center;">
        <p class="dim">{{ __( 'Completed migrations will appear here.', 'statute-seo' ) }}</p>
      </div>
    </div>

    <!-- Confirmation Modal -->
    <a-modal
      v-model:open="confirmVisible"
      :title="__( 'Confirm Migration', 'statute-seo' )"
      :ok-text="__( 'Start Migration', 'statute-seo' )"
      ok-type="primary"
      :confirm-loading="migrating != null"
      @ok="executeMigration"
      @cancel="confirmVisible = false"
    >
      <p>
        {{ __( 'Are you sure you want to migrate data from', 'statute-seo' ) }}
        <strong>{{ confirmPlugin?.name }}</strong>?
      </p>
      <div class="migration-options">
        <a-checkbox v-model:checked="migrateData">
          <strong>{{ __( 'Migrate post and term data', 'statute-seo' ) }}</strong>
          <div class="dim" style="font-size: 12.5px;">
            {{ __( 'Imports the SEO data stored on each post, term and author, plus the redirects and logs this plugin keeps.', 'statute-seo' ) }}
          </div>
        </a-checkbox>
        <a-checkbox v-model:checked="migrateSettings">
          <strong>{{ __( 'Migrate plugin settings', 'statute-seo' ) }}</strong>
          <div class="dim" style="font-size: 12.5px;">
            {{ __( 'Imports the plugin-wide settings that have a Statute SEO equivalent. Enabled modules are not changed.', 'statute-seo' ) }}
          </div>
        </a-checkbox>
      </div>
      <p v-if="confirmPlugin?.imports?.length" class="dim" style="font-size: 13px; margin-top: 12px;">
        {{
          /* translators: %s: comma-separated list of the data this importer brings across */
          sprintf( __( 'This importer brings across: %s.', 'statute-seo' ), confirmPlugin.imports.join( ', ' ) )
        }}
      </p>
      <p class="dim" style="font-size: 13px; margin-top: 12px;">
        {{ __( 'Statute SEO fields that already have values are preserved — only empty fields receive migrated data.', 'statute-seo' ) }}
      </p>
      <p class="dim" style="font-size: 13px;">
        {{ __( 'Keep the old plugin active until the import finishes.', 'statute-seo' ) }}
      </p>
    </a-modal>

  </div>
</template>

<script setup>
import { __, sprintf, _n } from '@wordpress/i18n'
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import api from '@/js/api'
import { message } from 'ant-design-vue'
import {
  SwapOutlined,
  SyncOutlined,
  HistoryOutlined,
  WarningOutlined,
} from '@ant-design/icons-vue'
import Pill from '@/js/components/ui/Pill.vue'
import Icon from '@/js/components/ui/Icon.vue'
import Bar from '@/js/components/ui/Bar.vue'
import { usePluginLogos } from '@/js/composables/usePluginLogos'

const { pluginLogo, pluginDisplayName } = usePluginLogos()

const plugins = ref([])
const history = ref([])
const detecting = ref(false)
const detectError = ref(false)
const migrating = ref(null)
const migrationProgress = ref(0)
const confirmVisible = ref(false)
const confirmPlugin = ref(null)
const migrateData = ref(true)
const migrateSettings = ref(true)
let progressInterval = null

// Only show active plugins (migration only makes sense for active ones).
const activePlugins = computed(() => plugins.value.filter(p => p.active))

function confirmMigration(plugin) {
  confirmPlugin.value = plugin
  migrateData.value = true
  migrateSettings.value = true
  confirmVisible.value = true
}

async function detect({ force = false } = {}) {
  detecting.value = true
  detectError.value = false
  try {
    const { data } = await api.post('/migrations/detect', { force })
    plugins.value = data.plugins || []
  } catch (e) {
    detectError.value = true
    message.error( __( 'Failed to detect plugins', 'statute-seo' ) )
  } finally {
    detecting.value = false
  }
}

function stopProgressAnimation() {
  if (progressInterval) {
    clearInterval(progressInterval)
    progressInterval = null
  }
}

async function executeMigration() {
  const pluginKey = confirmPlugin.value?.key
  if (!pluginKey) return
  if (!migrateData.value && !migrateSettings.value) {
    message.warning( __( 'Select at least one migration option.', 'statute-seo' ) )
    return
  }
  confirmVisible.value = false
  migrating.value = pluginKey
  migrationProgress.value = 0

  stopProgressAnimation()
  progressInterval = setInterval(() => {
    if (migrationProgress.value < 90) {
      migrationProgress.value += Math.random() * 15
    }
  }, 500)

  try {
    await api.post('/migrations/start', {
      plugin_key: pluginKey,
      migrate_data: migrateData.value,
      migrate_settings: migrateSettings.value,
    })
    migrationProgress.value = 100
    message.success( __( 'Migration queued', 'statute-seo' ) )
    loadStatus()
  } catch (e) {
    message.error( e.response?.data?.message || __( 'Migration failed', 'statute-seo' ) )
  } finally {
    stopProgressAnimation()
    setTimeout(() => {
      migrating.value = null
      migrationProgress.value = 0
    }, 1000)
  }
}

function historySummary(entry) {
  const parts = []
  const posts = Number(entry.posts_migrated ?? entry.count ?? 0)
  if (posts > 0) {
    parts.push( sprintf( _n( '%d post', '%d posts', posts, 'statute-seo' ), posts ) )
  }
  const terms = Number(entry.terms_migrated ?? 0)
  if (terms > 0) {
    parts.push( sprintf( _n( '%d term', '%d terms', terms, 'statute-seo' ), terms ) )
  }
  const settings = Number(entry.settings_migrated ?? 0)
  if (settings > 0) {
    parts.push( sprintf( _n( '%d setting', '%d settings', settings, 'statute-seo' ), settings ) )
  }
  const redirects = Number(entry.redirects_migrated ?? 0)
  if (redirects > 0) {
    parts.push( sprintf( _n( '%d redirect', '%d redirects', redirects, 'statute-seo' ), redirects ) )
  }
  const logs404 = Number(entry.logs_404_migrated ?? 0)
  if (logs404 > 0) {
    parts.push( sprintf( _n( '%d 404 log entry', '%d 404 log entries', logs404, 'statute-seo' ), logs404 ) )
  }
  if (parts.length === 0) {
    return __( 'Nothing migrated.', 'statute-seo' )
  }
  return sprintf( __( '%s migrated.', 'statute-seo' ), parts.join(', ') )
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

onBeforeUnmount(() => {
  stopProgressAnimation()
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
  border-radius: var(--radius-sm);
}

.plugin-logo--small {
  width: 28px;
  height: 28px;
}

.plugin-logo--placeholder {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: var(--accent);
  color: #fff;
  font-weight: 600;
  font-size: 18px;
  border-radius: var(--radius-sm);
}

.plugin-logo--small.plugin-logo--placeholder {
  font-size: 13px;
}

.migrations__note {
  margin: 0 22px 12px;
  font-size: 13px;
}

.migration-progress {
  margin-top: 8px;
}

.migration-options {
  display: flex;
  flex-direction: column;
  gap: 12px;
  margin-top: 14px;
  padding: 12px 14px;
  background: var(--surface-2, #f6f7fa);
  border-radius: var(--radius-sm);
}

.migration-options :deep(.ant-checkbox-wrapper) {
  align-items: flex-start;
}

.migration-options :deep(.ant-checkbox-wrapper) > span:last-child {
  display: block;
}
</style>
