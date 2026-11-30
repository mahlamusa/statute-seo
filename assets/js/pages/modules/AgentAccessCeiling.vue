<template>
    <form class="agent-ceiling" @submit.prevent="save">
        <label class="agent-ceiling__label" for="statute-seo-agent-ceiling">{{ __( 'Max credits per agent call', 'statute-seo' ) }}</label>
        <div class="agent-ceiling__row">
            <input
                id="statute-seo-agent-ceiling"
                v-model="value"
                type="number"
                min="0"
                :max="MAX_CEILING"
                step="1"
                class="input agent-ceiling__input"
                :disabled="loading || saving"
                aria-describedby="statute-seo-agent-ceiling-help"
            />
            <button type="submit" class="btn btn--sm" :disabled="loading || saving || !dirty || parsed === null">
                {{ saving ? __( 'Saving…', 'statute-seo' ) : __( 'Save', 'statute-seo' ) }}
            </button>
        </div>
        <p id="statute-seo-agent-ceiling-help" class="dim agent-ceiling__help">
            {{ __( 'The most Statute Cloud credits one AI agent call may spend, whatever budget the agent asks for. 0 stops agents from spending credits.', 'statute-seo' ) }}
        </p>
        <p v-if="error" class="agent-ceiling__error" role="alert">{{ error }}</p>
    </form>
</template>

<script setup>
/**
 * Statute SEO - Max credits per agent call field on the AI Agent Access module card.
 *
 * @since 1.0.0
 */
import { computed, onMounted, ref } from 'vue'
import { __ } from '@wordpress/i18n'
import { message } from 'ant-design-vue'
import { DEFAULT_CEILING, MAX_CEILING, loadCeiling, parseCeiling, saveCeiling } from './agentAccess'

const value = ref(DEFAULT_CEILING)
const saved = ref(DEFAULT_CEILING)
const loading = ref(true)
const saving = ref(false)
const error = ref('')

const parsed = computed(() => parseCeiling(value.value))
const dirty = computed(() => parsed.value !== saved.value)

/**
 * Save the typed ceiling.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function save() {
    if (parsed.value === null) return
    saving.value = true
    error.value = ''
    try {
        saved.value = await saveCeiling(parsed.value)
        value.value = saved.value
        message.success(__( 'Settings saved.', 'statute-seo' ))
    } catch (e) {
        error.value = e?.response?.data?.message || __( 'Could not save this setting.', 'statute-seo' )
    } finally {
        saving.value = false
    }
}

onMounted(async () => {
    try {
        saved.value = await loadCeiling()
        value.value = saved.value
    } catch {
        error.value = __( 'Could not load this setting.', 'statute-seo' )
    } finally {
        loading.value = false
    }
})
</script>

<style scoped>
.agent-ceiling {
    display: flex;
    flex-direction: column;
    gap: 6px;
}
.agent-ceiling__label {
    font-size: 12.5px;
    font-weight: 500;
}
.agent-ceiling__row {
    display: flex;
    gap: 8px;
    align-items: center;
}
.agent-ceiling__input {
    max-width: 110px;
}
.agent-ceiling__help {
    margin: 0;
    font-size: 12px;
}
.agent-ceiling__error {
    margin: 0;
    color: var(--red);
    font-size: 12px;
}
</style>
