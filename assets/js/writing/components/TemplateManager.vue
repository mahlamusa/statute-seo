<template>
    <div class="template-manager">
        <div v-if="!form" class="card">
            <div class="card__head">
                <div>
                    <h2 class="h2">{{ __( 'Custom templates', 'statute-seo' ) }}</h2>
                    <p class="dim template-manager__lead">
                        {{ __( 'Templates are writing tools of your own: a short form and instructions for the AI. Everyone who writes with AI on this site sees them beside the built-in tools, marked Custom.', 'statute-seo' ) }}
                    </p>
                </div>
                <button type="button" class="btn btn--accent btn--sm" :disabled="loading || templates.length >= max" @click="edit(null)">
                    {{ __( 'New template', 'statute-seo' ) }}
                </button>
            </div>
            <p v-if="loading" class="dim" role="status">{{ __( 'Loading templates…', 'statute-seo' ) }}</p>
            <p v-else-if="templates.length === 0" class="dim">{{ __( 'No templates yet.', 'statute-seo' ) }}</p>
            <table v-else class="table">
                <thead>
                    <tr>
                        <th scope="col">{{ __( 'Name', 'statute-seo' ) }}</th>
                        <th scope="col">{{ __( 'Category', 'statute-seo' ) }}</th>
                        <th scope="col">{{ __( 'Fields', 'statute-seo' ) }}</th>
                        <th scope="col"><span class="screen-reader-text">{{ __( 'Actions', 'statute-seo' ) }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="template in templates" :key="template.id">
                        <td>
                            <strong>{{ template.name }}</strong>
                            <div v-if="template.description" class="dim template-manager__desc">{{ template.description }}</div>
                        </td>
                        <td>{{ categoryLabel(template.category) }}</td>
                        <td>{{ template.fields.length }}</td>
                        <td class="template-manager__actions">
                            <button type="button" class="btn btn--ghost btn--sm" @click="edit(template)">{{ __( 'Edit', 'statute-seo' ) }}</button>
                            <template v-if="confirmId === template.id">
                                <button type="button" class="btn btn--sm template-manager__danger" @click="remove(template)">{{ __( 'Delete for good', 'statute-seo' ) }}</button>
                                <button type="button" class="btn btn--ghost btn--sm" @click="confirmId = 0">{{ __( 'Keep', 'statute-seo' ) }}</button>
                            </template>
                            <button v-else type="button" class="btn btn--ghost btn--sm" @click="confirmId = template.id">{{ __( 'Delete', 'statute-seo' ) }}</button>
                        </td>
                    </tr>
                </tbody>
            </table>
            <p v-if="status" class="dim template-manager__status" role="status">{{ status }}</p>
        </div>

        <form v-else class="card template-form" novalidate @submit.prevent="save">
            <div class="card__head">
                <h2 class="h2">{{ form.id ? __( 'Edit template', 'statute-seo' ) : __( 'New template', 'statute-seo' ) }}</h2>
            </div>

            <div class="template-form__grid">
                <label class="template-form__field">
                    <span>{{ __( 'Name', 'statute-seo' ) }} *</span>
                    <input v-model="form.name" type="text" class="input" maxlength="100" required />
                </label>
                <label class="template-form__field">
                    <span>{{ __( 'Category', 'statute-seo' ) }}</span>
                    <select v-model="form.category" class="select">
                        <option v-for="category in categories" :key="category.id" :value="category.id">{{ category.label }}</option>
                    </select>
                </label>
            </div>
            <label class="template-form__field">
                <span>{{ __( 'Description', 'statute-seo' ) }}</span>
                <input v-model="form.description" type="text" class="input" maxlength="300" />
            </label>

            <fieldset class="template-form__fields">
                <legend>{{ __( 'Form fields', 'statute-seo' ) }}</legend>
                <p class="dim template-form__hint">{{ __( 'What the writer fills in. Use a field in the instructions as {name}.', 'statute-seo' ) }}</p>
                <div v-for="(field, index) in form.fields" :key="index" class="template-form__row">
                    <label class="template-form__field">
                        <span>{{ __( 'Label', 'statute-seo' ) }}</span>
                        <input v-model="field.label" type="text" class="input" maxlength="120" @input="autoName(field)" />
                    </label>
                    <label class="template-form__field">
                        <span>{{ __( 'Placeholder name', 'statute-seo' ) }}</span>
                        <input v-model="field.name" type="text" class="input" maxlength="40" pattern="[a-z][a-z0-9_]*" @input="field.named = true" />
                    </label>
                    <label class="template-form__field">
                        <span>{{ __( 'Type', 'statute-seo' ) }}</span>
                        <select v-model="field.type" class="select">
                            <option value="text">{{ __( 'Short text', 'statute-seo' ) }}</option>
                            <option value="textarea">{{ __( 'Long text', 'statute-seo' ) }}</option>
                            <option value="select">{{ __( 'Choice', 'statute-seo' ) }}</option>
                        </select>
                    </label>
                    <label v-if="field.type === 'select'" class="template-form__field template-form__wide">
                        <span>{{ __( 'Choices, separated by commas (write value|label to show a different label)', 'statute-seo' ) }}</span>
                        <input v-model="field.options" type="text" class="input" />
                    </label>
                    <label class="template-form__field template-form__wide">
                        <span>{{ __( 'Help text', 'statute-seo' ) }}</span>
                        <input v-model="field.help" type="text" class="input" maxlength="300" />
                    </label>
                    <label class="template-form__check">
                        <input v-model="field.required" type="checkbox" /> {{ __( 'Required', 'statute-seo' ) }}
                    </label>
                    <button type="button" class="btn btn--ghost btn--sm" @click="form.fields.splice(index, 1)">
                        <!-- translators: %s: field label -->
                        <span class="screen-reader-text">{{ sprintf( __( 'Remove field %s', 'statute-seo' ), field.label ) }}</span>
                        <span aria-hidden="true">{{ __( 'Remove', 'statute-seo' ) }}</span>
                    </button>
                </div>
                <button type="button" class="btn btn--sm" :disabled="form.fields.length >= 10" @click="form.fields.push(emptyField())">
                    {{ __( 'Add field', 'statute-seo' ) }}
                </button>
            </fieldset>

            <label class="template-form__field">
                <span>{{ __( 'Instructions for the AI', 'statute-seo' ) }} *</span>
                <textarea
                    v-model="form.instructions"
                    class="input"
                    rows="6"
                    maxlength="4000"
                    required
                    :placeholder="__( 'For example: Write a friendly invitation to {event} for our customers.', 'statute-seo' )"
                />
            </label>
            <p v-if="placeholderNames.length" class="dim template-form__hint">
                {{ __( 'Placeholders:', 'statute-seo' ) }}
                <code v-for="name in placeholderNames" :key="name">{{ '{' + name + '}' }}</code>
            </p>
            <p class="dim template-form__hint">
                {{ __( 'Statute Cloud keeps its own safety and formatting rules; instructions cannot change them.', 'statute-seo' ) }}
            </p>

            <div class="template-form__grid">
                <VoicePicker v-model="form.voice_id" />
                <label class="template-form__field">
                    <span>{{ __( 'Default quality', 'statute-seo' ) }}</span>
                    <select v-model="form.tier" class="select">
                        <option value="standard">{{ __( 'Standard (fast)', 'statute-seo' ) }}</option>
                        <option value="premium">{{ __( 'Premium (best quality)', 'statute-seo' ) }}</option>
                    </select>
                </label>
            </div>

            <p v-if="formError" class="template-manager__error" role="alert">{{ formError }}</p>
            <div class="row template-form__buttons">
                <button type="submit" class="btn btn--accent" :disabled="saving">{{ saving ? __( 'Saving…', 'statute-seo' ) : __( 'Save template', 'statute-seo' ) }}</button>
                <button type="button" class="btn btn--ghost" :disabled="saving" @click="form = null">{{ __( 'Cancel', 'statute-seo' ) }}</button>
            </div>
        </form>
    </div>
</template>

<script setup>
/**
 * Statute SEO - Manage the site's custom writing templates (AI page, Templates tab).
 *
 * Lists the templates and creates, edits and deletes them: name, category,
 * description, form fields (short text, long text or a choice), the
 * instructions with `{field}` placeholders, the default voice and quality.
 * Shown to users with the Manage AI templates capability.
 *
 * @since 1.0.0
 */
import { computed, onMounted, ref } from 'vue'
import { __, sprintf } from '@wordpress/i18n'
import VoicePicker from './VoicePicker.vue'
import { emptyField, emptyTemplateForm, fieldNameFromLabel, formToTemplate, templateToForm, unknownPlaceholders } from '../templateForm'
import { createTemplate, deleteTemplate, listTemplates, listTools, updateTemplate } from '../toolsApi'

const templates = ref([])
const max = ref(100)
const loading = ref(true)
const status = ref('')
const confirmId = ref(0)
const form = ref(null)
const formError = ref('')
const saving = ref(false)
const cloudCategories = ref([])

const categories = computed(() => {
    const list = cloudCategories.value.filter((category) => category.id !== 'other')
    return [...list, { id: 'other', label: __( 'Other', 'statute-seo' ) }]
})
const placeholderNames = computed(() => (form.value ? formToTemplate(form.value).fields.map((field) => field.name).filter(Boolean) : []))

onMounted(async () => {
    try {
        const [saved, tools] = await Promise.all([listTemplates(), listTools().catch(() => ({ categories: [] }))])
        templates.value = saved.templates || []
        max.value = saved.max || 100
        cloudCategories.value = tools.categories || []
    } catch (error) {
        status.value = (error && error.message) || __( 'The templates could not be loaded.', 'statute-seo' )
    } finally {
        loading.value = false
    }
})

/**
 * The label of a category.
 *
 * @since 1.0.0
 *
 * @param {string} id Category ID.
 * @returns {string} Label.
 */
function categoryLabel(id) {
    const category = categories.value.find((item) => item.id === id)
    return category ? category.label : id
}

/**
 * Open the editor for a template, or for a new one.
 *
 * @since 1.0.0
 *
 * @param {Object|null} template Template, or null for a new one.
 * @returns {void}
 */
function edit(template) {
    status.value = ''
    formError.value = ''
    form.value = template ? templateToForm(template) : emptyTemplateForm()
    // Saved fields keep their names; a new field's name follows its label until the user types one.
    form.value.fields.forEach((field) => { field.named = true })
}

/**
 * Keep a field's placeholder name in step with its label until the user names it.
 *
 * @since 1.0.0
 *
 * @param {Object} field Field row.
 * @returns {void}
 */
function autoName(field) {
    if (!field.named) field.name = fieldNameFromLabel(field.label)
}

/**
 * Save the template in the editor.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function save() {
    formError.value = ''
    const body = formToTemplate(form.value)
    if (body.name === '') {
        formError.value = __( 'Give the template a name.', 'statute-seo' )
        return
    }
    if (body.instructions === '') {
        formError.value = __( 'Write the instructions for the AI.', 'statute-seo' )
        return
    }
    const unknown = unknownPlaceholders(body.instructions, body.fields)
    if (unknown.length > 0) {
        /* translators: %s: placeholder such as {product} */
        formError.value = sprintf( __( 'The instructions use %s, which is not one of the fields.', 'statute-seo' ), `{${unknown[0]}}` )
        return
    }

    saving.value = true
    try {
        const saved = form.value.id ? await updateTemplate(form.value.id, body) : await createTemplate(body)
        const others = templates.value.filter((template) => template.id !== saved.id)
        templates.value = [...others, saved].sort((a, b) => a.name.localeCompare(b.name))
        form.value = null
        status.value = __( 'Template saved.', 'statute-seo' )
    } catch (error) {
        formError.value = (error && error.message) || __( 'The template could not be saved. Try again.', 'statute-seo' )
    } finally {
        saving.value = false
    }
}

