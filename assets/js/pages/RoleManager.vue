<script setup>
import { ref, reactive, onMounted, computed } from 'vue'
import { __, sprintf, _n } from '@wordpress/i18n'
import api from '@/js/api'
import { message, Modal } from 'ant-design-vue'
import { createVNode } from 'vue'
import { ExclamationCircleOutlined } from '@ant-design/icons-vue'
import Icon from '@/js/components/ui/Icon.vue'
import cx from '@/js/components/ui/cx.js'

// Saving or resetting role capabilities needs manage_options; other users see the table read-only.
const canManageSiteWide = Boolean(window.statuteSeoConfig?.currentUser?.canManageSiteWide)

const roles = ref({})
const capabilities = ref({})
const data = reactive({})
const loading = ref(true)
const saving = ref(false)
const dirty = ref(false)
const search = ref('')

const roleSlugs = computed(() => Object.keys(roles.value))
const capabilitySlugs = computed(() => Object.keys(capabilities.value))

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

function isLockedAdminCap(roleSlug, capSlug) {
  return roleSlug === 'administrator' && capSlug === 'statute_seo_role_manager'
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
    message.error( __( 'Failed to load role manager data', 'statute-seo' ) )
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
    message.success( __( 'Capabilities updated', 'statute-seo' ) )
    await fetchData()
  } catch (e) {
    message.error(e.response?.data?.message || __( 'Failed to save', 'statute-seo' ) )
  } finally {
    saving.value = false
  }
}

function resetToDefaults() {
  Modal.confirm({
    title: __( 'Reset to defaults', 'statute-seo' ),
    icon: createVNode(ExclamationCircleOutlined),
    content: __( 'Reset all roles to default capabilities? This cannot be undone.', 'statute-seo' ),
    okText: __( 'Reset', 'statute-seo' ),
    okType: 'danger',
    onOk() {
      saving.value = true
      return api
        .post('/role-manager', { isReset: true })
        .then(async () => {
          message.success( __( 'Reset to defaults', 'statute-seo' ) )
          await fetchData()
        })
        .catch((e) => {
          message.error(e.response?.data?.message || __( 'Failed to reset', 'statute-seo' ) )
        })
        .finally(() => {
          saving.value = false
        })
    },
  })
}

onMounted(fetchData)
</script>

<template>
  <div class="card role-manager-card">
    <!-- Loading state -->
    <div v-if="loading" class="role-manager__loading dim">{{ __( 'Loading roles…', 'statute-seo' ) }}</div>

    <!-- Empty state -->
    <div v-else-if="!roleSlugs.length" class="role-manager__empty">
      <div class="dim" style="margin-bottom: 4px;">{{ __( 'No roles available', 'statute-seo' ) }}</div>
      <div class="dim" style="font-size: 12.5px;">{{ __( 'No roles or capabilities to display.', 'statute-seo' ) }}</div>
    </div>

    <!-- Loaded -->
    <template v-else>
      <div class="role-manager__head">
        <div class="role-manager__filter">
          <Icon name="search" :size="14" />
          <input
            v-model="search"
            type="text"
            class="role-manager__input"
            placeholder="Filter roles…"
          />
        </div>
        <div v-if="canManageSiteWide" class="role-manager__actions">
          <button
            type="button"
            class="btn btn--ghost btn--sm"
            :disabled="saving"
            @click="resetToDefaults"
          >
            Reset to defaults
          </button>
          <button
            type="button"
            :class="cx('btn', 'btn--primary', 'btn--sm')"
            :disabled="!dirty || saving"
            @click="save"
          >
            <span v-if="saving">Saving…</span>
            <span v-else>Save</span>
          </button>
        </div>
      </div>

      <div class="role-manager__table-wrap">
        <table class="table">
          <thead>
            <tr>
              <th class="role-manager__col-role">Role</th>
              <th
                v-for="capSlug in capabilitySlugs"
                :key="capSlug"
                class="role-manager__col-cap"
              >
                {{ capabilities[capSlug] || capSlug }}
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="role in filteredRoles" :key="role.slug">
              <td class="role-manager__role-cell">{{ role.name }}</td>
              <td
                v-for="capSlug in capabilitySlugs"
                :key="capSlug"
                class="role-manager__cell"
              >
                <label class="role-manager__cap" :title="isLockedAdminCap(role.slug, capSlug) ? 'Administrators always have Role Manager access (locked)' : ''">
                  <input
                    type="checkbox"
                    :checked="hasCap(role.slug, capSlug)"
                    :disabled="!canManageSiteWide || isLockedAdminCap(role.slug, capSlug)"
                    @change="(e) => toggleCap(role.slug, capSlug, e.target.checked)"
                  />
                  <Icon
                    v-if="isLockedAdminCap(role.slug, capSlug)"
                    name="shield"
                    :size="12"
                  />
                </label>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>
  </div>
</template>

<style scoped>
.role-manager-card {
  padding: 0;
  overflow: hidden;
}

.role-manager__loading,
.role-manager__empty {
  padding: 32px 24px;
  text-align: center;
}

.role-manager__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 16px 22px;
  border-bottom: 1px solid var(--line);
  background: var(--surface);
}

.role-manager__filter {
  display: flex;
  align-items: center;
  gap: 8px;
  background: var(--surface);
  border: 1px solid var(--line);
  border-radius: var(--radius-sm);
  padding: 6px 10px;
  color: var(--ink-3);
  min-width: 220px;
}

.role-manager__input {
  border: 0;
  background: transparent;
  outline: none;
  flex: 1;
  font-size: 13px;
  color: var(--ink);
}

.role-manager__input::placeholder {
  color: var(--ink-3);
}

.role-manager__actions {
  display: flex;
  align-items: center;
  gap: 8px;
}

.role-manager__table-wrap {
  overflow-x: auto;
  padding: 4px 22px 22px;
}

.role-manager__col-role {
  position: sticky;
  left: 0;
  background: var(--surface);
  z-index: 2;
}

.role-manager__col-cap {
  text-align: center;
}

.role-manager__role-cell {
  font-weight: var(--font-medium);
  color: var(--ink);
  position: sticky;
  left: 0;
  background: var(--surface);
  z-index: 1;
}

.role-manager__cell {
  text-align: center;
}

.role-manager__cap {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  cursor: pointer;
}

.role-manager__cap input[type="checkbox"] {
  width: 16px;
  height: 16px;
  cursor: pointer;
  accent-color: var(--accent);
}

.role-manager__cap input[type="checkbox"]:disabled {
  cursor: not-allowed;
  opacity: 0.5;
}
</style>
