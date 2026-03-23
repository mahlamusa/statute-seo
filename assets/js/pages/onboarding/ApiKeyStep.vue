<template>
  <div class="api-key-step">
    <h2>OpenAI API Key</h2>
    <p class="step-description">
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
        <a-button
          :loading="testing"
          :disabled="!localKey"
          @click="testConnection"
        >
          <template #icon><ApiOutlined /></template>
          Test Connection
        </a-button>
        <span v-if="testResult === 'success'" class="test-result success">
          <CheckCircleOutlined /> Connection successful
        </span>
        <span v-else-if="testResult === 'error'" class="test-result error">
          <CloseCircleOutlined /> {{ testError }}
        </span>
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
.api-key-step h2 {
  font-size: 20px;
  font-weight: 600;
  margin-bottom: 8px;
}

.step-description {
  color: rgba(0, 0, 0, 0.65);
  margin-bottom: 24px;
  line-height: 1.6;
}

.test-result {
  margin-left: 12px;
  font-size: 14px;
}

.test-result.success {
  color: #52c41a;
}

.test-result.error {
  color: #ff4d4f;
}
</style>