/**
 * Delete a template.
 *
 * @since 1.0.0
 *
 * @param {Object} template Template.
 * @returns {Promise<void>}
 */
async function remove(template) {
    confirmId.value = 0
    try {
        await deleteTemplate(template.id)
        templates.value = templates.value.filter((item) => item.id !== template.id)
        status.value = __( 'Template deleted.', 'statute-seo' )
    } catch (error) {
        status.value = (error && error.message) || __( 'The template could not be deleted. Try again.', 'statute-seo' )
    }
}
</script>

<style scoped>
.template-manager__lead {
    margin: 6px 0 0;
    font-size: 13px;
    max-width: 640px;
}
.template-manager__desc {
    font-size: 12px;
}
.template-manager__actions {
    white-space: nowrap;
    text-align: right;
}
.template-manager__danger {
    color: var(--red, #b42318);
}
.template-manager__status {
    margin-top: 12px;
    font-size: 12.5px;
}
.template-manager__error {
    color: var(--red, #b42318);
    font-size: 13px;
}
.template-form {
    max-width: 880px;
}
.template-form__grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 12px;
}
.template-form__field {
    display: flex;
    flex-direction: column;
    gap: 4px;
    margin-bottom: 12px;
    font-size: 12.5px;
    min-width: 0;
}
.template-form__fields {
    border: 1px solid var(--line, #e4e7ec);
    border-radius: 8px;
    padding: 12px;
    margin: 0 0 12px;
}
.template-form__row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
    gap: 8px;
    align-items: end;
    padding-bottom: 10px;
    margin-bottom: 10px;
    border-bottom: 1px dashed var(--line, #e4e7ec);
}
.template-form__wide {
    grid-column: 1 / -1;
}
.template-form__check {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 12.5px;
    margin-bottom: 12px;
}
.template-form__hint {
    font-size: 12px;
    margin: 0 0 10px;
}
.template-form__hint code {
    margin-left: 6px;
}
.template-form__buttons {
    gap: 8px;
}
.screen-reader-text {
    position: absolute;
    width: 1px;
    height: 1px;
    overflow: hidden;
    clip: rect(0 0 0 0);
    white-space: nowrap;
}
</style>
