<template>
  <div class="onboarding-wizard">
    <div class="wizard-container">
      <div class="wizard-header">
        <h1>SEO Maestro</h1>
        <a-button type="link" @click="skipSetup" class="skip-btn">
          {{ __('Skip Setup') }}
        </a-button>
      </div>

      <a-steps :current="currentStep" class="wizard-steps">
        <a-step :title="__('Welcome')" />
        <a-step :title="__('API Key')" />
        <a-step :title="__('Post Types')" />
        <a-step :title="__('Migration')" />
        <a-step :title="__('Complete')" />
      </a-steps>

      <div class="wizard-content">
        <WelcomeStep v-if="currentStep === 0" />
        <ApiKeyStep
          v-else-if="currentStep === 1"
          v-model:apiKey="settings.api.openai_api_key"
        />
        <PostTypesStep
          v-else-if="currentStep === 2"
          v-model:postTypes="settings.optimization.post_types"
          :options="postTypeOptions"
        />
        <MigrationStep
          v-else-if="currentStep === 3"
          ref="migrationStepRef"
        />
        <DoneStep v-else-if="currentStep === 4" />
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
.onboarding-wizard {
  display: flex;
  justify-content: center;
  padding: 40px 20px;
  min-height: 100vh;
  background: #f0f2f5;
}

.wizard-container {
  width: 100%;
  max-width: 720px;
  background: #fff;
  border-radius: 8px;
  padding: 32px;
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
}

.wizard-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 32px;
}

.wizard-header h1 {
  margin: 0;
  font-size: 24px;
  font-weight: 600;
}

.wizard-steps {
  margin-bottom: 32px;
}

.wizard-content {
  min-height: 200px;
  margin-bottom: 32px;
}

.wizard-footer {
  display: flex;
  justify-content: space-between;
  align-items: center;
  border-top: 1px solid #f0f0f0;
  padding-top: 16px;
}

.footer-spacer {
  flex: 1;
}

@media (max-width: 600px) {
  .wizard-container {
    padding: 16px;
  }

  .wizard-steps :deep(.ant-steps-item-title) {
    font-size: 12px;
  }

  .wizard-header h1 {
    font-size: 18px;
  }
}
</style>
