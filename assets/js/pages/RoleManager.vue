<template>
  <div class="role-manager">
    <a-spin :spinning="loading">
      <div class="seo-card">
        <div class="seo-card-header seo-flex-between">
          <span>Role Manager</span>
          <a-input
            v-if="!loading && roleSlugs.length"
            v-model:value="search"
            placeholder="Filter roles..."
            allow-clear
            class="seo-filter-input"
          >
            <template #prefix><SearchOutlined /></template>
          </a-input>
        </div>
        <div class="seo-card-body">
          <p class="seo-description seo-mb-4">
            Control which roles have access to which SEO Maestro areas. Administrators always have Role Manager access.
          </p>
          <template v-if="!loading && roleSlugs.length">
            <div class="role-manager-actions seo-flex seo-gap-2 seo-mb-4">
              <a-button type="primary" :disabled="!dirty" :loading="saving" @click="save">
                Save
              </a-button>
              <a-button :loading="saving" @click="resetToDefaults">
                Reset to defaults
              </a-button>
            </div>
            <a-table
              :columns="tableColumns"
              :data-source="filteredRoles"
              :pagination="false"
              row-key="slug"
              :scroll="{ x: 'max-content' }"
              size="middle"
              aria-label="Role capabilities matrix"
            >
              <template #bodyCell="{ column, record }">
                <template v-if="column.key === 'role'">
                  <span class="seo-font-medium">{{ record.name }}</span>
                </template>
                <template v-else>
                  <span class="seo-flex-center seo-gap-1 seo-justify-center">
                    <a-checkbox
                      :checked="hasCap(record.slug, column.key)"
                      :disabled="isRoleManagerCapForAdministrator(record.slug, column.key)"
                      @change="(e) => toggleCap(record.slug, column.key, e.target.checked)"
                    />
                    <a-tooltip v-if="isRoleManagerCapForAdministrator(record.slug, column.key)" title="Administrators always have Role Manager access (locked)">
                      <LockOutlined class="locked-icon" aria-label="Locked: Administrators always have Role Manager access" />
                    </a-tooltip>
                  </span>
                </template>
              </template>
            </a-table>
          </template>
          <div v-else-if="!loading" class="seo-empty-state">
            <div class="seo-empty-state-icon">
              <TeamOutlined />
            </div>
            <div class="seo-empty-state-title">No roles available</div>
            <div class="seo-empty-state-text">No roles or capabilities to display.</div>
          </div>
        </div>
      </div>
    </a-spin>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted, computed } from 'vue'
import api from '@/js/api'
import { message, Modal } from 'ant-design-vue'
import { SearchOutlined, TeamOutlined, LockOutlined, ExclamationCircleOutlined } from '@ant-design/icons-vue'
import { createVNode } from 'vue'

const roles = ref({})
const capabilities = ref({})
const data = reactive({})
const loading = ref(true)
const saving = ref(false)
const dirty = ref(false)
const search = ref('')

const roleSlugs = computed(() => Object.keys(roles.value))
const capabilitySlugs = computed(() => Object.keys(capabilities.value))

const tableColumns = computed(() => {
  const cols = [
    {
      title: 'Role',
      key: 'role',
      fixed: 'left',
      width: 160,
    },
  ]
  capabilitySlugs.value.forEach((capSlug) => {
    cols.push({
      title: capabilities.value[capSlug] || capSlug,
      key: capSlug,
      align: 'center',
      width: 120,
    })
  })
  return cols
})

const filteredRoles = computed(() => {
  const q = search.value.toLowerCase().trim()
  return roleSlugs.value
    .map((slug) => ({
      slug,
      name: roles.value[slug] || slug,
    }))
    .filter((r) => !q || r.name.toLowerCase().includes(q) || r.slug.toLowerCase().includes(q))
})

function hasCap(roleSlug, capSlug) {
  const caps = data[roleSlug]
  return Array.isArray(caps) && caps.includes(capSlug)
}

function isRoleManagerCapForAdministrator(roleSlug, capSlug) {
  return roleSlug === 'administrator' && capSlug === 'seo_maestro_role_manager'
}

function toggleCap(roleSlug, capSlug, checked) {
  if (!Array.isArray(data[roleSlug])) {
    data[roleSlug] = []
  }
  if (checked) {
    if (!data[roleSlug].includes(capSlug)) {
      data[roleSlug].push(capSlug)
    }
  } else {
    data[roleSlug] = data[roleSlug].filter((c) => c !== capSlug)
  }
  dirty.value = true
}

async function fetchData() {
  loading.value = true
  try {
    const { data: res } = await api.get('/role-manager')
    roles.value = res.roles || {}
    capabilities.value = res.capabilities || {}
    Object.keys(roles.value).forEach((slug) => {
      data[slug] = Array.isArray(res.data?.[slug]) ? [...res.data[slug]] : []
    })
    dirty.value = false
  } catch (e) {
    console.error(e)
    message.error('Failed to load role manager data')
  } finally {
    loading.value = false
  }
}

async function save() {
  if (!dirty.value) return
  saving.value = true
  try {
    const payload = {}
    roleSlugs.value.forEach((slug) => {
      payload[slug] = Array.isArray(data[slug]) ? data[slug] : []
    })
    await api.post('/role-manager', { settings: payload })
    message.success('Capabilities updated')
    await fetchData()
  } catch (e) {
    message.error(e.response?.data?.message || 'Failed to save')
  } finally {
    saving.value = false
  }
}

function resetToDefaults() {
  Modal.confirm({
    title: 'Reset to Defaults',
    icon: createVNode(ExclamationCircleOutlined),
    content: 'Reset all roles to default capabilities? This cannot be undone.',
    okText: 'Reset',
    okType: 'danger',
    onOk() {
      saving.value = true
      return api
        .post('/role-manager', { isReset: true })
        .then(async () => {
          message.success('Reset to defaults')
          await fetchData()
        })
        .catch((e) => {
          message.error(e.response?.data?.message || 'Failed to reset')
        })
        .finally(() => {
          saving.value = false
        })
    },
  })
}

onMounted(fetchData)
</script>

<style scoped>
.role-manager {
  padding: 0;
}

.locked-icon {
  color: var(--seo-gray-400);
  font-size: 12px;
}
</style>
