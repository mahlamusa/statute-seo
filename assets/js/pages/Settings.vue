<template>
  <div class="settings-page">
    <!-- Unsaved changes banner -->
    <transition name="slide-down">
      <div v-if="isDirty" class="unsaved-banner">
        <span>You have unsaved changes</span>
        <div class="unsaved-banner-actions">
          <a-button size="small" @click="discardChanges">Discard</a-button>
          <a-button size="small" type="primary" :loading="saving" @click="save">Save Changes</a-button>
        </div>
      </div>
    </transition>

    <a-skeleton :loading="loading" active :paragraph="{ rows: 12 }">
      <div class="seo-settings-layout">
        <!-- Sidebar (desktop) -->
        <aside class="seo-settings-sidebar settings-sidebar-desktop">
          <a-collapse
            v-model:activeKey="openPanels"
            :accordion="true"
            :bordered="false"
            class="seo-sidebar-collapse"
          >
            <a-collapse-panel
              v-for="group in GROUPS"
              :key="group.key"
              class="seo-sidebar-group"
            >
              <template #header>
                <span class="seo-sidebar-group-title">{{ group.label }}</span>
                <a-badge
                  :count="group.sections.filter(s => schema[s]).length"
                  :number-style="{ backgroundColor: 'var(--seo-gray-200)', color: 'var(--seo-gray-600)', boxShadow: 'none', fontSize: '11px' }"
                  class="seo-sidebar-group-badge"
                />
              </template>
              <ul class="seo-sidebar-section-list">
                <li
                  v-for="sectionId in group.sections.filter(s => schema[s])"
                  :key="sectionId"
                  class="seo-sidebar-section-item"
                  :class="{ 'seo-sidebar-section-item--active': activeGroup === sectionId }"
                  @click="selectSection(sectionId)"
                >
                  {{ schema[sectionId]?.label }}
                </li>
              </ul>
            </a-collapse-panel>
          </a-collapse>
        </aside>

        <!-- Tabs (mobile) -->
        <div class="settings-tabs-mobile">
          <a-tabs
            v-model:activeKey="mobileActiveKey"
            type="card"
            size="small"
            @change="onTabChange"
          >
            <a-tab-pane
              v-for="(section, groupId) in schema"
              :key="groupId"
              :tab="section.label"
            />
          </a-tabs>
        </div>

        <main class="seo-settings-content">
          <!-- Module cards view -->
          <template v-if="activeGroup === 'modules'">
            <ModuleCards />
          </template>

          <template v-else-if="activeGroup && schema[activeGroup]">
            <a-card :title="schema[activeGroup].label" class="settings-card" :class="{ 'settings-card--saved': saveSuccess }">
              <template v-if="schema[activeGroup].description">
                <p class="section-description">{{ schema[activeGroup].description }}</p>
              </template>
              <a-form
                :label-col="{ xs: { span: 24 }, sm: { span: 6 } }"
                :wrapper-col="{ xs: { span: 24 }, sm: { span: 14 } }"
                @submit.prevent="save"
              >
                <a-form-item
                  v-for="(field, fieldKey) in schema[activeGroup].fields"
                  :key="fieldKey"
                  :label="field.label"
                  :help="fieldErrors[activeGroup + '.' + fieldKey] || field.help || undefined"
                  :validate-status="fieldErrors[activeGroup + '.' + fieldKey] ? 'error' : ''"
                  :id="'field-' + activeGroup + '-' + fieldKey"
                >
                  <!-- Password with strength indicator -->
                  <template v-if="field.type === 'password'">
                    <a-input-password
                      v-model:value="values[activeGroup][fieldKey]"
                      :placeholder="field.placeholder || ''"
                      :aria-invalid="!!fieldErrors[activeGroup + '.' + fieldKey]"
                      :aria-describedby="field.help ? 'field-' + activeGroup + '-' + fieldKey + '-help' : undefined"
                      @change="onFieldChange(activeGroup, fieldKey, field)"
                    />
                    <div
                      v-if="values[activeGroup][fieldKey]"
                      class="password-strength"
                    >
                      <div class="password-strength-bar">
                        <div
                          class="password-strength-fill"
                          :class="passwordStrength(values[activeGroup][fieldKey]).bgClass"
                          :style="{ width: passwordStrength(values[activeGroup][fieldKey]).width }"
                        ></div>
                      </div>
                      <span class="password-strength-label" :class="passwordStrength(values[activeGroup][fieldKey]).textClass">
                        {{ passwordStrength(values[activeGroup][fieldKey]).label }}
                      </span>
                    </div>
                  </template>

                  <!-- Select -->
                  <a-select
                    v-else-if="field.type === 'select'"
                    v-model:value="values[activeGroup][fieldKey]"
                    :options="field.options || []"
                    :placeholder="field.placeholder"
                    class="seo-select-full-width"
                    @change="onFieldChange(activeGroup, fieldKey, field)"
                  />

                  <!-- Multiselect with tag mode -->
                  <a-select
                    v-else-if="field.type === 'multiselect'"
                    v-model:value="values[activeGroup][fieldKey]"
                    mode="multiple"
                    :options="field.options || []"
                    :placeholder="field.placeholder"
                    :max-tag-count="3"
                    :max-tag-text-length="16"
                    class="seo-select-full-width"
                    @change="onFieldChange(activeGroup, fieldKey, field)"
                  />

                  <!-- Boolean toggle -->
                  <a-switch
                    v-else-if="field.type === 'boolean'"
                    v-model:checked="values[activeGroup][fieldKey]"
                    @change="onFieldChange(activeGroup, fieldKey, field)"
                  />

                  <!-- Text input -->
                  <a-input
                    v-else
                    v-model:value="values[activeGroup][fieldKey]"
                    :placeholder="field.placeholder"
                    :aria-invalid="!!fieldErrors[activeGroup + '.' + fieldKey]"
                    :aria-describedby="field.help ? 'field-' + activeGroup + '-' + fieldKey + '-help' : undefined"
                    @change="onFieldChange(activeGroup, fieldKey, field)"
                  />
                </a-form-item>

                <a-form-item :wrapper-col="{ xs: { offset: 0 }, sm: { offset: 6 } }">
                  <a-button type="primary" html-type="submit" :loading="saving">
                    Save Settings
                  </a-button>
                </a-form-item>
              </a-form>
            </a-card>
          </template>
        </main>
      </div>
    </a-skeleton>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted, computed, watch } from 'vue'
