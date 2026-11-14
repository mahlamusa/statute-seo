<template>
  <div>
    <div class="eyebrow" style="margin-bottom: 6px;">
      {{ sprintf(
        /* translators: 1: current step number, 2: total steps */
        __( 'Step %1$d of %2$d', 'statute-seo' ),
        stepNumber,
        stepCount,
      ) }}
    </div>
    <h2 class="h2" style="margin-bottom: 8px;">{{ __( 'Import from another SEO plugin?', 'statute-seo' ) }}</h2>
    <p class="dim" style="margin-bottom: 24px;">
      {{ __( 'If you used Yoast, Rank Math, AIOSEO, SEOPress or SureRank before, we can bring their SEO titles, descriptions and other SEO data across. Keep the old plugin active until the import finishes.', 'statute-seo' ) }}
    </p>

    <div v-if="loading" class="dim">{{ __( 'Scanning for installed SEO plugins…', 'statute-seo' ) }}</div>

    <div v-else-if="detectedPlugins.length" class="audit-list">
      <div v-for="plugin in detectedPlugins" :key="plugin.key" class="issue">
        <div class="issue__sev" style="background: transparent; border: none; padding: 0;">
          <img
            v-if="pluginLogo(plugin.key)"
            :src="pluginLogo(plugin.key)"
            :alt="plugin.name + ' logo'"
            class="onboarding-plugin-logo"
          />
          <div v-else class="onboarding-plugin-logo onboarding-plugin-logo--placeholder">
            {{ plugin.name.charAt(0).toUpperCase() }}
          </div>
        </div>
        <div style="flex: 1; min-width: 0;">
          <div class="issue__title" style="display: flex; align-items: center; gap: 8px;">
            {{ plugin.name }}
            <Pill :tone="plugin.active ? 'green' : 'neutral'">
              {{ plugin.active ? __( 'Installed and active.', 'statute-seo' ) : __( 'Installed', 'statute-seo' ) }}
            </Pill>
          </div>
          <div class="issue__desc">
            {{ plugin.post_count ? sprintf( __( '%d posts detected.', 'statute-seo' ), plugin.post_count ) : __( 'Detected on this site.', 'statute-seo' ) }}
          </div>
          <div v-if="migrating === plugin.key && migrated[plugin.key]" class="issue__desc" style="color: var(--green);">
            {{ __( 'Migration complete.', 'statute-seo' ) }}
          </div>
        </div>
        <button
          class="btn btn--accent btn--sm"
          :disabled="migrating === plugin.key || migrated[plugin.key]"
          @click="startMigration(plugin.key)"
        >
          <span v-if="migrating === plugin.key">{{ __( 'Migrating…', 'statute-seo' ) }}</span>
          <span v-else-if="migrated[plugin.key]">{{ __( 'Imported', 'statute-seo' ) }}</span>
          <span v-else>{{ __( 'Import', 'statute-seo' ) }}</span>
        </button>
      </div>
    </div>

    <div v-else class="dim" style="padding: 24px 0;">
      {{ __( 'No competing SEO plugins detected. You can skip this step.', 'statute-seo' ) }}
    </div>

    <!-- Progress bar during migration -->
    <div v-if="migrating && progress" style="margin-top: 16px;">
      <Bar :value="progress.percent" />
      <div class="dim" style="margin-top: 6px; font-size: 12.5px;">{{ progress.label }}</div>
    </div>

    <div style="display: flex; gap: 10px; margin-top: 28px;">
      <button class="btn btn--primary" @click="emit('next')">
        {{ __( 'Continue', 'statute-seo' ) }} <Icon name="arrow-right" :size="12" />
      </button>
      <button class="btn btn--ghost btn--sm" @click="emit('back')">{{ __( 'Back', 'statute-seo' ) }}</button>
      <button class="btn btn--ghost btn--sm" style="margin-left: auto;" @click="emit('skip')">{{ __( 'Skip for now', 'statute-seo' ) }}</button>
    </div>
  </div>
</template>

<style scoped>
.onboarding-plugin-logo {
  width: 32px;
  height: 32px;
  object-fit: contain;
  border-radius: var(--radius-sm);
}

.onboarding-plugin-logo--placeholder {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: var(--accent);
  color: #fff;
  font-weight: 600;
  font-size: 14px;
}
</style>

<script setup>
import { ref, reactive, onMounted } from 'vue'
import { __, sprintf } from '@wordpress/i18n'
import { message } from 'ant-design-vue'
import api from '@/js/api'
import Pill from '@/js/components/ui/Pill.vue'
import Bar from '@/js/components/ui/Bar.vue'
import Icon from '@/js/components/ui/Icon.vue'
import { usePluginLogos } from '@/js/composables/usePluginLogos'

const { pluginLogo } = usePluginLogos()
defineProps({
  // Position of this step and number of steps, from the wizard.
  stepNumber: { type: Number, required: true },
  stepCount: { type: Number, required: true },
})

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
    message.error( __( 'Failed to detect SEO plugins', 'statute-seo' ) )
  } finally {
    loading.value = false
  }
})

async function startMigration(pluginKey) {
  migrating.value = pluginKey
  progress.value = { percent: 0, label: __( 'Starting migration…', 'statute-seo' ) }

  const progressInterval = setInterval(() => {
    if (progress.value && progress.value.percent < 90) {
      const next = progress.value.percent + Math.random() * 15
      const plugin = detectedPlugins.value.find(p => p.key === pluginKey)
      const total = plugin?.post_count || 0
      const done = total ? Math.round((next / 100) * total) : null
      progress.value = {
        percent: next,
        label: done && total
          ? sprintf( __( 'Migrating %1$d/%2$d posts…', 'statute-seo' ), done, total )
          : sprintf( __( 'Migrating… %d%%', 'statute-seo' ), Math.round(next) ),
      }
    }
  }, 500)

  try {
    await api.post('/migrations/start', { plugin_key: pluginKey })
    clearInterval(progressInterval)
    progress.value = { percent: 100, label: __( 'Migration complete.', 'statute-seo' ) }
    migrated[pluginKey] = true
    message.success( __( 'Migration started successfully', 'statute-seo' ) )
  } catch (e) {
    clearInterval(progressInterval)
    message.error(e.response?.data?.message || __( 'Migration failed', 'statute-seo' ) )
  } finally {
    setTimeout(() => {
      migrating.value = null
      progress.value = null
    }, 1200)
  }
}
</script>
