<template>
    <div class="og-defaults">
        <p class="dim og-defaults__lead">
            {{ __( 'Every social image created from the Social tab of the SEO panel uses these settings. Social images are free. Empty colours use the Statute Cloud defaults.', 'statute-seo' ) }}
        </p>

        <p v-if="loading" class="dim" role="status">{{ __( 'Loading…', 'statute-seo' ) }}</p>
        <p v-else-if="loadError" class="og-defaults__error" role="alert">
            {{ __( 'Could not load the social image settings.', 'statute-seo' ) }}
            <button type="button" class="btn btn--ghost btn--sm" @click="load">{{ __( 'Retry', 'statute-seo' ) }}</button>
        </p>

        <template v-else>
            <Field :label="__( 'Template', 'statute-seo' )" :hint="__( 'The template a post starts with on the plain branded background. Over the featured image or an AI background it starts with Overlay, the title on a darkened photo. Each post can pick another in the Social tab of the SEO panel.', 'statute-seo' )">
                <select v-model="values.template" class="select" :disabled="!canEdit" :aria-label="__( 'Template', 'statute-seo' )">
                    <option v-for="template in templates" :key="template" :value="template">{{ templateLabel(template) }}</option>
                </select>
            </Field>

            <Field v-for="color in COLORS" :key="color.key" :label="color.label">
                <div class="og-defaults__color">
                    <input
                        type="color"
                        :value="values[color.key] || color.fallback"
                        :disabled="!canEdit"
                        :aria-label="color.label"
                        @input="values[color.key] = $event.target.value"
                    />
                    <span class="mono dim">{{ values[color.key] || __( 'Default', 'statute-seo' ) }}</span>
                    <button
                        v-if="canEdit && values[color.key]"
                        type="button"
                        class="btn btn--ghost btn--sm"
                        @click="values[color.key] = ''"
                    >{{ __( 'Use default', 'statute-seo' ) }}</button>
                </div>
            </Field>

            <Field :label="__( 'Logo', 'statute-seo' )" :hint="__( 'Statute Cloud fetches the logo, so it must be reachable from the internet. A PNG, JPEG, WebP or GIF of at most 640 pixels and 1 MB; others are left out.', 'statute-seo' )">
                <select v-model="values.logo_source" class="select" :disabled="!canEdit" :aria-label="__( 'Logo', 'statute-seo' )">
                    <option value="theme">{{ __( 'Theme logo', 'statute-seo' ) }}</option>
                    <option value="custom">{{ __( 'Custom logo URL', 'statute-seo' ) }}</option>
                    <option value="none">{{ __( 'No logo', 'statute-seo' ) }}</option>
                </select>
            </Field>

            <Field
                v-if="values.logo_source === 'custom'"
                :label="__( 'Logo URL', 'statute-seo' )"
                :hint="__( 'A public PNG or JPG address, for example from the Media Library.', 'statute-seo' )"
            >
                <input
                    v-model.trim="values.logo_url"
                    type="url"
                    class="input"
                    placeholder="https://"
                    :disabled="!canEdit"
                    :aria-label="__( 'Logo URL', 'statute-seo' )"
                />
            </Field>

            <p v-if="!canEdit" class="dim og-defaults__note">{{ __( 'Only users who can manage Statute SEO settings can change these settings.', 'statute-seo' ) }}</p>
            <p v-if="saveError" class="og-defaults__error" role="alert">{{ saveError }}</p>

            <button v-if="canEdit" type="button" class="btn btn--primary btn--sm" :disabled="saving" @click="save">
                {{ saving ? __( 'Saving…', 'statute-seo' ) : __( 'Save', 'statute-seo' ) }}
            </button>
        </template>
    </div>
</template>

<script setup>
/**
 * Statute SEO - Site-wide social image settings, opened from the AI page tool card.
 *
 * Template, primary and secondary colour and logo (theme logo, custom logo
 * URL or no logo) used by every image the social image generator creates. Administrators can change them; other
 * users see them read-only. Receives the tool definition as `tool`.
 *
 * @since 1.0.0
 */
import { onMounted, reactive, ref } from 'vue'
import { __ } from '@wordpress/i18n'
import { message } from 'ant-design-vue'
import Field from '@/js/components/ui/Field.vue'
import { fetchOgImageDefaults, saveOgImageDefaults } from './api'

defineProps({
    // Tool definition from the AI tools registry.
    tool: { type: Object, default: null },
})

const COLORS = [
    { key: 'primary_color', label: __( 'Primary colour', 'statute-seo' ), fallback: '#0f2a47' },
    { key: 'secondary_color', label: __( 'Secondary colour', 'statute-seo' ), fallback: '#c9a227' },
]

const loading = ref(true)
const loadError = ref(false)
const saving = ref(false)
const saveError = ref('')
const canEdit = ref(false)
const templates = ref([])
const values = reactive({ template: '', primary_color: '', secondary_color: '', logo_source: 'theme', logo_url: '' })

/**
 * Readable name of a template.
 *
 * @since 1.0.0
 *
 * @param {string} template Template key.
 * @returns {string} Translated name.
 */
function templateLabel(template) {
    const labels = {
        gradient: __( 'Gradient', 'statute-seo' ),
        minimal: __( 'Minimal', 'statute-seo' ),
    }
    return labels[template] || template
}

/**
 * Copy a server answer into the form.
 *
 * @since 1.0.0
 *
 * @param {Object} data Defaults from the server.
 * @returns {void}
 */
function apply(data) {
    values.template = data.template || ''
    values.primary_color = data.primary_color || ''
    values.secondary_color = data.secondary_color || ''
    values.logo_source = data.logo_source || 'theme'
    values.logo_url = data.logo_url || ''
    canEdit.value = Boolean(data.can_edit)
    templates.value = Array.isArray(data.templates) ? data.templates : []
}

/**
 * Load the saved settings.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function load() {
    loading.value = true
    loadError.value = false
    try {
        apply(await fetchOgImageDefaults())
    } catch (err) {
        loadError.value = true
    } finally {
        loading.value = false
    }
}

/**
 * Save the settings; the server drops values Statute Cloud would refuse.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function save() {
    saving.value = true
    saveError.value = ''
    try {
        apply(await saveOgImageDefaults(values))
        message.success(__( 'Social image settings saved.', 'statute-seo' ))
    } catch (err) {
        saveError.value = (err && err.message) || __( 'Could not save the social image settings.', 'statute-seo' )
    } finally {
        saving.value = false
    }
}

onMounted(load)
</script>

<style scoped>
.og-defaults__lead {
    margin: 0 0 14px;
    font-size: 13px;
    line-height: 1.5;
}
.og-defaults__color {
    display: flex;
    align-items: center;
    gap: 10px;
}
.og-defaults__color input[type='color'] {
    width: 40px;
    height: 28px;
    padding: 0;
    border: 1px solid var(--line);
    border-radius: 4px;
    background: none;
}
.og-defaults__note {
    font-size: 12.5px;
}
.og-defaults__error {
    color: var(--red);
    font-size: 12.5px;
}
</style>
