<template>
  <div class="role-manager">
    <a-spin :spinning="loading">
      <a-card>
        <template #title>
          <span>Role Manager</span>
        </template>
        <p class="role-manager-description">
          Control which roles have access to which SEO Maestro areas. Administrators always have Role Manager access.
        </p>
        <template v-if="!loading && roleSlugs.length">
          <div class="role-manager-actions">
            <a-button type="primary" :disabled="!dirty" :loading="saving" @click="save">
              Save
            </a-button>
            <a-button :loading="saving" @click="resetToDefaults">
              Reset to defaults
            </a-button>
          </div>
          <div class="role-manager-table-wrap">
            <table class="role-manager-table">
              <thead>
                <tr>
                  <th class="role-col">Role</th>
                  <th v-for="capSlug in capabilitySlugs" :key="capSlug" class="cap-col">
                    {{ capabilities[capSlug] || capSlug }}
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="roleSlug in roleSlugs" :key="roleSlug">
                  <td class="role-col">{{ roles[roleSlug] || roleSlug }}</td>
                  <td v-for="capSlug in capabilitySlugs" :key="capSlug" class="cap-col">
                    <a-checkbox
                      :checked="hasCap(roleSlug, capSlug)"
                      :disabled="isRoleManagerCapForAdministrator(roleSlug, capSlug)"
                      @change="(e) => toggleCap(roleSlug, capSlug, e.target.checked)"
                    />
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </template>
        <template v-else-if="!loading">
          <p class="placeholder-text">No roles or capabilities to display.</p>
        </template>
      </a-card>
    </a-spin>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted, computed } from 'vue'
import api from '@/js/api'
import { message } from 'ant-design-vue'

const roles = ref({})
const capabilities = ref({})
const data = reactive({})
const loading = ref(true)
const saving = ref(false)
const dirty = ref(false)

const roleSlugs = computed(() => Object.keys(roles.value))
const capabilitySlugs = computed(() => Object.keys(capabilities.value))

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
  if (!window.confirm('Reset all roles to default capabilities? This cannot be undone.')) {
    return
  }
  saving.value = true
  api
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
}

onMounted(fetchData)
</script>

<style scoped>
.role-manager {
  padding: 0;
}
.role-manager-description {
  color: rgba(0, 0, 0, 0.65);
  margin-bottom: 20px;
}
.role-manager-actions {
  margin-bottom: 16px;
  display: flex;
  gap: 8px;
}
.role-manager-table-wrap {
  overflow-x: auto;
}
.role-manager-table {
  width: 100%;
  border-collapse: collapse;
}
.role-manager-table th,
.role-manager-table td {
  padding: 10px 12px;
  text-align: left;
  border-bottom: 1px solid #f0f0f0;
}
.role-manager-table th {
  font-weight: 600;
  background: #fafafa;
}
.role-manager-table .role-col {
  min-width: 140px;
}
.role-manager-table .cap-col {
  min-width: 100px;
}
.placeholder-text {
  color: rgba(0, 0, 0, 0.45);
  margin: 0;
}
</style>
