<template>
  <div class="settings-page">
    <a-spin :spinning="loading">
      <div class="settings-layout">
        <aside class="settings-sidebar">
          <a-menu
            v-model:selectedKeys="selectedKeys"
            mode="inline"
            :style="{ borderRight: 0 }"
            @click="onMenuClick"
          >
            <a-menu-item
              v-for="(section, groupId) in schema"
              :key="groupId"
            >
              <template #icon>
                <component :is="iconForGroup(groupId)" />
              </template>
              <span>{{ section.label }}</span>
            </a-menu-item>
          </a-menu>
        </aside>
        <main class="settings-content">
          <template v-if="activeGroup && schema[activeGroup]">
            <a-card
              :title="schema[activeGroup].label"
              class="settings-card"
            >
              <template v-if="schema[activeGroup].description">
                <p class="section-description">{{ schema[activeGroup].description }}</p>
              </template>
              <a-form
                :label-col="{ span: 6 }"
                :wrapper-col="{ span: 14 }"
                @submit.prevent="save"
              >
                <a-form-item
                  v-for="(field, fieldKey) in schema[activeGroup].fields"
                  :key="fieldKey"
                  :label="field.label"
                >
                  <a-input-password
                    v-if="field.type === 'password'"
                    v-model:value="values[activeGroup][fieldKey]"
                    :placeholder="field.placeholder || ''"
                  />
                  <a-select
                    v-else-if="field.type === 'select'"
                    v-model:value="values[activeGroup][fieldKey]"
                    :options="field.options || []"
                    :placeholder="field.placeholder"
                    style="width: 100%"
                  />
                  <a-select
                    v-else-if="field.type === 'multiselect'"
                    v-model:value="values[activeGroup][fieldKey]"
                    mode="multiple"
                    :options="field.options || []"
                    :placeholder="field.placeholder"
                    style="width: 100%"
                  />
                  <a-switch
                    v-else-if="field.type === 'boolean'"
                    v-model:checked="values[activeGroup][fieldKey]"
                  />
                  <a-input
                    v-else
                    v-model:value="values[activeGroup][fieldKey]"
                    :placeholder="field.placeholder"
                  />
                </a-form-item>
                <a-form-item :wrapper-col="{ offset: 6 }">
                  <a-button type="primary" html-type="submit" :loading="saving">Save</a-button>
                </a-form-item>
              </a-form>
            </a-card>
          </template>
        </main>
      </div>
    </a-spin>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted, computed } from 'vue'
import {
  SettingOutlined,
  ApiOutlined,
  AuditOutlined,
  ThunderboltOutlined,
  LinkOutlined,
  ShoppingOutlined,
  WarningOutlined,
  SwapRightOutlined,
} from '@ant-design/icons-vue'
import api from '@/js/api'
import { message } from 'ant-design-vue'

const schema = ref({})
const values = reactive({})
const loading = ref(true)
const saving = ref(false)
const selectedKeys = ref([])

const iconMap = {
  api: ApiOutlined,
  audit: AuditOutlined,
  optimization: ThunderboltOutlined,
  general: SettingOutlined,
  links: LinkOutlined,
  woocommerce: ShoppingOutlined,
  '404_monitor': WarningOutlined,
  redirections: SwapRightOutlined,
}

const activeGroup = computed(() => selectedKeys.value[0] || null)

function iconForGroup(groupId) {
  return iconMap[groupId] || SettingOutlined
}

function onMenuClick({ key }) {
  selectedKeys.value = [key]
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
    const firstGroup = Object.keys(schema.value)[0]
    if (firstGroup && !selectedKeys.value.length) {
      selectedKeys.value = [firstGroup]
    }
  } catch (e) {
    console.error(e)
    message.error('Failed to load settings')
  } finally {
    loading.value = false
  }
})

async function save() {
  saving.value = true
  try {
    const { data } = await api.post('/settings', { settings: values })
    message.success('Settings saved')
    if (data.settings && data.settings.values) {
      Object.keys(data.settings.values).forEach((groupId) => {
        values[groupId] = { ...data.settings.values[groupId] }
      })
    }
  } catch (e) {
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
.settings-layout {
  display: flex;
  min-height: 400px;
}
.settings-sidebar {
  width: 240px;
  flex-shrink: 0;
  background: #fff;
  padding: 16px 0;
  margin-right: 24px;
}
.settings-sidebar :deep(.ant-menu-inline) {
  border: none;
}
.settings-content {
  flex: 1;
  min-width: 0;
  padding: 0 24px 24px 0;
}
.settings-card {
  margin-bottom: 0;
}
.section-description {
  color: rgba(0, 0, 0, 0.45);
  margin-bottom: 24px;
}
</style>
