<template>
  <div class="welcome-step">
    <div class="welcome-hero seo-mb-6">
      <div class="hero-icon-ring">
        <RocketOutlined class="hero-icon" />
      </div>
    </div>
    <h2 class="welcome-heading">Welcome to SEO Maestro</h2>
    <p class="welcome-description">
      SEO Maestro is an AI-powered SEO optimization plugin that helps you improve
      your content's search engine visibility. This quick setup wizard will help you
      configure the essentials in just a few steps.
    </p>
    <div class="welcome-features">
      <div class="feature-item">
        <div class="feature-icon">
          <ThunderboltOutlined />
        </div>
        <span>AI-powered content optimization</span>
      </div>
      <div class="feature-item">
        <div class="feature-icon">
          <AuditOutlined />
        </div>
        <span>Comprehensive site auditing</span>
      </div>
      <div class="feature-item">
        <div class="feature-icon">
          <SwapOutlined />
        </div>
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
  padding: var(--seo-space-4) 0;
}

.welcome-hero {
  display: flex;
  justify-content: center;
}

.hero-icon-ring {
  width: 80px;
  height: 80px;
  border-radius: 50%;
  background: var(--seo-primary-light);
  display: flex;
  align-items: center;
  justify-content: center;
  animation: pulse-ring 2s ease-in-out infinite;
}

.hero-icon {
  font-size: 36px;
  color: var(--seo-primary);
}

@keyframes pulse-ring {
  0%, 100% { box-shadow: 0 0 0 0 rgba(34, 113, 177, 0.2); }
  50% { box-shadow: 0 0 0 12px rgba(34, 113, 177, 0); }
}

.welcome-heading {
  font-size: var(--seo-font-size-xl);
  font-weight: var(--seo-font-weight-bold);
  color: var(--seo-gray-800);
  margin-bottom: var(--seo-space-3);
}

.welcome-description {
  color: var(--seo-gray-600);
  font-size: var(--seo-font-size-md);
  max-width: 480px;
  margin: 0 auto var(--seo-space-6);
  line-height: var(--seo-line-height-relaxed);
}

.welcome-features {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: var(--seo-space-3);
}

.feature-item {
  display: flex;
  align-items: center;
  gap: var(--seo-space-3);
  font-size: var(--seo-font-size-md);
  color: var(--seo-gray-700);
}

.feature-icon {
  width: 32px;
  height: 32px;
  border-radius: var(--seo-radius-md);
  background: var(--seo-primary-light);
  color: var(--seo-primary);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 16px;
  flex-shrink: 0;
}
</style>
