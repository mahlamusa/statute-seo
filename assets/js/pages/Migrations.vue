<template>
  <div class="migrations fade-in">

    <!-- Detected SEO Plugins -->
    <div class="card" style="margin-bottom: 24px;">
      <div class="card__head">
        <h2 class="h2">{{ __( 'Detected SEO Plugins', 'seo-maestro' ) }}</h2>
        <button class="btn btn--ghost btn--sm" :disabled="detecting" @click="detect">
          <a-spin v-if="detecting" :size="'small'" style="margin-right: 6px;" />
          {{ __( 'Rescan', 'seo-maestro' ) }}
        </button>
      </div>

      <a-spin :spinning="detecting">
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
                  <Pill tone="green">{{ __( 'Active', 'seo-maestro' ) }}</Pill>
                </div>
                <div class="issue__desc">
                  {{ __( 'Import SEO metadata (titles, descriptions, keywords, redirects) into SEO Maestro.', 'seo-maestro' ) }}
                </div>
                <div v-if="migrating === plugin.key" class="migration-progress">
                  <Bar :value="migrationProgress" style="margin-bottom: 4px;" />
                  <span class="dim" style="font-size: 12px;">
                    {{
                      /* translators: %d: migration percentage complete */
                      sprintf( __( 'Migrating data… %d%%', 'seo-maestro' ), Math.round(migrationProgress) )
                    }}
                  </span>
                </div>
              </div>

              <button
                v-if="migrating !== plugin.key"
                class="btn btn--accent btn--sm"
                @click="confirmMigration(plugin)"
              >
                {{ __( 'Migrate', 'seo-maestro' ) }}
              </button>
            </div>
          </div>
        </template>

        <div v-else-if="detectError && !detecting" style="padding: 32px 22px; text-align: center;">
          <div class="dim" style="margin-bottom: 12px;">{{ __( 'Detection failed — could not scan for installed SEO plugins.', 'seo-maestro' ) }}</div>
          <button class="btn btn--primary btn--sm" @click="detect">{{ __( 'Retry', 'seo-maestro' ) }}</button>
        </div>

        <div v-else-if="!detecting" style="padding: 32px 22px; text-align: center;">
          <p class="dim">{{ __( 'No other SEO plugins were found on this site. If you recently installed one, click Rescan above.', 'seo-maestro' ) }}</p>
        </div>
      </a-spin>
    </div>

    <!-- Migration History -->
    <div class="card">
      <div class="card__head">
        <h2 class="h2">{{ __( 'Migration History', 'seo-maestro' ) }}</h2>
      </div>

      <template v-if="history.length">
        <div class="audit-list">
          <div v-for="entry in history" :key="entry.date" class="issue">
            <div class="issue__sev issue__sev--ok">
              <Icon name="check" :size="16" />
            </div>
            <div style="flex: 1;">
              <div class="issue__title">{{ entry.plugin_key }}</div>
              <div class="issue__desc">
                {{
                  /* translators: %d: number of posts migrated */
                  sprintf( _n( '%d post migrated', '%d posts migrated', entry.count, 'seo-maestro' ), entry.count )
                }}
              </div>
            </div>
            <span class="dim" style="font-size: 12.5px; white-space: nowrap;">{{ entry.date }}</span>
          </div>
        </div>
      </template>

      <div v-else style="padding: 32px 22px; text-align: center;">
        <p class="dim">{{ __( 'Completed migrations will appear here.', 'seo-maestro' ) }}</p>
      </div>
    </div>

    <!-- Confirmation Modal -->
    <a-modal
      v-model:open="confirmVisible"
      :title="__( 'Confirm Migration', 'seo-maestro' )"
      :ok-text="__( 'Start Migration', 'seo-maestro' )"
      ok-type="primary"
      :confirm-loading="migrating != null"
      @ok="executeMigration"
      @cancel="confirmVisible = false"
    >
      <p>
        {{ __( 'Are you sure you want to migrate data from', 'seo-maestro' ) }}
        <strong>{{ confirmPlugin?.name }}</strong>?
      </p>
      <p class="dim" style="font-size: 13px;">
        {{ __( 'This will import SEO metadata into SEO Maestro. Existing SEO Maestro data for affected posts will be overwritten.', 'seo-maestro' ) }}
      </p>
    </a-modal>

  </div>
</template>

<script setup>
import { __, sprintf, _n } from '@wordpress/i18n'
import { ref, computed, onMounted } from 'vue'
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
    message.error( __( 'Failed to detect plugins', 'seo-maestro' ) )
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
    message.success( __( 'Migration completed', 'seo-maestro' ) )
    loadStatus()
  } catch (e) {
    message.error( e.response?.data?.message || __( 'Migration failed', 'seo-maestro' ) )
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
  border-radius: var(--radius-sm);
}

.plugin-logo--placeholder {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 40px;
  height: 40px;
  background: var(--accent);
  color: #fff;
  font-weight: 600;
  font-size: 18px;
  border-radius: var(--radius-sm);
}

.migration-progress {
  margin-top: 8px;
}
</style>
