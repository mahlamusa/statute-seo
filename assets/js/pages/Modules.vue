<script setup>
import { ref, computed, onMounted } from 'vue'
import { __, sprintf, _n } from '@wordpress/i18n'
import AppTopbar from '../components/AppTopbar.vue'
import Icon from '../components/ui/Icon.vue'
import Pill from '../components/ui/Pill.vue'
import DotPill from '../components/ui/DotPill.vue'
import Toggle from '../components/ui/Toggle.vue'
import cx from '../components/ui/cx.js'
import api from '@/js/api'
import { startCloudOAuth } from '@/js/lib/cloudConnect'

// ── State ────────────────────────────────────────────────────────────────────

const modules = ref([])
const migrationPlugins = ref([])
const loading = ref(true)
const error = ref(null)
const toggling = ref({})
const bulkLoading = ref(false)

// ── Derived lists ─────────────────────────────────────────────────────────────

const builtIn = computed(() => modules.value.filter((m) => !m.is_integration))
const integrations = computed(() => modules.value.filter((m) => m.is_integration))
const installedMigrations = computed(() => migrationPlugins.value.filter((p) => p.installed))

const activeBuiltInCount = computed(() => builtIn.value.filter((m) => m.user_enabled).length)

// ── Icon map ──────────────────────────────────────────────────────────────────

const ICON_MAP = {
  '404-monitor': 'warn',
  'instant-indexing': 'bolt',
  'sitemap': 'map',
  'image-seo': 'image',
  'local-seo': 'compass',
  'content-ai': 'wand',
  'rich-snippet': 'code',
  'link-counter': 'link',
  'acf': 'tag',
  'amp': 'spark',
  'web-stories': 'music',
  'role-manager': 'shield',
  'seo-analysis': 'audit',
  'woocommerce': 'plug',
  'llms_txt': 'globe',
  'bbpress': 'log',
  'buddypress': 'home',
}

function iconFor(slug) {
  return ICON_MAP[slug] || 'grid'
}

// ── API calls ─────────────────────────────────────────────────────────────────

async function loadAll() {
  loading.value = true
  error.value = null

  try {
    const [modRes, migRes] = await Promise.allSettled([
      api.get('/modules'),
      api.post('/migrations/detect'),
    ])

    if (modRes.status === 'fulfilled') {
      const d = modRes.value.data
      modules.value = Array.isArray(d) ? d : (d.modules || [])
    } else {
      throw modRes.reason
    }

    if (migRes.status === 'fulfilled') {
      migrationPlugins.value = migRes.value.data?.plugins || []
    }
    // migration detect failing silently is acceptable — just show nothing
  } catch (e) {
    error.value = e.response?.data?.message || e.message || __( 'Failed to load modules.', 'statute-seo' )
  } finally {
    loading.value = false
  }
}

async function toggleModule(slug, next) {
  toggling.value = { ...toggling.value, [slug]: true }

  // Optimistic update — keep both `user_enabled` (user intent) and `enabled`
  // (effective state = user_enabled && dependencies_met) in sync so the toggle
  // and the Active/Off indicator reflect the new state immediately.
  const idx = modules.value.findIndex((m) => m.slug === slug)
  const previous = idx !== -1
    ? { user_enabled: modules.value[idx].user_enabled, enabled: modules.value[idx].enabled }
    : null
  if (idx !== -1) {
    modules.value[idx].user_enabled = next
    modules.value[idx].enabled = next && modules.value[idx].dependencies_met
  }

  try {
    const { data } = await api.post('/modules/toggle', { module: slug, enabled: next })
    if (data.modules) {
      modules.value = Array.isArray(data.modules) ? data.modules : modules.value
    }
  } catch (e) {
    // Revert optimistic update
    if (idx !== -1 && previous) {
      modules.value[idx].user_enabled = previous.user_enabled
      modules.value[idx].enabled = previous.enabled
    }
  } finally {
    const copy = { ...toggling.value }
    delete copy[slug]
    toggling.value = copy
  }
}

