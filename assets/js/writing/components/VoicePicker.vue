<template>
    <label class="voice-picker">
        <span class="voice-picker__label">{{ __( 'Voice', 'statute-seo' ) }}</span>
        <select
            class="select"
            :value="modelValue"
            :disabled="disabled || loading"
            :aria-busy="loading ? 'true' : 'false'"
            @change="$emit('update:modelValue', $event.target.value)"
        >
            <option value="">{{ defaultLabel }}</option>
            <option v-for="voice in voices" :key="voice.id" :value="voice.id">
                <!-- translators: %s: voice profile name -->
                {{ voice.is_default ? sprintf( __( '%s (default)', 'statute-seo' ), voice.name ) : voice.name }}
            </option>
        </select>
    </label>
</template>

<script setup>
/**
 * Statute SEO - Voice profile picker.
 *
 * A select that starts on the site's default voice. The empty value means
 * "use the default voice", so a run follows the default even when it changes
 * after the page loaded. Every writing feature uses this picker.
 *
 * @since 1.0.0
 */
import { computed, onMounted, ref } from 'vue'
import { __, sprintf } from '@wordpress/i18n'
import { listVoices } from '../voicesApi'

defineProps({
    // Chosen voice ID; empty for the default voice.
    modelValue: { type: String, default: '' },
    disabled: { type: Boolean, default: false },
})

defineEmits(['update:modelValue'])

const voices = ref([])
const loading = ref(true)

const defaultLabel = computed(() => (voices.value.length > 0 ? __( 'Default voice', 'statute-seo' ) : __( 'Default voice (no profiles yet)', 'statute-seo' )))

onMounted(async () => {
    try {
        voices.value = (await listVoices()).voices || []
    } catch (error) {
        voices.value = []
    } finally {
        loading.value = false
    }
})
</script>

<style scoped>
.voice-picker {
    display: flex;
    flex-direction: column;
    gap: 4px;
    font-size: 12.5px;
}
</style>