import ModuleCards from '@/js/components/ModuleCards.vue'
import api from '@/js/api'
import { message } from 'ant-design-vue'

const GROUPS = [
  {
    key: 'core',
    label: 'Core',
    sections: ['general', 'api', 'modules', 'optimization', 'titles'],
  },
  {
    key: 'output',
    label: 'Output',
    sections: ['sitemap', 'llms_txt', 'image_seo', 'rich_snippet', 'local_seo'],
  },
  {
    key: 'tools',
    label: 'Tools',
    sections: ['404_monitor', 'instant_indexing'],
  },
  {
    key: 'integrations',
    label: 'Integrations',
    sections: ['woocommerce', 'web_stories', 'acf', 'bbpress', 'buddypress'],
  },
]

const SECTION_TO_GROUP = {}
GROUPS.forEach((group) => {
  group.sections.forEach((sectionId) => {
    SECTION_TO_GROUP[sectionId] = group.key
  })
})

const schema = ref({})
const values = reactive({})
const originalValues = ref({})
const loading = ref(true)
const saving = ref(false)
const selectedKeys = ref([])
const mobileActiveKey = ref('')
const fieldErrors = reactive({})
const saveSuccess = ref(false)
const openPanels = ref('core')

const activeGroup = computed(() => selectedKeys.value[0] || null)

const isDirty = computed(() => {
  return JSON.stringify(values) !== JSON.stringify(originalValues.value)
})

function selectSection(sectionId) {
  selectedKeys.value = [sectionId]
  if (typeof window !== 'undefined' && window.history?.replaceState) {
    const newHash = '#' + sectionId
    if (window.location.hash !== newHash) {
      window.history.replaceState(null, '', window.location.pathname + window.location.search + newHash)
    }
  }
}

function onTabChange(key) {
  selectSection(key)
}

watch(selectedKeys, (keys) => {
  const key = keys[0]
  if (key) {
    mobileActiveKey.value = key
    const groupKey = SECTION_TO_GROUP[key]
    if (groupKey) openPanels.value = groupKey
  }
})