async function bulkToggle(enabled) {
  bulkLoading.value = true
  try {
    await Promise.all(
      modules.value.map((m) => {
        if (m.user_enabled === enabled) return Promise.resolve()
        return toggleModule(m.slug, enabled)
      })
    )
  } finally {
    bulkLoading.value = false
  }
}

// ── Migrations URL ─────────────────────────────────────────────────────────────

const config = window.statuteSeoConfig || {}
const adminUrl = config.adminUrl || '/wp-admin/'
const migrationsHref = `${adminUrl}admin.php?page=statute-seo-status-tools&tab=migrations`

// ── Statute Cloud connection state ────────────────────────────────────────────

const cloudConnected = ref(Boolean(config.cloudConnected))
const connecting = ref(null) // slug currently being connected, or null

/**
 * Start the Statute Cloud OAuth flow for a `requires_cloud` module.
 *
 * The cloud callback brings the user back to the module's settings page
 * with `?cloud_connected=1`.
 *
 * @since 1.0.0 Added as part of spec 049 (Content AI Suggestions).
 */
async function onConnect(mod) {
    if (!mod || !mod.slug) return
    connecting.value = mod.slug
    const returnUrl = mod.settings_url
        ? `${adminUrl}${mod.settings_url}`
        : `${adminUrl}admin.php?page=statute-seo-modules`
    try {
        await startCloudOAuth({ return_url: returnUrl })
        // On success the helper redirects, so we never reach here.
    } catch (err) {
        error.value = err.message
        connecting.value = null
    }
}

// ── Lifecycle ─────────────────────────────────────────────────────────────────

onMounted(loadAll)
</script>

