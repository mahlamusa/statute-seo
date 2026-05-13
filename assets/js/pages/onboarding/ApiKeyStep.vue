<template>
  <div>
    <div class="eyebrow" style="margin-bottom: 6px;">
      {{ sprintf(
        /* translators: 1: current step number, 2: total steps */
        __( 'Step %1$d of %2$d', 'seo-maestro' ),
        2,
        5,
      ) }}
    </div>
    <h2 class="h2" style="margin-bottom: 8px;">{{ __( 'Connect OpenAI', 'seo-maestro' ) }}</h2>
    <p class="dim" style="margin-bottom: 24px;">
      {{ __( 'Paste your secret key from platform.openai.com. This powers AI title, meta, and content suggestions across the plugin.', 'seo-maestro' ) }}
    </p>

    <Field
      :label="__( 'OpenAI API key', 'seo-maestro' )"
      :hint="__( 'Get your key from platform.openai.com. Stored encrypted in this site\'s database.', 'seo-maestro' )"
    >
      <div style="position: relative; display: flex; align-items: center; gap: 8px;">
        <input
          v-model="localKey"
          :type="show ? 'text' : 'password'"
          class="input"
          placeholder="sk-…"
          style="flex: 1;"
          @input="emitKey"
        />
        <button type="button" class="btn btn--ghost btn--sm" @click="show = !show">
          {{ show ? __( 'Hide', 'seo-maestro' ) : __( 'Show', 'seo-maestro' ) }}
        </button>
      </div>

      <div
        v-if="testResult"
        :style="{
          color: testResult.success ? 'var(--green)' : 'var(--red)',
          fontSize: '12.5px',
          marginTop: '8px',
        }"
      >
        {{ testResult.message }}
      </div>
    </Field>

    <div style="display: flex; gap: 10px; margin-top: 28px; align-items: center;">
      <button
        class="btn btn--primary"
        :disabled="!localKey || saving"
        @click="saveAndContinue"
      >
        {{ saving ? __( 'Saving…', 'seo-maestro' ) : __( 'Save & continue', 'seo-maestro' ) }}
      </button>
      <button
        class="btn btn--ghost btn--sm"
        :disabled="!localKey || testing"
        @click="testKey"
      >
        {{ testing ? __( 'Testing…', 'seo-maestro' ) : __( 'Test key', 'seo-maestro' ) }}
      </button>
      <span style="margin-left: auto; display: flex; gap: 8px;">
        <button class="btn btn--ghost btn--sm" @click="emit('back')">{{ __( 'Back', 'seo-maestro' ) }}</button>
        <button class="btn btn--ghost btn--sm" @click="emit('skip')">{{ __( 'Skip for now', 'seo-maestro' ) }}</button>
      </span>
    </div>
  </div>
</template>

<script setup>
import { ref, watch } from 'vue'
import { __, sprintf } from '@wordpress/i18n'
import Field from '@/js/components/ui/Field.vue'
import api from '@/js/api'

const props = defineProps({
  apiKey: { type: String, default: '' },
})

const emit = defineEmits(['update:apiKey', 'next', 'back', 'skip'])

const localKey = ref(props.apiKey)
const show = ref(false)
const saving = ref(false)
const testing = ref(false)
const testResult = ref(null) // { success: bool, message: string } | null

watch(
  () => props.apiKey,
  (val) => {
    localKey.value = val
  }
)

function emitKey() {
  emit('update:apiKey', localKey.value)
}

function saveAndContinue() {
  emitKey()
  emit('next')
}

async function testKey() {
  testing.value = true
  testResult.value = null
  try {
    const { data } = await api.post('/settings/test-api-key', { api_key: localKey.value })
    testResult.value = {
      success: data.success,
      message: data.message || ( data.success ? __( 'Key is valid.', 'seo-maestro' ) : __( 'Key invalid.', 'seo-maestro' ) ),
    }
  } catch (e) {
    testResult.value = {
      success: false,
      message: e.response?.data?.message || __( 'Connection failed.', 'seo-maestro' ),
    }
  } finally {
    testing.value = false
  }
}
</script>
