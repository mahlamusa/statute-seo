<template>
  <div class="module-cards">
    <!-- Loading skeleton -->
    <div v-if="loading" class="module-cards-grid">
      <div v-for="n in 8" :key="n" class="module-card-skeleton seo-card">
        <div class="skeleton-header">
          <div class="seo-skeleton-shimmer skeleton-icon"></div>
          <div class="seo-skeleton-shimmer skeleton-title"></div>
        </div>
        <div class="seo-skeleton-shimmer skeleton-desc"></div>
        <div class="seo-skeleton-shimmer skeleton-desc skeleton-desc--short"></div>
        <div class="skeleton-footer">
          <div class="seo-skeleton-shimmer skeleton-btn"></div>
          <div class="seo-skeleton-shimmer skeleton-toggle"></div>
        </div>
      </div>
    </div>

    <!-- Empty state -->
    <div v-else-if="!modules.length" class="seo-empty-state">
      <div class="seo-empty-state-icon">
        <AppstoreOutlined />
      </div>
      <div class="seo-empty-state-title">No Modules Available</div>
      <p class="seo-empty-state-text">No modules were found. Please check your plugin configuration.</p>
    </div>

    <!-- Grouped sections: built-in first, integrations last -->
    <template v-else>
      <section
        v-for="section in visibleSections"
        :key="section.key"
        class="module-section"
      >
        <header class="module-section__header">
          <h3 class="module-section__title">{{ section.title }}</h3>
          <p class="module-section__desc">{{ section.description }}</p>
        </header>
        <div class="module-cards-grid">
          <div
            v-for="mod in section.items"
            :key="mod.slug"
            class="module-card seo-card"
            :class="{ 'module-card--unavailable': !depsMetFor(mod) }"
          >
            <div class="module-card__header">
              <div
                class="module-card__icon"
                :style="{ backgroundColor: iconBg(mod.slug) }"
              >
                <component
                  :is="iconComponent(mod.slug)"
                  :style="{ color: iconColor(mod.slug) }"
                />
              </div>
              <div class="module-card__title-wrap">
                <span class="module-card__title">{{ mod.title }}</span>
                <span class="module-card__badge" :class="mod.is_pro ? 'module-card__badge--pro' : 'module-card__badge--free'">
                  {{ mod.is_pro ? 'PRO' : 'Free' }}
                </span>
              </div>
            </div>

            <p class="module-card__desc">{{ mod.description }}</p>

            <div v-if="!depsMetFor(mod)" class="module-card__requires">
              <WarningOutlined class="module-card__requires-icon" />
              <span>Requires {{ (mod.missing_requires || []).join(', ') }} to be installed and active.</span>
            </div>

            <div class="module-card__footer">
              <a
                v-if="mod.enabled && mod.has_settings && mod.settings_url"
                :href="mod.settings_url"
                class="module-card__settings-link"
              >
                <SettingOutlined /> Settings
              </a>
              <span v-else></span>
              <a-tooltip
                :title="depsMetFor(mod) ? '' : 'Install and activate ' + (mod.missing_requires || []).join(', ') + ' first.'"
                placement="topRight"
              >
                <a-switch
                  :checked="mod.enabled"
                  :loading="toggling[mod.slug]"
                  :disabled="!depsMetFor(mod)"
                  size="default"
                  @change="(checked) => toggleModule(mod.slug, checked)"
                />
              </a-tooltip>
            </div>
          </div>
        </div>
      </section>
    </template>
  </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import {
  ExperimentOutlined,
  WarningOutlined,
  AppstoreOutlined,
  ThunderboltOutlined,
  BarChartOutlined,
  MessageOutlined,
  TeamOutlined,
  FileImageOutlined,
  RocketOutlined,
  LinkOutlined,
  EnvironmentOutlined,
  SwapOutlined,
  StarOutlined,
  SafetyOutlined,
  SearchOutlined,
  GlobalOutlined,
  ShoppingCartOutlined,
  PlayCircleOutlined,
  SettingOutlined,
} from '@ant-design/icons-vue'
import api from '@/js/api'
import { message } from 'ant-design-vue'

const modules = ref([])
const loading = ref(true)
const toggling = reactive({})