<template>

  <AppTopbar :breadcrumb-current="__( 'Modules', 'statute-seo' )" />

  <div class="page fade-in">

      <!-- ── Page header ──────────────────────────────────────────────────── -->
      <div style="margin-bottom: 32px;">
        <div class="kicker">
          <Icon name="grid" :size="14" /> {{ __( 'Module library', 'statute-seo' ) }}
        </div>
        <h1 class="h-display" style="font-size: 44px;">
          {{ __( 'Pick your', 'statute-seo' ) }} <em>{{ __( 'modules.', 'statute-seo' ) }}</em>
        </h1>
        <p class="dim" style="max-width: 580px; margin-top: 12px; font-size: 14.5px;">
          {{ __( 'Each module is a self-contained part of the SEO score. Toggle on what you need; everything else stays disabled.', 'statute-seo' ) }}
        </p>
      </div>

      <!-- ── Loading state ───────────────────────────────────────────────── -->
      <template v-if="loading">
        <div class="dim" style="padding: 24px 0;">{{ __( 'Loading modules…', 'statute-seo' ) }}</div>
      </template>

      <!-- ── Error state ─────────────────────────────────────────────────── -->
      <template v-else-if="error">
        <div style="padding: 24px 0;">
          <p class="dim">{{ error }}</p>
          <button type="button" class="btn btn--ghost btn--sm" style="margin-top: 10px;" @click="loadAll">
            {{ __( 'Retry', 'statute-seo' ) }}
          </button>
        </div>
      </template>

      <!-- ── Content ─────────────────────────────────────────────────────── -->
      <template v-else>

        <!-- Built-in modules -->
        <div>
          <div class="row" style="justify-content: space-between; margin-bottom: 14px;">
            <h2 class="h2">
              {{ __( 'Built-in modules', 'statute-seo' ) }}
              <span class="dim" style="font-weight: 400;">
                &middot; {{ sprintf(
                  /* translators: 1: active count, 2: total count */
                  _n( '%1$d of %2$d active', '%1$d of %2$d active', builtIn.length, 'statute-seo' ),
                  activeBuiltInCount,
                  builtIn.length,
                ) }}
              </span>
            </h2>
            <div class="row" style="gap: 8px;">
              <button
                type="button"
                :class="cx('btn', 'btn--sm')"
                :disabled="bulkLoading"
                @click="bulkToggle(true)"
              >
                <Icon name="check" :size="11" /> {{ __( 'Enable all', 'statute-seo' ) }}
              </button>
              <button
                type="button"
                :class="cx('btn', 'btn--sm')"
                :disabled="bulkLoading"
                @click="bulkToggle(false)"
              >
                <Icon name="x" :size="11" /> {{ __( 'Disable all', 'statute-seo' ) }}
              </button>
            </div>
          </div>

          <div class="grid-3">
            <div
              v-for="mod in builtIn"
              :key="mod.slug"
              :class="cx('module', mod.user_enabled && 'is-on')"
            >
              <!-- Head: icon + toggle -->
              <div class="module__head">
                <div
                  class="module__icon"
                  :style="{
                    background: mod.user_enabled ? 'var(--accent-soft)' : 'var(--surface-2)',
                    color: mod.user_enabled ? 'var(--accent)' : 'var(--ink-3)',
                  }"
                >
                  <Icon :name="iconFor(mod.slug)" :size="18" />
                </div>
                <Toggle
                  :model-value="mod.enabled"
                  :disabled="!mod.dependencies_met || Boolean(toggling[mod.slug])"
                  :aria-label="sprintf( __( 'Toggle %s', 'statute-seo' ), mod.title )"
                  @update:model-value="(v) => toggleModule(mod.slug, v)"
                />
              </div>

              <!-- Name (with inline plan pill) + description -->
              <div>
                <div class="row" style="gap: 8px; align-items: center; flex-wrap: wrap;">
                  <div class="module__name">{{ mod.title }}</div>
                  <Pill :tone="mod.is_featured ? 'accent' : 'green'">
                    {{ mod.is_featured ? __( 'Pro', 'statute-seo' ) : __( 'Free', 'statute-seo' ) }}
                  </Pill>
                  <Pill v-if="!mod.dependencies_met" tone="red">
                    {{ sprintf( __( 'Missing: %s', 'statute-seo' ), mod.missing_requires.join( ', ' ) ) }}
                  </Pill>
                </div>
                <div class="module__desc" style="margin-top: 4px;">{{ mod.description }}</div>
              </div>

              <!-- Foot: Connect / Settings + active state. requires_cloud modules show
                   a Connect button instead of Settings until the site is connected. -->
              <div class="module__foot">
                <button
                  v-if="mod.enabled && mod.requires_cloud && !cloudConnected"
                  type="button"
                  class="btn btn--accent btn--sm"
                  :disabled="connecting === mod.slug"
                  @click="onConnect(mod)"
                >
                  <Icon name="plug" :size="11" />
                  {{ connecting === mod.slug
                    ? __( 'Opening the Statute SEO Hub…', 'statute-seo' )
                    : __( 'Connect to the Statute SEO Hub', 'statute-seo' ) }}
                </button>
                <a
                  v-else-if="mod.enabled && mod.has_settings && mod.settings_url"
                  :href="mod.settings_url"
                  class="btn btn--ghost btn--sm"
                  style="padding: 4px 0;"
                >
                  {{ __( 'Settings', 'statute-seo' ) }} <Icon name="arrow-right" :size="11" />
                </a>
                <span v-else></span>
                <DotPill v-if="mod.enabled" tone="green">{{ __( 'Active', 'statute-seo' ) }}</DotPill>
                <span v-else class="dim" style="font-size: 12.5px;">{{ __( 'Off', 'statute-seo' ) }}</span>
              </div>
            </div>
          </div>
        </div>

        <!-- Divider -->
        <div class="divider" style="margin: 32px 0;" />

        <!-- Integrations section -->
        <div>
          <div style="margin-bottom: 14px;">
            <h2 class="h2">{{ __( 'Integrations', 'statute-seo' ) }}</h2>
            <p class="dim" style="margin-top: 6px; font-size: 13.5px;">
              {{ __( 'Bring in your data from other SEO plugins or compatible frameworks.', 'statute-seo' ) }}
            </p>
          </div>

          <div class="grid-3">
            <!-- Integration modules (togglable) -->
            <div
              v-for="mod in integrations"
              :key="mod.slug"
              :class="cx('module', mod.user_enabled && 'is-on')"
            >
              <div class="module__head">
                <div
                  class="module__icon"
                  :style="{
                    background: mod.user_enabled ? 'var(--gold-soft)' : 'var(--surface-2)',
                    color: mod.user_enabled ? 'var(--gold)' : 'var(--ink-3)',
                  }"
                >
                  <Icon :name="iconFor(mod.slug)" :size="18" />
                </div>
                <Toggle
                  :model-value="mod.enabled"
                  :disabled="!mod.dependencies_met || Boolean(toggling[mod.slug])"
                  :aria-label="sprintf( __( 'Toggle %s', 'statute-seo' ), mod.title )"
                  @update:model-value="(v) => toggleModule(mod.slug, v)"
                />
              </div>

              <div>
                <div class="row" style="gap: 8px; align-items: center; flex-wrap: wrap;">
                  <div class="module__name">{{ mod.title }}</div>
                  <Pill :tone="mod.is_featured ? 'accent' : 'green'">
                    {{ mod.is_featured ? __( 'Pro', 'statute-seo' ) : __( 'Free', 'statute-seo' ) }}
                  </Pill>
                  <Pill v-if="!mod.dependencies_met" tone="red">
                    {{ sprintf( __( 'Missing: %s', 'statute-seo' ), mod.missing_requires.join( ', ' ) ) }}
                  </Pill>
                </div>
                <div class="module__desc" style="margin-top: 4px;">{{ mod.description }}</div>
              </div>

              <div class="module__foot">
                <a
                  v-if="mod.enabled && mod.has_settings && mod.settings_url"
                  :href="mod.settings_url"
                  class="btn btn--ghost btn--sm"
                  style="padding: 4px 0;"
                >
                  {{ __( 'Settings', 'statute-seo' ) }} <Icon name="arrow-right" :size="11" />
                </a>
                <span v-else></span>
                <DotPill v-if="mod.enabled" tone="green">{{ __( 'Active', 'statute-seo' ) }}</DotPill>
                <span v-else class="dim" style="font-size: 12.5px;">{{ __( 'Off', 'statute-seo' ) }}</span>
              </div>
            </div>

            <!-- Migration / import cards (no toggle) -->
            <div
              v-for="plugin in installedMigrations"
              :key="plugin.slug"
              class="module"
            >
              <div class="module__head">
                <div
                  class="module__icon"
                  style="background: var(--surface-2); color: var(--ink-3);"
                >
                  <Icon name="plug" :size="18" />
                </div>
              </div>

              <div>
                <div class="module__name">{{ sprintf( __( 'Import from %s', 'statute-seo' ), plugin.name ) }}</div>
                <div class="module__desc" style="margin-top: 4px;">
                  {{ __( 'Brings titles, meta, and redirects into Statute SEO.', 'statute-seo' ) }}
                </div>
              </div>

              <div class="module__foot">
                <span></span>
                <a
                  :href="migrationsHref"
                  class="btn btn--accent btn--sm"
                >
                  {{ __( 'Import', 'statute-seo' ) }}
                </a>
              </div>
            </div>
          </div>
        </div>

        <!-- Footer tip -->
        <p class="dim" style="margin-top: 40px; font-size: 13px;">
          {{ __( 'Tip: Disabled modules are removed from the menu and stop their background jobs.', 'statute-seo' ) }}
        </p>

    </template>
  </div>
</template>
