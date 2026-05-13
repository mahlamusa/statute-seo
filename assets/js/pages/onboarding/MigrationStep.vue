<template>
  <div>
    <div class="eyebrow" style="margin-bottom: 6px;">
      {{ sprintf(
        /* translators: 1: current step number, 2: total steps */
        __( 'Step %1$d of %2$d', 'seo-maestro' ),
        4,
        5,
      ) }}
    </div>
    <h2 class="h2" style="margin-bottom: 8px;">{{ __( 'Import from another SEO plugin?', 'seo-maestro' ) }}</h2>
    <p class="dim" style="margin-bottom: 24px;">
      {{ __( 'If you used Yoast, RankMath, AIOSEO, or SureRank before, we can bring their meta titles, descriptions, and redirects across.', 'seo-maestro' ) }}
    </p>

    <div v-if="loading" class="dim">{{ __( 'Scanning for installed SEO plugins…', 'seo-maestro' ) }}</div>

    <div v-else-if="detectedPlugins.length" class="audit-list">
      <div v-for="plugin in detectedPlugins" :key="plugin.key" class="issue">
        <div class="issue__sev" :style="{ background: 'var(--surface-2)' }">
          <Icon name="plug" :size="16" />
        </div>
        <div style="flex: 1; min-width: 0;">
          <div class="issue__title" style="display: flex; align-items: center; gap: 8px;">
            {{ plugin.name }}
            <Pill :tone="plugin.active ? 'green' : 'neutral'">
              {{ plugin.active ? __( 'Installed and active.', 'seo-maestro' ) : __( 'Installed', 'seo-maestro' ) }}
            </Pill>
          </div>
          <div class="issue__desc">
            {{ plugin.post_count ? sprintf( __( '%d posts detected.', 'seo-maestro' ), plugin.post_count ) : __( 'Detected on this site.', 'seo-maestro' ) }}
          </div>
          <div v-if="migrating === plugin.key && migrated[plugin.key]" class="issue__desc" style="color: var(--green);">
            {{ __( 'Migration complete.', 'seo-maestro' ) }}
          </div>
        </div>
        <button
          class="btn btn--accent btn--sm"
          :disabled="migrating === plugin.key || migrated[plugin.key]"
          @click="startMigration(plugin.key)"
        >
          <span v-if="migrating === plugin.key">{{ __( 'Migrating…', 'seo-maestro' ) }}</span>
          <span v-else-if="migrated[plugin.key]">{{ __( 'Imported', 'seo-maestro' ) }}</span>
          <span v-else>{{ __( 'Import', 'seo-maestro' ) }}</span>
        </button>
      </div>
    </div>

    <div v-else class="dim" style="padding: 24px 0;">
      {{ __( 'No competing SEO plugins detected. You can skip this step.', 'seo-maestro' ) }}
    </div>

    <!-- Progress bar during migration -->
    <div v-if="migrating && progress" style="margin-top: 16px;">
      <Bar :value="progress.percent" />
      <div class="dim" style="margin-top: 6px; font-size: 12.5px;">{{ progress.label }}</div>
    </div>

    <div style="display: flex; gap: 10px; margin-top: 28px;">
      <button class="btn btn--primary" @click="emit('next')">
        {{ __( 'Continue', 'seo-maestro' ) }} <Icon name="arrow-right" :size="12" />
      </button>
      <button class="btn btn--ghost btn--sm" @click="emit('back')">{{ __( 'Back', 'seo-maestro' ) }}</button>
      <button class="btn btn--ghost btn--sm" style="margin-left: auto;" @click="emit('skip')">{{ __( 'Skip for now', 'seo-maestro' ) }}</button>
    </div>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted } from 'vue'
import { __, sprintf } from '@wordpress/i18n'
import { message } from 'ant-design-vue'
import api from '@/js/api'
import Pill from '@/js/components/ui/Pill.vue'
import Bar from '@/js/components/ui/Bar.vue'
import Icon from '@/js/components/ui/Icon.vue'

const emit = defineEmits(['next', 'back', 'skip'])

const loading = ref(true)
const detectedPlugins = ref([])
const migrating = ref(null)
const migrated = reactive({})
const progress = ref(null)

onMounted(async () => {
  try {
    const { data } = await api.post('/migrations/detect')
    detectedPlugins.value = data.plugins || []
  } catch (e) {
    message.error( __( 'Failed to detect SEO plugins', 'seo-maestro' ) )
  } finally {
    loading.value = false
  }
})

async function startMigration(pluginKey) {
  migrating.value = pluginKey
  progress.value = { percent: 0, label: __( 'Starting migration…', 'seo-maestro' ) }

  const progressInterval = setInterval(() => {
    if (progress.value && progress.value.percent < 90) {
      const next = progress.value.percent + Math.random() * 15
      const plugin = detectedPlugins.value.find(p => p.key === pluginKey)
      const total = plugin?.post_count || 0
      const done = total ? Math.round((next / 100) * total) : null
      progress.value = {
        percent: next,
        label: done && total
          ? sprintf( __( 'Migrating %1$d/%2$d posts…', 'seo-maestro' ), done, total )
          : sprintf( __( 'Migrating… %d%%', 'seo-maestro' ), Math.round(next) ),
      }
    }
  }, 500)

  try {
    await api.post('/migrations/start', { plugin_key: pluginKey })
    clearInterval(progressInterval)
    progress.value = { percent: 100, label: __( 'Migration complete.', 'seo-maestro' ) }
    migrated[pluginKey] = true
    message.success( __( 'Migration started successfully', 'seo-maestro' ) )
  } catch (e) {
    clearInterval(progressInterval)
    message.error(e.response?.data?.message || __( 'Migration failed', 'seo-maestro' ) )
  } finally {
    setTimeout(() => {
      migrating.value = null
      progress.value = null
    }, 1200)
  }
}
</script>