const iconMap = {
  'content-ai': ExperimentOutlined,
  '404-monitor': WarningOutlined,
  'acf': AppstoreOutlined,
  'amp': ThunderboltOutlined,
  'analytics': BarChartOutlined,
  'bbpress': MessageOutlined,
  'buddypress': TeamOutlined,
  'image-seo': FileImageOutlined,
  'instant-indexing': RocketOutlined,
  'link-counter': LinkOutlined,
  'local-seo': EnvironmentOutlined,
  'redirections': SwapOutlined,
  'rich-snippet': StarOutlined,
  'role-manager': SafetyOutlined,
  'seo-analysis': SearchOutlined,
  'sitemap': GlobalOutlined,
  'woocommerce': ShoppingCartOutlined,
  'web-stories': PlayCircleOutlined,
}

const colorMap = {
  'content-ai': '#6366f1',
  '404-monitor': '#f59e0b',
  'acf': '#10b981',
  'amp': '#3b82f6',
  'analytics': '#8b5cf6',
  'bbpress': '#06b6d4',
  'buddypress': '#ec4899',
  'image-seo': '#f97316',
  'instant-indexing': '#ef4444',
  'link-counter': '#2271b1',
  'local-seo': '#14b8a6',
  'redirections': '#6366f1',
  'rich-snippet': '#eab308',
  'role-manager': '#64748b',
  'seo-analysis': '#0ea5e9',
  'sitemap': '#22c55e',
  'woocommerce': '#7c3aed',
  'web-stories': '#e11d48',
}

function iconComponent(slug) {
  return iconMap[slug] || AppstoreOutlined
}

function depsMetFor(mod) {
  return Boolean(mod.dependencies_met)
}

const visibleSections = computed(() => {
  const builtIn = []
  const integrations = []
  for (const mod of modules.value) {
    if (mod.is_integration) {
      integrations.push(mod)
    } else {
      builtIn.push(mod)
    }
  }
  const byTitle = (a, b) => String(a.title).localeCompare(String(b.title))
  builtIn.sort(byTitle)
  integrations.sort(byTitle)
  const out = []
  if (builtIn.length) {
    out.push({
      key: 'built-in',
      title: 'Built-in Modules',
      description: 'Core SEO Maestro features that work out of the box.',
      items: builtIn,
    })
  }
  if (integrations.length) {
    out.push({
      key: 'integrations',
      title: 'Integrations',
      description: 'Bridges to third-party plugins. Auto-disabled when the underlying plugin is not active.',
      items: integrations,
    })
  }
  return out
})

function iconColor(slug) {
  return colorMap[slug] || '#6366f1'
}

function iconBg(slug) {
  const color = colorMap[slug] || '#6366f1'
  return color + '18'
}

async function toggleModule(slug, enabled) {
  toggling[slug] = true
  const previous = modules.value.find(m => m.slug === slug)
  const affectsMenu = previous?.affects_menu === true
  if (previous) previous.enabled = enabled

  try {
    const { data } = await api.post('/modules/toggle', { module: slug, enabled })
    if (data.modules) {
      modules.value = data.modules
    }
    if (affectsMenu) {
      // Modules that contribute to the WP admin sidebar (Role Manager,
      // Site Auditor) only render their submenu on a fresh request, so
      // the browser must reload for the change to be visible there.
      window.location.reload()
    }
  } catch (e) {
    if (previous) previous.enabled = !enabled
    message.error(e.response?.data?.message || 'Failed to toggle module')
  } finally {
    toggling[slug] = false
  }
}

onMounted(async () => {
  loading.value = true
  try {
    const { data } = await api.get('/modules')
    modules.value = data.modules || data || []
  } catch (e) {
    console.error(e)
    message.error('Failed to load modules')
  } finally {
    loading.value = false
  }
})
</script>

<style scoped>
.module-section + .module-section {
  margin-top: var(--seo-space-7, 32px);
}

.module-section__header {
  margin-bottom: var(--seo-space-4);
}

.module-section__title {
  margin: 0 0 var(--seo-space-1);
  font-size: var(--seo-font-size-lg);
  font-weight: var(--seo-font-weight-semibold);
  color: var(--seo-gray-800);
}

