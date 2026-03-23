<template>
  <div class="welcome-step">
    <div class="welcome-icon">
      <RocketOutlined :style="{ fontSize: '48px', color: '#1890ff' }" />
    </div>
    <h2>Welcome to SEO Maestro</h2>
    <p class="welcome-description">
      SEO Maestro is an AI-powered SEO optimization plugin that helps you improve
      your content's search engine visibility. This quick setup wizard will help you
      configure the essentials in just a few steps.
    </p>
    <div class="welcome-features">
      <div class="feature-item">
        <ThunderboltOutlined />
        <span>AI-powered content optimization</span>
      </div>
      <div class="feature-item">
        <AuditOutlined />
        <span>Comprehensive site auditing</span>
      </div>
      <div class="feature-item">
        <SwapOutlined />
        <span>Easy migration from other SEO plugins</span>
      </div>
    </div>
  </div>
</template>

<script setup>
import {
  RocketOutlined,
  ThunderboltOutlined,
  AuditOutlined,
  SwapOutlined,
} from '@ant-design/icons-vue'
</script>

<style scoped>
.welcome-step {
  text-align: center;
  padding: 16px 0;
}

.welcome-icon {
  margin-bottom: 16px;
}

.welcome-step h2 {
  font-size: 22px;
  font-weight: 600;
  margin-bottom: 12px;
}

.welcome-description {
  color: rgba(0, 0, 0, 0.65);
  font-size: 15px;
  max-width: 500px;
  margin: 0 auto 24px;
  line-height: 1.6;
}

.welcome-features {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 12px;
}

.feature-item {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 14px;
  color: rgba(0, 0, 0, 0.75);
}

.feature-item :deep(.anticon) {
  color: #1890ff;
  font-size: 16px;
}
</style>