function onFieldChange(groupId, fieldKey, field) {
  const errorKey = groupId + '.' + fieldKey
  if (field.required && !values[groupId][fieldKey]) {
    fieldErrors[errorKey] = field.label + ' is required'
  } else {
    delete fieldErrors[errorKey]
  }
}

function passwordStrength(val) {
  if (!val) return { width: '0%', textClass: '', bgClass: '', label: '' }
  const len = val.length
  if (len < 6) return { width: '25%', textClass: 'seo-strength-weak', bgClass: 'seo-strength-weak-bg', label: 'Weak' }
  const hasUpper = /[A-Z]/.test(val)
  const hasLower = /[a-z]/.test(val)
  const hasNum = /[0-9]/.test(val)
  const hasSpecial = /[^A-Za-z0-9]/.test(val)
  const score = [len >= 8, hasUpper, hasLower, hasNum, hasSpecial].filter(Boolean).length
  if (score <= 2) return { width: '40%', textClass: 'seo-strength-fair', bgClass: 'seo-strength-fair-bg', label: 'Fair' }
  if (score <= 3) return { width: '65%', textClass: 'seo-strength-good', bgClass: 'seo-strength-good-bg', label: 'Good' }
  return { width: '100%', textClass: 'seo-strength-strong', bgClass: 'seo-strength-strong-bg', label: 'Strong' }
}

function discardChanges() {
  Object.keys(originalValues.value).forEach((groupId) => {
    values[groupId] = { ...originalValues.value[groupId] }
  })
  Object.keys(fieldErrors).forEach((k) => delete fieldErrors[k])
}

function snapshotValues() {
  const snap = {}
  Object.keys(values).forEach((groupId) => {
    snap[groupId] = { ...values[groupId] }
  })
  originalValues.value = snap
}

onMounted(async () => {
  loading.value = true
  try {
    const { data } = await api.get('/settings')
    schema.value = data.schema || {}
    const raw = data.values || {}
    Object.keys(schema.value).forEach((groupId) => {
      const section = schema.value[groupId]
      const groupValues = raw[groupId] || {}
      values[groupId] = {}
      Object.keys(section.fields || {}).forEach((fieldKey) => {
        values[groupId][fieldKey] = groupValues[fieldKey] ?? section.fields[fieldKey].default
      })
    })
    snapshotValues()

    const initial = resolveInitialSection()
    if (initial) {
      selectedKeys.value = [initial]
      mobileActiveKey.value = initial
    } else {
      const firstGroup = Object.keys(schema.value)[0]
      if (firstGroup && !selectedKeys.value.length) {
        selectedKeys.value = [firstGroup]
        mobileActiveKey.value = firstGroup
      }
    }
  } catch (e) {
    console.error(e)
    message.error('Failed to load settings')
  } finally {
    loading.value = false
  }

  window.addEventListener('hashchange', applyHashSelection)
})