.module-section__desc {
  margin: 0;
  font-size: var(--seo-font-size-sm);
  color: var(--seo-gray-500);
}

.module-cards-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: var(--seo-space-5);
}

/* --- Card base --- */
.module-card {
  display: flex;
  flex-direction: column;
  padding: var(--seo-space-5);
  transition: box-shadow var(--seo-transition-normal);
}

.module-card:hover {
  box-shadow: var(--seo-shadow-md);
}

.module-card--unavailable {
  opacity: 0.7;
}

.module-card--unavailable:hover {
  box-shadow: var(--seo-shadow-sm);
}

.module-card__requires {
  display: flex;
  align-items: flex-start;
  gap: var(--seo-space-2);
  padding: var(--seo-space-2) var(--seo-space-3);
  margin: 0 0 var(--seo-space-3);
  background: oklch(97% 0.020 70);
  border: 1px solid oklch(90% 0.040 70);
  border-radius: var(--seo-radius-md);
  font-size: var(--seo-font-size-xs);
  color: var(--seo-gray-700);
}

.module-card__requires-icon {
  color: var(--seo-warning);
  flex-shrink: 0;
  margin-top: 2px;
}

/* --- Header row --- */
.module-card__header {
  display: flex;
  align-items: center;
  gap: var(--seo-space-3);
  margin-bottom: var(--seo-space-3);
}

.module-card__icon {
  width: 40px;
  height: 40px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 18px;
  flex-shrink: 0;
}

.module-card__title-wrap {
  display: flex;
  align-items: center;
  gap: var(--seo-space-2);
  flex-wrap: wrap;
  min-width: 0;
}

.module-card__title {
  font-weight: var(--seo-font-weight-semibold);
  font-size: var(--seo-font-size-md);
  color: var(--seo-gray-800);
}

/* --- Badge --- */
.module-card__badge {
  display: inline-block;
  padding: 1px 8px;
  border-radius: 10px;
  font-size: var(--seo-font-size-xs);
  font-weight: var(--seo-font-weight-semibold);
  line-height: 18px;
  white-space: nowrap;
}

.module-card__badge--free {
  background: #dbeafe;
  color: #1e40af;
}



.module-card__badge--pro {
  background: #fef3c7;
  color: #92400e;
}

/* --- Description --- */
.module-card__desc {
  flex: 1;
  font-size: var(--seo-font-size-base);
  line-height: var(--seo-line-height-relaxed);
  color: var(--seo-gray-500);
  margin: 0 0 var(--seo-space-4);
}

/* --- Footer --- */
.module-card__footer {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-top: auto;
}

.module-card__settings-link {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  font-size: var(--seo-font-size-base);
  color: var(--seo-primary);
  text-decoration: none;
  font-weight: var(--seo-font-weight-medium);
}

.module-card__settings-link:hover {
  color: var(--seo-primary-hover);
}

/* --- Skeleton --- */
.module-card-skeleton {
  padding: var(--seo-space-5);
}

.skeleton-header {
  display: flex;
  align-items: center;
  gap: var(--seo-space-3);
  margin-bottom: var(--seo-space-4);
}

.skeleton-icon {
  width: 40px;
  height: 40px;
  border-radius: 50%;
  flex-shrink: 0;
}

.skeleton-title {
  width: 120px;
  height: 16px;
}

.skeleton-desc {
  width: 100%;
  height: 12px;
  margin-bottom: var(--seo-space-2);
}

.skeleton-desc--short {
  width: 65%;
}

.skeleton-footer {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-top: var(--seo-space-4);
}

.skeleton-btn {
  width: 70px;
  height: 14px;
}

.skeleton-toggle {
  width: 44px;
  height: 22px;
  border-radius: 11px;
}

/* --- Responsive --- */
@media (max-width: 782px) {
  .module-cards-grid {
    grid-template-columns: repeat(2, 1fr);
  }
}

@media (max-width: 480px) {
  .module-cards-grid {
    grid-template-columns: 1fr;
  }
}

@media (prefers-reduced-motion: reduce) {
  .module-card {
    transition: none;
  }
}
</style>
