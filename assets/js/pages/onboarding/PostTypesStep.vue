<template>
  <div class="post-types-step">
    <h2>Post Types</h2>
    <p class="step-description">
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
          {{ opt.label }}
        </a-checkbox>
      </div>
    </a-checkbox-group>

    <p v-if="!options.length" class="no-options">
      No public post types found.
    </p>
  </div>
</template>

<script setup>
const props = defineProps({
  postTypes: { type: Array, default: () => ['post', 'page'] },
  options: { type: Array, default: () => [] },
})

const emit = defineEmits(['update:postTypes'])

function onChange(checkedValues) {
  emit('update:postTypes', checkedValues)
}
</script>

<style scoped>
.post-types-step h2 {
  font-size: 20px;
  font-weight: 600;
  margin-bottom: 8px;
}

.step-description {
  color: rgba(0, 0, 0, 0.65);
  margin-bottom: 24px;
  line-height: 1.6;
}

.post-type-list {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.post-type-item {
  padding: 8px 12px;
  border: 1px solid #f0f0f0;
  border-radius: 4px;
}

.post-type-item:hover {
  background: #fafafa;
}

.no-options {
  color: rgba(0, 0, 0, 0.45);
  font-style: italic;
}
</style>