function resolveInitialSection() {
  const hash = (typeof window !== 'undefined' ? window.location.hash : '').replace(/^#/, '')
  if (!hash) return null
  return schema.value && schema.value[hash] ? hash : null
}

function applyHashSelection() {
  const target = resolveInitialSection()
  if (target && target !== selectedKeys.value[0]) {
    selectedKeys.value = [target]
    mobileActiveKey.value = target
  }
}

async function save() {
  saving.value = true
  try {
    const { data } = await api.post('/settings', { settings: values })
    message.success('Settings saved')
    saveSuccess.value = true
    setTimeout(() => { saveSuccess.value = false }, 1500)
    if (data.settings && data.settings.values) {
      Object.keys(data.settings.values).forEach((groupId) => {
        values[groupId] = { ...data.settings.values[groupId] }
      })
    }
    snapshotValues()
  } catch (e) {
    const errors = e.response?.data?.errors
    if (errors && typeof errors === 'object') {
      Object.entries(errors).forEach(([key, msg]) => {
        fieldErrors[key] = Array.isArray(msg) ? msg[0] : msg
      })
    }
    message.error(e.response?.data?.message || 'Failed to save')
  } finally {
    saving.value = false
  }
}
</script>

<style scoped>
.settings-page {
  min-height: 100%;
}

/* Unsaved changes banner */
.unsaved-banner {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: var(--seo-space-3) var(--seo-space-4);
  margin-bottom: var(--seo-space-4);
  background: var(--seo-warning-light);
  border: 1px solid var(--seo-warning);
  border-radius: var(--seo-radius-md);
  font-size: var(--seo-font-size-base);
  font-weight: var(--seo-font-weight-medium);
  color: var(--seo-gray-800);
}

.unsaved-banner-actions {
  display: flex;
  gap: var(--seo-space-2);
}

.slide-down-enter-active,
.slide-down-leave-active {
  transition: opacity 0.25s cubic-bezier(0.16, 1, 0.3, 1),
              transform 0.25s cubic-bezier(0.16, 1, 0.3, 1);
}
.slide-down-enter-from,
.slide-down-leave-to {
  opacity: 0;
  transform: translateY(-8px);
}

@media (prefers-reduced-motion: reduce) {
  .slide-down-enter-active,
  .slide-down-leave-active {
    transition: none;
  }
}

/* Accordion sidebar */
.seo-sidebar-collapse {
  background: transparent;
}

.seo-sidebar-collapse :deep(.ant-collapse-item) {
  border: none;
  border-bottom: 1px solid var(--seo-gray-100);
}

.seo-sidebar-collapse :deep(.ant-collapse-item:last-child) {
  border-bottom: none;
}

.seo-sidebar-collapse :deep(.ant-collapse-header) {
  padding: var(--seo-space-2) var(--seo-space-3);
  display: flex;
  align-items: center;
  gap: var(--seo-space-2);
  font-weight: var(--seo-font-weight-medium);
  color: var(--seo-gray-700);
}

.seo-sidebar-collapse :deep(.ant-collapse-content-box) {
  padding: 0;
}

.seo-sidebar-group-title {
  flex: 1;
}

.seo-sidebar-group-badge {
  margin-left: auto;
  margin-right: var(--seo-space-5);
}

.seo-sidebar-section-list {
  list-style: none;
  margin: 0;
  padding: var(--seo-space-1) 0;
}

.seo-sidebar-section-item {
  padding: var(--seo-space-2) var(--seo-space-5);
  cursor: pointer;
  border-radius: var(--seo-radius-md);
  margin: 1px var(--seo-space-2);
  font-size: var(--seo-font-size-base);
  color: var(--seo-gray-700);
  transition: background-color 0.15s ease, color 0.15s ease;
}

.seo-sidebar-section-item:hover {
  background: var(--seo-gray-50);
  color: var(--seo-gray-900);
}

.seo-sidebar-section-item--active {
  background: var(--seo-primary-light, #e6f4ff);
  color: var(--seo-primary, #1677ff);
  font-weight: var(--seo-font-weight-medium);
}

/* Mobile tabs */
.settings-tabs-mobile {
  display: none;
  margin-bottom: var(--seo-space-4);
}

/* Desktop sidebar */
.settings-sidebar-desktop {
  display: block;
}

.settings-card {
  margin-bottom: 0;
  transition: box-shadow 0.3s ease;
}

.settings-card--saved {
  box-shadow: 0 0 0 2px var(--seo-success);
}

@media (prefers-reduced-motion: reduce) {
  .settings-card {
    transition: none;
  }
}

.section-description {
  color: var(--seo-gray-500);
  margin-bottom: var(--seo-space-6);
  line-height: var(--seo-line-height-relaxed);
}

/* Password strength indicator */
.password-strength {
  display: flex;
  align-items: center;
  gap: var(--seo-space-2);
  margin-top: var(--seo-space-2);
}

.password-strength-bar {
  flex: 1;
  height: 4px;
  background: var(--seo-gray-200);
  border-radius: var(--seo-radius-sm);
  overflow: hidden;
}

.password-strength-fill {
  height: 100%;
  border-radius: var(--seo-radius-sm);
  transition: width var(--seo-transition-normal), background-color var(--seo-transition-normal);
}

.password-strength-label {
  font-size: var(--seo-font-size-xs);
  font-weight: var(--seo-font-weight-medium);
  flex-shrink: 0;
}

@media (prefers-reduced-motion: reduce) {
  .password-strength-fill {
    transition: none;
  }
}

/* Responsive */
@media (max-width: 782px) {
  .unsaved-banner {
    flex-direction: column;
    gap: var(--seo-space-3);
    text-align: center;
  }

  .settings-sidebar-desktop {
    display: none;
  }

  .settings-tabs-mobile {
    display: block;
  }

  .seo-settings-layout {
    flex-direction: column;
  }

  .seo-settings-content {
    padding: 0;
  }
}
</style>
