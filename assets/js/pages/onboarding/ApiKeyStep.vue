<template>
  <div class="api-key-step">
    <h2 class="step-heading">OpenAI API Key</h2>
    <p class="seo-description seo-mb-6">
      Enter your OpenAI API key to enable AI-powered content optimization.
      You can get a key from your
      <a href="https://platform.openai.com/api-keys" target="_blank" rel="noopener">OpenAI dashboard</a>.
    </p>

    <a-form layout="vertical">
      <a-form-item label="API Key">
        <a-input-password
          v-model:value="localKey"
          placeholder="sk-..."
          size="large"
          @change="emitKey"
        />
      </a-form-item>
      <a-form-item>
        <div class="seo-flex-center seo-gap-3">
          <a-button
            :loading="testing"
            :disabled="!localKey"
            @click="testConnection"
          >
            <template #icon><ApiOutlined /></template>
            Test Connection
          </a-button>
          <Transition name="fade">
            <span v-if="testResult === 'success'" class="test-result test-result--success seo-flex-center seo-gap-1">
              <CheckCircleOutlined class="test-icon test-icon--success" />
              Connection successful
            </span>
            <span v-else-if="testResult === 'error'" class="test-result test-result--error seo-flex-center seo-gap-1">
              <CloseCircleOutlined class="test-icon test-icon--error" />
              {{ testError }}
            </span>
          </Transition>
        </div>
      </a-form-item>
    </a-form>
  </div>
</template>

<script setup>
import { ref, watch } from 'vue'
import { ApiOutlined, CheckCircleOutlined, CloseCircleOutlined } from '@ant-design/icons-vue'
import api from '@/js/api'

const props = defineProps({
  apiKey: { type: String, default: '' },
})

const emit = defineEmits(['update:apiKey'])

const localKey = ref(props.apiKey)
const testing = ref(false)
const testResult = ref(null)
const testError = ref('')

watch(
  () => props.apiKey,
  (val) => {
    localKey.value = val
  }
)

function emitKey() {
  emit('update:apiKey', localKey.value)
}

async function testConnection() {
  testing.value = true
  testResult.value = null
  testError.value = ''
  try {
    const { data } = await api.post('/settings/test-api-key', {
      api_key: localKey.value,
    })
    if (data.success) {
      testResult.value = 'success'
    } else {
      testResult.value = 'error'
      testError.value = data.message || 'Invalid API key'
    }
  } catch (e) {
    testResult.value = 'error'
    testError.value = e.response?.data?.message || 'Connection failed'
  } finally {
    testing.value = false
  }
}
</script>

<style scoped>
.step-heading {
  font-size: var(--seo-font-size-xl);
  font-weight: var(--seo-font-weight-semibold);
  color: var(--seo-gray-800);
  margin-bottom: var(--seo-space-2);
}

.test-result {
  font-size: var(--seo-font-size-md);
  transition: opacity 0.3s ease;
}

.test-result--success {
  color: var(--seo-success);
}

.test-result--error {
  color: var(--seo-error);
}

.test-icon--success {
  font-size: 18px;
  animation: check-pop 0.3s ease;
}

.test-icon--error {
  font-size: 18px;
}

@keyframes check-pop {
  0% { transform: scale(0); }
  50% { transform: scale(1.3); }
  100% { transform: scale(1); }
}

.fade-enter-active,
.fade-leave-active {
  transition: opacity 0.3s ease;
}

.fade-enter-from,
.fade-leave-to {
  opacity: 0;
}
</style>
