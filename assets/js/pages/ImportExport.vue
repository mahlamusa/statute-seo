<template>
  <div class="import-export fade-in">

    <div class="card import-export__card">
      <div class="card__head">
        <h2 class="h2">{{ __( 'Export Settings', 'statute-seo' ) }}</h2>
        <button
          class="btn btn--ghost btn--sm"
          type="button"
          :disabled="!groups.length"
          @click="toggleAll"
        >
          {{ allSelected ? __( 'Deselect all', 'statute-seo' ) : __( 'Select all', 'statute-seo' ) }}
        </button>
      </div>

      <div class="import-export__body">
        <p class="dim import-export__lead">
          {{ __( 'Pick the setting groups to include. The exported file is plain JSON and can be re-imported on any Statute SEO site.', 'statute-seo' ) }}
        </p>

        <a-spin :spinning="loadingGroups">
          <div v-if="groups.length" class="export-groups">
            <label
              v-for="group in groups"
              :key="group.id"
              class="export-group"
            >
              <input
                type="checkbox"
                :value="group.id"
                v-model="selectedGroups"
              />
              <span>{{ group.label }}</span>
            </label>
          </div>
          <div v-else-if="!loadingGroups" class="dim">
            {{ __( 'No setting groups available.', 'statute-seo' ) }}
          </div>
        </a-spin>
      </div>

      <div class="card__foot import-export__foot">
        <button
          class="btn btn--primary"
          type="button"
          :disabled="!selectedGroups.length || exporting"
          @click="downloadExport"
        >
          <a-spin v-if="exporting" :size="'small'" class="btn__spinner" />
          {{ exporting ? __( 'Preparing…', 'statute-seo' ) : __( 'Download Export', 'statute-seo' ) }}
        </button>
      </div>
    </div>

    <div class="card">
      <div class="card__head">
        <h2 class="h2">{{ __( 'Import Settings', 'statute-seo' ) }}</h2>
      </div>

      <div class="import-export__body">
        <p class="dim import-export__lead">
          {{ __( 'Upload a JSON file that was exported from Statute SEO. Existing settings for the listed groups will be overwritten.', 'statute-seo' ) }}
        </p>

        <div
          class="dropzone"
          :class="{ 'dropzone--active': dragging, 'dropzone--has-file': parsedPayload }"
          @click="fileInput?.click()"
          @dragover.prevent="dragging = true"
          @dragleave.prevent="dragging = false"
          @drop.prevent="onDrop"
        >
          <input
            ref="fileInput"
            type="file"
            accept="application/json,.json"
            class="dropzone__input"
            @change="onFileSelected"
          />

          <template v-if="!parsedPayload">
            <Icon name="plus" :size="24" />
            <div class="dropzone__primary">
              {{ __( 'Drop a JSON file here, or click to browse', 'statute-seo' ) }}
            </div>
            <div class="dropzone__secondary dim">
              {{ __( '.json files only, up to 1 MB', 'statute-seo' ) }}
            </div>
          </template>

          <template v-else>
            <div class="dropzone__primary">{{ fileName }}</div>
            <div class="dropzone__secondary dim">
              {{ /* translators: %d: number of groups in the import file. */
                 sprintf( _n( '%d group ready to import', '%d groups ready to import', parsedGroups.length, 'statute-seo' ), parsedGroups.length )
              }}
            </div>
            <div class="chip-row chip-row--center">
              <span v-for="g in parsedGroups" :key="g" class="pill">{{ groupLabel(g) }}</span>
            </div>
          </template>
        </div>

        <div v-if="parseError" class="error-banner">
          {{ parseError }}
        </div>

        <div v-if="lastResult" class="result-banner">
          <div class="result-banner__title">
            {{ __( 'Import complete.', 'statute-seo' ) }}
          </div>
          <div class="chip-row">
            <span v-for="g in lastResult.imported_groups" :key="g" class="pill pill--green">{{ groupLabel(g) }}</span>
          </div>
          <ul v-if="lastResult.warnings && lastResult.warnings.length" class="result-banner__warnings">
            <li v-for="(w, i) in lastResult.warnings" :key="i">{{ w }}</li>
          </ul>
        </div>
      </div>

      <div class="card__foot import-export__foot import-export__foot--actions">
        <button
          class="btn btn--primary"
          type="button"
          :disabled="!parsedPayload || importing"
          @click="confirmVisible = true"
        >
          <a-spin v-if="importing" :size="'small'" class="btn__spinner" />
          {{ importing ? __( 'Importing…', 'statute-seo' ) : __( 'Import Settings', 'statute-seo' ) }}
        </button>
        <button
          v-if="parsedPayload"
          class="btn btn--ghost"
          type="button"
          :disabled="importing"
          @click="resetFile"
        >
          {{ __( 'Clear', 'statute-seo' ) }}
        </button>
      </div>
    </div>

    <a-modal
      v-model:open="confirmVisible"
      :footer="null"
      :closable="false"
      :mask-closable="!importing"
      width="460px"
      wrap-class-name="statute-seo-app-container import-export__modal-wrap"
    >
      <div class="confirm-modal">
        <div class="confirm-modal__head">
          <h3 class="h2 confirm-modal__title">{{ __( 'Overwrite current settings?', 'statute-seo' ) }}</h3>
          <p class="dim confirm-modal__lead">
            {{ __( 'Values for these groups will be replaced with the imported file. This cannot be undone.', 'statute-seo' ) }}
          </p>
        </div>

        <div class="chip-row confirm-modal__chips">
          <span v-for="g in parsedGroups" :key="g" class="pill pill--accent">{{ groupLabel(g) }}</span>
        </div>

        <div class="confirm-modal__foot">
          <button
            class="btn btn--ghost"
            type="button"
            :disabled="importing"
            @click="confirmVisible = false"
          >
            {{ __( 'Cancel', 'statute-seo' ) }}
          </button>
          <button
            class="btn btn--primary"
            type="button"
            :disabled="importing"
            @click="runImport"
          >
            <a-spin v-if="importing" :size="'small'" class="btn__spinner" />
            {{ importing ? __( 'Overwriting…', 'statute-seo' ) : __( 'Overwrite Settings', 'statute-seo' ) }}
          </button>
        </div>
      </div>
    </a-modal>

  </div>
