<template>
  <div class="post-types-step">
    <h2 class="step-heading">Post Types</h2>
    <p class="seo-description seo-mb-6">
      Select which post types you want SEO Maestro to optimize.
      The SEO panel will appear in the editor for selected types.
    </p>

    <a-checkbox-group
      :value="postTypes"
      @change="onChange"
      class="post-type-list"
    >
      <div v-for="opt in options" :key="opt.value" class="post-type-item">
        <a-checkbox :value="opt.value">
          <span class="seo-flex-center seo-gap-2">
            <component :is="postTypeIcon(opt.value)" class="pt-icon" aria-hidden="true" />
            {{ opt.label }}
          </span>
        </a-checkbox>
      </div>
    </a-checkbox-group>

    <p v-if="!options.length" class="seo-text-muted" style="font-style: italic">
      No public post types found.
    </p>
  </div>
</template>

<script setup>
import {
  FileTextOutlined,
  FileOutlined,
  ShoppingOutlined,
  AppstoreOutlined,
} from '@ant-design/icons-vue'

const props = defineProps({
  postTypes: { type: Array, default: () => ['post', 'page'] },
  options: { type: Array, default: () => [] },
})

const emit = defineEmits(['update:postTypes'])

const iconMap = {
  post: FileTextOutlined,
  page: FileOutlined,
  product: ShoppingOutlined,
}

function postTypeIcon(value) {
  return iconMap[value] || AppstoreOutlined
}

function onChange(checkedValues) {
  emit('update:postTypes', checkedValues)
}
</script>

<style scoped>
.step-heading {
  font-size: var(--seo-font-size-xl);
  font-weight: var(--seo-font-weight-semibold);
  color: var(--seo-gray-800);
  margin-bottom: var(--seo-space-2);
}

.post-type-list {
  display: flex;
  flex-direction: column;
  gap: var(--seo-space-3);
}

.post-type-item {
  padding: var(--seo-space-3) var(--seo-space-4);
  border: 1px solid var(--seo-gray-200);
  border-radius: var(--seo-radius-md);
  transition: all var(--seo-transition-fast);
}

.post-type-item:hover {
  border-color: var(--seo-primary-muted);
  background: var(--seo-primary-light);
}

.pt-icon {
  color: var(--seo-primary);
  font-size: 16px;
}
</style>
