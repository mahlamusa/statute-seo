<template>
  <div class="seo-wizard-shell">
    <div class="seo-wizard-card">
      <div class="wizard-header seo-flex-between seo-mb-8">
        <div class="seo-flex-center seo-gap-3">
          <div class="wizard-logo">
            <ThunderboltOutlined />
          </div>
          <h1 class="wizard-title">SEO Maestro</h1>
        </div>
        <a-button type="link" @click="skipSetup" class="skip-btn">
          {{ __('Skip Setup') }}
        </a-button>
      </div>

      <!-- Progress dots -->
      <div class="wizard-progress seo-flex-center seo-gap-2 seo-mb-8" role="tablist" aria-label="Setup wizard steps" @keydown="handleProgressKeydown">
        <template v-for="(step, i) in stepLabels" :key="i">
          <div
            class="progress-dot"
            :class="{
              'progress-dot--active': i === currentStep,
              'progress-dot--done': i < currentStep,
            }"
            role="tab"
            :aria-selected="i === currentStep"
            :aria-current="i === currentStep ? 'step' : undefined"
            :aria-label="`Step ${i + 1}: ${step}`"
            :tabindex="i === currentStep ? 0 : -1"
            @click="i < currentStep ? goToStep(i) : null"
          >
            <CheckOutlined v-if="i < currentStep" class="dot-check" aria-hidden="true" />
            <span v-else class="dot-number" aria-hidden="true">{{ i + 1 }}</span>
          </div>
          <div
            v-if="i < stepLabels.length - 1"
            class="progress-connector"
            :class="{ 'progress-connector--done': i < currentStep }"
          />
        </template>
      </div>
      <div class="wizard-step-labels seo-flex-between seo-mb-6">
        <span
          v-for="(step, i) in stepLabels"
          :key="i"
          class="step-label"
          :class="{ 'step-label--active': i === currentStep }"
        >
          {{ step }}
        </span>
      </div>

      <div class="wizard-content">
        <Transition name="slide" mode="out-in">
          <WelcomeStep v-if="currentStep === 0" key="welcome" />
          <ApiKeyStep
            v-else-if="currentStep === 1"
            key="apikey"
            v-model:apiKey="settings.api.openai_api_key"
          />
          <PostTypesStep
            v-else-if="currentStep === 2"
            key="posttypes"
            v-model:postTypes="settings.optimization.post_types"
            :options="postTypeOptions"
          />
          <MigrationStep
            v-else-if="currentStep === 3"
            key="migration"
            ref="migrationStepRef"
          />
          <DoneStep v-else-if="currentStep === 4" key="done" :settings="settings" />
        </Transition>
      </div>

      <div class="wizard-footer">
        <a-button
          v-if="currentStep > 0 && currentStep < 4"
          @click="prev"
        >
          {{ __('Back') }}
        </a-button>
        <div class="footer-spacer"></div>
        <a-button
          v-if="currentStep === 0"
          type="primary"
          size="large"
          @click="next"
        >
          {{ __('Get Started') }}
        </a-button>
        <a-button
          v-else-if="currentStep < 3"
          type="primary"
          :loading="saving"
          @click="saveAndNext"
        >
          {{ __('Next') }}
        </a-button>
        <a-button
          v-else-if="currentStep === 3"
          type="primary"
          @click="next"
        >
          {{ __('Next') }}
        </a-button>
        <a-button
          v-else-if="currentStep === 4"
          type="primary"
          size="large"
          :loading="completing"
          @click="completeWizard"
        >
          {{ __('Go to Dashboard') }}
        </a-button>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, reactive } from 'vue'
import { message } from 'ant-design-vue'
import { ThunderboltOutlined, CheckOutlined } from '@ant-design/icons-vue'
import api from '@/js/api'
import WelcomeStep from './onboarding/WelcomeStep.vue'
import ApiKeyStep from './onboarding/ApiKeyStep.vue'
import PostTypesStep from './onboarding/PostTypesStep.vue'
import MigrationStep from './onboarding/MigrationStep.vue'
import DoneStep from './onboarding/DoneStep.vue'

const __ = (text) => text

const currentStep = ref(0)
const saving = ref(false)
const completing = ref(false)
const migrationStepRef = ref(null)

const stepLabels = ['Welcome', 'API Key', 'Post Types', 'Migration', 'Complete']

const config = window.seoMaestroConfig || {}
const existingSettings = config.settings || {}

const postTypeOptions = (config.postTypeOptions || []).map((pt) => ({
  label: pt.label || pt.value,
  value: pt.value,
}))

const settings = reactive({
  api: {
    openai_api_key: existingSettings.api?.openai_api_key || '',
  },
  optimization: {
    post_types: existingSettings.optimization?.post_types || ['post', 'page'],
  },
})