</template>

<script setup>
import { __, sprintf, _n } from '@wordpress/i18n'
import { ref, computed, onMounted } from 'vue'
import api from '@/js/api'
import { message } from 'ant-design-vue'
import Icon from '@/js/components/ui/Icon.vue'

const MAX_FILE_BYTES = 1024 * 1024

const groups = ref([])
const selectedGroups = ref([])
const loadingGroups = ref(false)
const exporting = ref(false)

const fileInput = ref(null)
const dragging = ref(false)
const fileName = ref('')
const parsedPayload = ref(null)
const parseError = ref('')
const importing = ref(false)
const confirmVisible = ref(false)
const lastResult = ref(null)

const allSelected = computed(
  () => groups.value.length > 0 && selectedGroups.value.length === groups.value.length,
)
// Export group and file key of the custom AI templates.
const AI_TEMPLATES = 'ai_templates'

const parsedGroups = computed(() => {
  if (!parsedPayload.value || !parsedPayload.value.settings) return []
  const keys = Object.keys(parsedPayload.value.settings)
  // Custom AI templates travel next to the settings, as their own group.
  if (Array.isArray(parsedPayload.value[AI_TEMPLATES]) && parsedPayload.value[AI_TEMPLATES].length) keys.push(AI_TEMPLATES)
  return keys
})

function groupLabel(id) {
  const g = groups.value.find((x) => x.id === id)
  if (g) return g.label
  return id === AI_TEMPLATES ? __('AI templates', 'statute-seo') : id
}

async function loadGroups() {
  loadingGroups.value = true
  try {
    const { data } = await api.get('/settings')
    const schema = data?.schema || {}
    groups.value = Object.keys(schema).map((id) => ({
      id,
      label: schema[id]?.label || id,
    }))
    // The custom AI templates are not settings, but export and import with them for users who may manage them.
    if (((window.statuteSeoConfig || {}).currentUser || {}).canManageAiTemplates) {
      groups.value.push({ id: AI_TEMPLATES, label: __('AI templates', 'statute-seo') })
    }
    selectedGroups.value = groups.value.map((g) => g.id)
  } catch (e) {
    message.error(__('Failed to load settings groups.', 'statute-seo'))
  } finally {
    loadingGroups.value = false
  }
}

function toggleAll() {
  if (allSelected.value) {
    selectedGroups.value = []
  } else {
    selectedGroups.value = groups.value.map((g) => g.id)
  }
}

async function downloadExport() {
  if (!selectedGroups.value.length) return
  exporting.value = true
  try {
    const params = {}
    if (selectedGroups.value.length !== groups.value.length) {
      params.groups = selectedGroups.value.join(',')
    }
    const { data } = await api.get('/settings/export', { params })
    const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' })
    const url = URL.createObjectURL(blob)
    const a = document.createElement('a')
    a.href = url
    const stamp = new Date().toISOString().slice(0, 10)
    a.download = `statute-seo-settings-${stamp}.json`
    document.body.appendChild(a)
    a.click()
    document.body.removeChild(a)
    URL.revokeObjectURL(url)
    message.success(__('Export downloaded.', 'statute-seo'))
  } catch (e) {
    message.error(__('Export failed.', 'statute-seo'))
  } finally {
    exporting.value = false
  }
}

function onDrop(event) {
  dragging.value = false
  const file = event.dataTransfer?.files?.[0]
  if (file) processFile(file)
}

