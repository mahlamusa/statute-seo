<template>
  <div class="robots-editor">
    <div class="seo-card">
      <div class="seo-card-header">
        <span class="seo-card-title">Robots.txt Editor</span>
        <p class="seo-card-subtitle">
          Manage your robots.txt file to control what search engines can see on your website.
        </p>
      </div>

      <div class="seo-card-body">
        <a-spin :spinning="loading">
          <a-alert
            v-if="status.physical_file_exists"
            class="seo-mb-4"
            type="warning"
            show-icon
            :message="'A physical robots.txt file exists at the site root.'"
            :description="'To edit robots.txt from here, delete the physical file first. Until then, the editor is read-only and any saved content has no effect.'"
          />

          <a-alert
            v-else-if="!status.is_public"
            class="seo-mb-4"
            type="warning"
            show-icon
            :message="'Search engine visibility is set to Hidden.'"
          >
            <template #description>
              Any changes you make here will not be served until you set the site to Public under
              <a :href="status.reading_settings_url" target="_blank" rel="noopener noreferrer">Settings → Reading</a>.
            </template>
          </a-alert>

          <a-textarea
            v-model:value="draft"
            class="robots-editor__textarea"
            :rows="14"
            :disabled="disabled"
            :placeholder="status.default_content"
            spellcheck="false"
          />

          <p class="robots-editor__footnote">
            Open
            <a :href="status.robots_url" target="_blank" rel="noopener noreferrer">robots.txt</a>
            on your website. To verify the contents, use
            <a href="https://technicalseo.com/tools/robots-txt/" target="_blank" rel="noopener noreferrer">this checker</a>.
          </p>

          <div class="robots-editor__actions">
            <a-button
              :disabled="disabled || !canReset"
              @click="resetToDefault"
            >
              Reset to default
            </a-button>
            <a-button
              type="primary"
              :loading="saving"
              :disabled="disabled || !hasChanges"
              @click="save"
            >
              <template #icon><SaveOutlined /></template>
              {{ saving ? 'Saving…' : 'Save' }}
            </a-button>
          </div>
        </a-spin>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { message } from 'ant-design-vue'
import { SaveOutlined } from '@ant-design/icons-vue'
import api from '@/js/api'

const status = ref({
  content: '',
  default_content: '',
  physical_file_exists: false,
  is_public: true,
  robots_url: '',
  reading_settings_url: '',
})
const draft = ref('')
const loading = ref(false)
const saving = ref(false)

const disabled = computed(() => status.value.physical_file_exists || !status.value.is_public)
const hasChanges = computed(() => draft.value !== status.value.content)
const canReset = computed(() => draft.value !== status.value.default_content)

function applyStatus(payload) {
  status.value = {
    content: payload.content || '',
    default_content: payload.default_content || '',
    physical_file_exists: !!payload.physical_file_exists,
    is_public: !!payload.is_public,
    robots_url: payload.robots_url || '',
    reading_settings_url: payload.reading_settings_url || '',
  }
  draft.value = status.value.content || status.value.default_content
}

async function fetchStatus() {
  loading.value = true
  try {
    const { data } = await api.get('/robots-txt')
    applyStatus(data || {})
  } catch (e) {
    console.error('Failed to load robots.txt status', e)
    message.error('Failed to load robots.txt status')
  } finally {
    loading.value = false
  }
}

async function save() {
  if (!hasChanges.value || disabled.value) return
  saving.value = true
  try {
    const { data } = await api.post('/robots-txt', { content: draft.value })
    applyStatus(data || {})
    message.success('Robots.txt saved')
  } catch (e) {
    const msg = e.response?.data?.message || 'Failed to save robots.txt'
    message.error(msg)
  } finally {
    saving.value = false
  }
}

function resetToDefault() {
  draft.value = status.value.default_content
}

onMounted(fetchStatus)
</script>

<style scoped>
.robots-editor__textarea {
  font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, 'Liberation Mono', monospace;
  font-size: 13px;
  line-height: 1.55;
  background: var(--seo-gray-900, #111827);
  color: var(--seo-gray-100, #f3f4f6);
  border-color: var(--seo-gray-700, #374151);
}

.robots-editor__textarea:hover,
.robots-editor__textarea:focus {
  border-color: var(--seo-primary, #2271b1);
  background: var(--seo-gray-900, #111827);
  color: var(--seo-gray-100, #f3f4f6);
}

.robots-editor__textarea:disabled {
  opacity: 0.7;
  cursor: not-allowed;
}

.robots-editor__footnote {
  margin: var(--seo-space-3) 0 0;
  color: var(--seo-gray-500);
  font-size: var(--seo-font-size-sm);
}

.robots-editor__actions {
  display: flex;
  gap: var(--seo-space-3);
  margin-top: var(--seo-space-4);
}

.seo-card-subtitle {
  margin: var(--seo-space-1) 0 0;
  color: var(--seo-gray-500);
  font-size: var(--seo-font-size-sm);
}
</style>
