<template>
  <div class="done-step">
    <div class="done-icon">
      <CheckCircleOutlined :style="{ fontSize: '48px', color: '#52c41a' }" />
    </div>
    <h2>Setup Complete</h2>
    <p class="step-description">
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
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { CheckCircleOutlined } from '@ant-design/icons-vue'

const config = window.seoMaestroConfig || {}
const settings = config.settings || {}

const apiKeyStatus = computed(() => {
  return settings.api?.openai_api_key ? 'Configured' : 'Not set'
})

const postTypesDisplay = computed(() => {
  const types = settings.optimization?.post_types
  if (Array.isArray(types) && types.length) {
    return types.join(', ')
  }
  return 'post, page'
})
</script>

<style scoped>
.done-step {
  text-align: center;
  padding: 16px 0;
}

.done-icon {
  margin-bottom: 16px;
}

.done-step h2 {
  font-size: 22px;
  font-weight: 600;
  margin-bottom: 8px;
}

.step-description {
  color: rgba(0, 0, 0, 0.65);
  margin-bottom: 24px;
  line-height: 1.6;
}

.summary {
  display: inline-flex;
  flex-direction: column;
  gap: 8px;
  text-align: left;
  padding: 16px 24px;
  background: #fafafa;
  border-radius: 4px;
}

.summary-item {
  display: flex;
  gap: 8px;
}

.summary-label {
  font-weight: 500;
  color: rgba(0, 0, 0, 0.85);
}
</style>
