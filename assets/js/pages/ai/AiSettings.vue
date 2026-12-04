<template>
    <section class="card ai-settings">
        <div class="ai-settings__head">
            <div>
                <div class="eyebrow">{{ title || __( 'AI settings', 'statute-seo' ) }}</div>
                <p class="dim ai-settings__lead">
                    {{ lead || __( 'How many suggestions title and description tools return, how they handle them, and how long Content AI history is kept. Tone, audience and words to use or avoid come from your default voice profile.', 'statute-seo' ) }}
                </p>
            </div>
            <button
                v-if="fields"
                type="button"
                class="btn btn--primary btn--sm"
                :disabled="saving || !dirty"
                @click="save"
            >
                {{ saving ? __( 'Saving…', 'statute-seo' ) : __( 'Save settings', 'statute-seo' ) }}
            </button>
        </div>

        <p v-if="loading" class="dim">{{ __( 'Loading settings…', 'statute-seo' ) }}</p>
        <p v-else-if="loadError" class="ai-settings__error" role="alert">
            {{ __( 'Could not load these settings.', 'statute-seo' ) }}
            <button type="button" class="btn btn--ghost btn--sm" @click="load">{{ __( 'Retry', 'statute-seo' ) }}</button>
        </p>

        <template v-else-if="fields">
            <template v-for="(field, key) in fields" :key="key">
                <Field v-if="field.type === 'boolean'" :label="field.label" :hint="field.help || ''">
                    <Toggle v-model="values[key]" :aria-label="field.label" />
                </Field>
                <Field v-else-if="field.type === 'select'" :label="field.label" :hint="field.help || ''">
                    <select v-model="values[key]" class="select" :aria-label="field.label">
                        <option v-for="opt in (field.options || [])" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
                    </select>
                </Field>
                <Field v-else-if="field.type === 'textarea'" :label="field.label" :hint="field.help || ''">
                    <textarea v-model="values[key]" class="input" rows="3" :aria-label="field.label" />
                </Field>
                <Field v-else-if="field.type === 'integer'" :label="field.label" :hint="field.help || ''">
                    <input v-model.number="values[key]" type="number" class="input ai-settings__number" :aria-label="field.label" />
                </Field>
                <Field v-else :label="field.label" :hint="field.help || ''">
                    <input v-model="values[key]" type="text" class="input" :maxlength="field.max_length || undefined" :aria-label="field.label" />
                </Field>
            </template>
            <p v-if="saveError" class="ai-settings__error" role="alert">{{ saveError }}</p>
        </template>
    </section>
</template>

<script setup>
/**
 * Statute SEO - AI settings on the AI page.
 *
 * Edits a settings group through the settings REST route, rendering
 * whatever fields the PHP schema declares. By default the `content_ai`
 * group (creativity, suggestion count, output length, emoji, the bulk and
 * on-publish titles and descriptions switches, and the Content AI history
 * retention); the voice (tone, audience, style notes, words to use or
 * avoid) is not in it: it comes from the voice profiles. The AI page also
 * shows it for the `ai_images` group, the house style of AI images, and,
 * to administrators only, the `hub` group, the Send daily site stats to
 * the Hub switch.
 *
 * @since 1.0.0
 */
import { computed, onMounted, reactive, ref } from 'vue'
import { __ } from '@wordpress/i18n'
import { message } from 'ant-design-vue'
import Field from '@/js/components/ui/Field.vue'
import Toggle from '@/js/components/ui/Toggle.vue'
import api from '@/js/api'

const props = defineProps({
    // Settings group to edit.
    group: { type: String, default: 'content_ai' },
    // Card title; "AI settings" when empty.
    title: { type: String, default: '' },
    // Card introduction; the Content AI one when empty.
    lead: { type: String, default: '' },
})

// Fields with site-wide effects need manage_options: other users neither see nor send them.
const config = window.statuteSeoConfig || {}
const adminOnlyFields = config.currentUser?.canManageSiteWide ? [] : ((config.adminOnlySettingsFields || {})[props.group] || [])

const fields = ref(null)
const values = reactive({})
const saved = ref('')
const loading = ref(true)
const loadError = ref(false)
const saving = ref(false)
const saveError = ref('')

const dirty = computed(() => JSON.stringify(values) !== saved.value)

/**
 * Copy a group's stored values over the schema defaults.
 *
 * @since 1.0.0
 *
 * @param {Object} stored Stored values of the group.
 * @returns {void}
 */
function applyValues(stored) {
    Object.keys(fields.value || {}).forEach((key) => {
        values[key] = stored && stored[key] !== undefined && stored[key] !== null ? stored[key] : fields.value[key].default
    })
    saved.value = JSON.stringify(values)
}

/**
 * Load the group's schema and values.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function load() {
    loading.value = true
    loadError.value = false
    try {
        const { data } = await api.get('/settings')
        const schemaFields = (data.schema && data.schema[props.group] && data.schema[props.group].fields) || null
        fields.value = schemaFields && Object.fromEntries(Object.entries(schemaFields).filter(([key]) => !adminOnlyFields.includes(key)))
        applyValues((data.values && data.values[props.group]) || {})
        loadError.value = !fields.value
    } catch (err) {
        loadError.value = true
    } finally {
        loading.value = false
    }
}

/**
 * Save the group.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function save() {
    saving.value = true
    saveError.value = ''
    try {
        const { data } = await api.post('/settings', { settings: { [props.group]: { ...values } } })
        const stored = data && data.settings && data.settings.values && data.settings.values[props.group]
        applyValues(stored || values)
        message.success(__( 'Settings saved.', 'statute-seo' ))
    } catch (err) {
        saveError.value = (err && err.response && err.response.data && err.response.data.message) || __( 'Could not save these settings.', 'statute-seo' )
    } finally {
        saving.value = false
    }
}

onMounted(load)
</script>

<style scoped>
.ai-settings__head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 8px;
}
.ai-settings__lead {
    margin: 4px 0 0;
    font-size: 12.5px;
}
.ai-settings__number {
    max-width: 120px;
}
.ai-settings__error {
    color: var(--red);
    font-size: 12.5px;
}
</style>