function goToStep(i) {
  currentStep.value = i
}

function handleProgressKeydown(e) {
  const last = stepLabels.length - 1
  if (e.key === 'ArrowRight' || e.key === 'ArrowDown') {
    e.preventDefault()
    const next = Math.min(currentStep.value + 1, last)
    if (next < currentStep.value || next <= currentStep.value) {
      goToStep(next)
    }
  } else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') {
    e.preventDefault()
    const prev = Math.max(currentStep.value - 1, 0)
    goToStep(prev)
  }
}

function prev() {
  if (currentStep.value > 0) {
    currentStep.value--
  }
}

function next() {
  if (currentStep.value < 4) {
    currentStep.value++
  }
}

async function saveAndNext() {
  saving.value = true
  try {
    const payload = {}
    if (currentStep.value === 1) {
      payload.api = { openai_api_key: settings.api.openai_api_key }
    } else if (currentStep.value === 2) {
      payload.optimization = { post_types: settings.optimization.post_types }
    }
    await api.post('/settings', { settings: payload })
    next()
  } catch (e) {
    message.error(e.response?.data?.message || 'Failed to save settings')
  } finally {
    saving.value = false
  }
}

async function skipSetup() {
  try {
    await api.post('/settings/onboarding-complete')
    goToDashboard()
  } catch {
    goToDashboard()
  }
}

async function completeWizard() {
  completing.value = true
  try {
    await api.post('/settings/onboarding-complete')
  } catch {
    // Continue to dashboard even if the call fails
  } finally {
    completing.value = false
    goToDashboard()
  }
}

function goToDashboard() {
  window.location.href = (config.adminUrl || '/wp-admin/') + 'admin.php?page=seo-maestro'
}
</script>

<style scoped>
.wizard-header {
  border-bottom: 1px solid var(--seo-gray-200);
  padding-bottom: var(--seo-space-6);
}

.wizard-logo {
  width: 40px;
  height: 40px;
  border-radius: var(--seo-radius-lg);
  background: var(--seo-primary);
  color: #fff;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 20px;
}

.wizard-title {
  margin: 0;
  font-size: var(--seo-font-size-2xl);
  font-weight: var(--seo-font-weight-bold);
  color: var(--seo-gray-800);
}

/* Progress dots */
.progress-dot {
  width: 32px;
  height: 32px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: var(--seo-font-size-sm);
  font-weight: var(--seo-font-weight-semibold);
  background: var(--seo-gray-100);
  color: var(--seo-gray-500);
  border: 2px solid var(--seo-gray-300);
  transition: all var(--seo-transition-normal);
  flex-shrink: 0;
}

.progress-dot--active {
  background: var(--seo-primary-light);
  color: var(--seo-primary);
  border-color: var(--seo-primary);
  box-shadow: 0 0 0 4px rgba(34, 113, 177, 0.12);
}

.progress-dot--done {
  background: var(--seo-primary);
  color: #fff;
  border-color: var(--seo-primary);
  cursor: pointer;
}

.dot-check {
  font-size: 14px;
}

.dot-number {
  line-height: 1;
}

.progress-connector {
  flex: 1;
  height: 2px;
  background: var(--seo-gray-300);
  transition: background var(--seo-transition-normal);
}

.progress-connector--done {
  background: var(--seo-primary);
}

.step-label {
  font-size: var(--seo-font-size-xs);
  color: var(--seo-gray-400);
  text-align: center;
  width: 32px;
  transition: color var(--seo-transition-normal);
}

.step-label--active {
  color: var(--seo-primary);
  font-weight: var(--seo-font-weight-medium);
}

.wizard-step-labels {
  padding: 0 0;
}

/* Content area */
.wizard-content {
  min-height: 240px;
  margin-bottom: var(--seo-space-8);
}

/* Footer */
.wizard-footer {
  display: flex;
  justify-content: space-between;
  align-items: center;
  border-top: 1px solid var(--seo-gray-200);
  padding-top: var(--seo-space-4);
}

.footer-spacer {
  flex: 1;
}

/* Step transition */
.slide-enter-active,
.slide-leave-active {
  transition: opacity var(--seo-transition-normal), transform var(--seo-transition-normal);
}

.slide-enter-from {
  opacity: 0;
  transform: translateX(20px);
}

.slide-leave-to {
  opacity: 0;
  transform: translateX(-20px);
}

@media (prefers-reduced-motion: reduce) {
  .slide-enter-active,
  .slide-leave-active {
    transition: none;
  }
}

@media (max-width: 782px) {
  .seo-wizard-card {
    padding: var(--seo-space-4);
  }

  .wizard-title {
    font-size: 18px;
  }

  .step-label {
    display: none;
  }

  .progress-dot {
    width: 28px;
    height: 28px;
    font-size: 11px;
  }
}
</style>
