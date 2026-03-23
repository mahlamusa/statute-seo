<template>
  <div class="done-step">
    <div class="done-icon-wrap">
      <div class="done-icon-ring">
        <CheckCircleOutlined class="done-icon" />
      </div>
    </div>
    <h2 class="done-heading">Setup Complete</h2>
    <p class="seo-description seo-text-center seo-mb-6">
      SEO Maestro is ready to go. You can adjust these settings anytime
      from the Settings page.
    </p>
    <div class="summary">
      <div class="summary-item">
        <span class="summary-label">API Key:</span>
        <span>{{ apiKeyStatus }}</span>
      </div>
      <div class="summary-item">
        <span class="summary-label">Post Types:</span>
        <span>{{ postTypesDisplay }}</span>
      </div>
    </div>
    <div class="quick-links seo-flex-center seo-gap-3 seo-mt-6">
      <a-tag color="blue">Dashboard</a-tag>
      <a-tag color="blue">Settings</a-tag>
      <a-tag color="blue">Site Auditor</a-tag>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { CheckCircleOutlined } from '@ant-design/icons-vue'

const props = defineProps({
  settings: { type: Object, default: () => ({}) },
})

const apiKeyStatus = computed(() => {
  return props.settings.api?.openai_api_key ? 'Configured' : 'Not set'
})

const postTypesDisplay = computed(() => {
  const types = props.settings.optimization?.post_types
  if (Array.isArray(types) && types.length) {
    return types.join(', ')
  }
  return 'post, page'
})
</script>

<style scoped>
.done-step {
  text-align: center;
  padding: var(--seo-space-4) 0;
}

.done-icon-wrap {
  display: flex;
  justify-content: center;
  margin-bottom: var(--seo-space-4);
}

.done-icon-ring {
  width: 72px;
  height: 72px;
  border-radius: 50%;
  background: var(--seo-success-light);
  display: flex;
  align-items: center;
  justify-content: center;
  animation: success-pop 0.5s ease;
}

.done-icon {
  font-size: 36px;
  color: var(--seo-success);
}

@keyframes success-pop {
  0% { transform: scale(0); opacity: 0; }
  60% { transform: scale(1.15); }
  100% { transform: scale(1); opacity: 1; }
}

.done-heading {
  font-size: var(--seo-font-size-xl);
  font-weight: var(--seo-font-weight-bold);
  color: var(--seo-gray-800);
  margin-bottom: var(--seo-space-2);
}

.summary {
  display: inline-flex;
  flex-direction: column;
  gap: var(--seo-space-2);
  text-align: left;
  padding: var(--seo-space-4) var(--seo-space-6);
  background: var(--seo-gray-50);
  border: 1px solid var(--seo-gray-200);
  border-radius: var(--seo-radius-md);
}

.summary-item {
  display: flex;
  gap: var(--seo-space-2);
  font-size: var(--seo-font-size-md);
}

.summary-label {
  font-weight: var(--seo-font-weight-medium);
  color: var(--seo-gray-800);
}

.quick-links {
  justify-content: center;
}
</style>