function onFileSelected(event) {
  const file = event.target.files?.[0]
  if (file) processFile(file)
  event.target.value = ''
}

function processFile(file) {
  parseError.value = ''
  parsedPayload.value = null
  fileName.value = ''
  lastResult.value = null

  if (!/\.json$/i.test(file.name)) {
    parseError.value = __('Only .json files are accepted.', 'statute-seo')
    return
  }
  if (file.size > MAX_FILE_BYTES) {
    parseError.value = __('File is larger than 1 MB.', 'statute-seo')
    return
  }

  const reader = new FileReader()
  reader.onload = () => {
    try {
      const parsed = JSON.parse(reader.result)
      if (!parsed || parsed.statute_seo_export !== true) {
        parseError.value = __('This file was not exported from Statute SEO.', 'statute-seo')
        return
      }
      if (!parsed.settings || typeof parsed.settings !== 'object') {
        parseError.value = __('Export file is missing a valid settings object.', 'statute-seo')
        return
      }
      fileName.value = file.name
      parsedPayload.value = parsed
    } catch (e) {
      parseError.value = __('The uploaded file is not valid JSON.', 'statute-seo')
    }
  }
  reader.onerror = () => {
    parseError.value = __('Could not read the file.', 'statute-seo')
  }
  reader.readAsText(file)
}

function resetFile() {
  parsedPayload.value = null
  fileName.value = ''
  parseError.value = ''
  lastResult.value = null
}

async function runImport() {
  if (!parsedPayload.value) return
  importing.value = true
  try {
    const { data } = await api.post('/settings/import', parsedPayload.value)
    lastResult.value = data
    confirmVisible.value = false
    if (data.warnings && data.warnings.length) {
      message.warning(__('Settings imported with warnings.', 'statute-seo'))
    } else {
      message.success(__('Settings imported.', 'statute-seo'))
    }
  } catch (e) {
    const msg = e.response?.data?.message || __('Import failed.', 'statute-seo')
    message.error(msg)
  } finally {
    importing.value = false
  }
}

onMounted(loadGroups)
</script>

<style scoped>
.import-export {
  padding: 0;
}

.import-export__card {
  margin-bottom: 24px;
}

.import-export__body {
  padding: 22px;
}

.import-export__lead {
  margin-top: 0;
  margin-bottom: 14px;
}

.import-export__foot {
  border-top: 1px solid var(--line);
  padding: 16px 22px;
}

.import-export__foot--actions {
  display: flex;
  gap: 8px;
}

.btn__spinner {
  margin-right: 6px;
}

.export-groups {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
  gap: 10px 18px;
  margin-top: 4px;
}

.export-group {
  display: flex;
  align-items: center;
  gap: 8px;
  cursor: pointer;
  font-size: 14px;
}

.export-group input[type='checkbox'] {
  margin: 0;
}

.chip-row {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  align-items: center;
}

.chip-row--center {
  justify-content: center;
}

.dropzone {
  border: 2px dashed var(--line);
  border-radius: var(--radius-md, 8px);
  padding: 28px 22px;
  text-align: center;
  cursor: pointer;
  transition: border-color 120ms ease, background 120ms ease;
}

.dropzone:hover,
.dropzone--active {
  border-color: var(--accent);
  background: var(--surface-2, rgba(0, 0, 0, 0.02));
}

.dropzone--has-file {
  border-style: solid;
  cursor: default;
}

.dropzone__input {
  display: none;
}

.dropzone__primary {
  font-weight: 600;
  margin-top: 8px;
}

.dropzone__secondary {
  margin-top: 4px;
  font-size: 13px;
}

.dropzone .chip-row {
  margin-top: 10px;
}

.error-banner {
  margin-top: 12px;
  background: var(--red-soft, #fdecea);
  color: var(--red, #b3261e);
  border-radius: var(--radius-sm, 4px);
  padding: 10px 12px;
  font-size: 13px;
}

.result-banner {
  margin-top: 16px;
  background: var(--surface-2, rgba(0, 0, 0, 0.02));
  border: 1px solid var(--line);
  border-radius: var(--radius-sm, 4px);
  padding: 12px 14px;
}

.result-banner__title {
  font-weight: 600;
  margin-bottom: 8px;
}

.result-banner__warnings {
  list-style: disc;
  margin: 10px 0 0;
  padding-left: 22px;
  font-size: 12.5px;
}

.confirm-modal__head {
  margin-bottom: 14px;
}

.confirm-modal__title {
  margin: 0 0 6px;
}

.confirm-modal__lead {
  margin: 0;
  font-size: 13.5px;
}

.confirm-modal__chips {
  padding: 12px;
  background: var(--surface-2, rgba(0, 0, 0, 0.02));
  border: 1px solid var(--line);
  border-radius: var(--radius-sm, 4px);
  margin-bottom: 18px;
}

.confirm-modal__foot {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
}
</style>
