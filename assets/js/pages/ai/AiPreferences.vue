<template>
    <section class="card ai-prefs">
        <div class="ai-prefs__head">
            <div>
                <div class="eyebrow">{{ __( 'AI preferences', 'statute-seo' ) }}</div>
                <p class="dim ai-prefs__lead">
                    {{ __( 'Used by title and description suggestions, keyword suggestions and readability analysis, so their results match your voice.', 'statute-seo' ) }}
                </p>
            </div>
            <button
                v-if="fields"
                type="button"
                class="btn btn--primary btn--sm"
                :disabled="saving || !dirty"
                @click="save"
            >
                {{ saving ? __( 'Saving…', 'statute-seo' ) : __( 'Save preferences', 'statute-seo' ) }}
            </button>
        </div>

        <p v-if="loading" class="dim">{{ __( 'Loading preferences…', 'statute-seo' ) }}</p>
        <p v-else-if="loadError" class="ai-prefs__error" role="alert">
            {{ __( 'Could not load the AI preferences.', 'statute-seo' ) }}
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
                    <textarea v-model="values[key]" class="input" rows="3" :aria-label="field.label" :placeholder="placeholders[key] || ''" />
                </Field>
                <Field v-else-if="field.type === 'integer'" :label="field.label" :hint="field.help || ''">
                    <input v-model.number="values[key]" type="number" class="input ai-prefs__number" :aria-label="field.label" />
                </Field>
                <Field v-else :label="field.label" :hint="field.help || ''">
                    <input v-model="values[key]" type="text" class="input" :aria-label="field.label" :placeholder="placeholders[key] || ''" />
                </Field>
            </template>
            <p v-if="saveError" class="ai-prefs__error" role="alert">{{ saveError }}</p>
        </template>
    </section>
</template>

<script setup>
/**
 * Statute SEO - AI preferences on the AI page.
 *
 * Edits the `content_ai` settings group (tone, language, audience, brand
 * voice, terms to use or avoid, suggestion count, length and the rest of the
 * group) through the settings REST route, rendering whatever fields the PHP
 * schema declares. Title and description suggestions, keyword suggestions
 * and readability analysis send these settings with each request; Optimize
 * does not use them.
 *
 * @since 1.0.0
 */
import { computed, onMounted, reactive, ref } from 'vue'
import { __ } from '@wordpress/i18n'
import { message } from 'ant-design-vue'
import Field from '@/js/components/ui/Field.vue'
import Toggle from '@/js/components/ui/Toggle.vue'
import api from '@/js/api'

const GROUP = 'content_ai'

const placeholders = {
    audience: __( 'e.g. small-business owners researching invoicing tools', 'statute-seo' ),
    brand_voice: __( 'e.g. Direct and technical. Lead with the benefit, never with adjectives.', 'statute-seo' ),
    required_terms: __( 'e.g. wholesale, B2B, distributor', 'statute-seo' ),
    avoid_terms: __( 'e.g. cheap, free trial, vendor-name-to-avoid', 'statute-seo' ),
}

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
        fields.value = (data.schema && data.schema[GROUP] && data.schema[GROUP].fields) || null
        applyValues((data.values && data.values[GROUP]) || {})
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
        const { data } = await api.post('/settings', { settings: { [GROUP]: { ...values } } })
        const stored = data && data.settings && data.settings.values && data.settings.values[GROUP]
        applyValues(stored || values)
        message.success(__( 'AI preferences saved.', 'statute-seo' ))
    } catch (err) {
        saveError.value = (err && err.response && err.response.data && err.response.data.message) || __( 'Could not save the AI preferences.', 'statute-seo' )
    } finally {
        saving.value = false
    }
}

onMounted(load)
</script>

<style scoped>
.ai-prefs__head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 8px;
}
.ai-prefs__lead {
    margin: 4px 0 0;
    font-size: 12.5px;
}
.ai-prefs__number {
    max-width: 120px;
}
.ai-prefs__error {
    color: var(--red);
    font-size: 12.5px;
}
</style>
