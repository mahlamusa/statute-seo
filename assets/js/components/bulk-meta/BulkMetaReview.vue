<template>
    <div class="bmr">
        <div v-if="loading" class="bmr__muted" role="status">{{ __( 'Loading suggestions…', 'statute-seo' ) }}</div>
        <div v-else-if="loadError" class="bmr__error" role="alert">
            {{ loadError }}
            <button type="button" class="btn btn--ghost btn--sm" @click="load">{{ __( 'Retry', 'statute-seo' ) }}</button>
        </div>
        <p v-else-if="!items.length" class="bmr__muted">
            {{ __( 'No suggestions are waiting for review. Suggestions appear here as Statute Cloud finishes each post.', 'statute-seo' ) }}
        </p>

        <ul v-else class="bmr__list">
            <li v-for="item in items" :key="item.post_id" class="bmr__item">
                <div class="bmr__head">
                    <a v-if="item.edit_link" :href="item.edit_link" class="bmr__title">{{ item.title || fallbackTitle( item ) }}</a>
                    <span v-else class="bmr__title">{{ item.title || fallbackTitle( item ) }}</span>
                </div>

                <div v-for="field in fieldsOf( item )" :key="field.key" class="bmr__field">
                    <div class="bmr__label">{{ field.label }}</div>
                    <div class="bmr__current">
                        <span class="bmr__tag">{{ __( 'Now', 'statute-seo' ) }}</span>
                        {{ item.fields[ field.key ].current || __( '(empty)', 'statute-seo' ) }}
                    </div>
                    <label class="bmr__choice">
                        <span class="bmr__tag">{{ __( 'New', 'statute-seo' ) }}</span>
                        <select v-model.number="choices[ item.post_id ][ field.key ]" class="select" :aria-label="choiceLabel( item, field )">
                            <option v-for="(option, index) in item.fields[ field.key ].options" :key="index" :value="index">{{ option }}</option>
                            <option :value="-1">{{ __( 'Keep the current value', 'statute-seo' ) }}</option>
                        </select>
                    </label>
                </div>

                <div v-if="errors[ item.post_id ]" class="bmr__error" role="alert">{{ errors[ item.post_id ] }}</div>

                <div class="bmr__actions">
                    <button type="button" class="btn btn--sm" :disabled="busy[ item.post_id ]" @click="reject( item )">
                        {{ __( 'Reject', 'statute-seo' ) }}
                    </button>
                    <button type="button" class="btn btn--accent btn--sm" :disabled="busy[ item.post_id ]" @click="accept( item )">
                        <Icon name="check" :size="12" />
                        {{ __( 'Accept', 'statute-seo' ) }}
                    </button>
                </div>
            </li>
        </ul>
    </div>
</template>

<script setup>
/**
 * Statute SEO - Review list for bulk titles and descriptions.
 *
 * One row per post with suggestions: the current value of each field next
 * to the AI suggestions that pass the field's audit checks, and Accept or
 * Reject for the post. Accept writes the chosen suggestion of each field
 * (or keeps a field as it is); Reject drops the post's suggestions. Emits
 * `changed` after a post was decided.
 *
 * @since 1.0.0
 */
import { onMounted, reactive, ref } from 'vue'
import { __, sprintf } from '@wordpress/i18n'
import Icon from '@/js/components/ui/Icon.vue'
import { acceptSuggestion, bulkMetaFieldOptions, fetchSuggestions, rejectSuggestion } from '@/js/bulk-meta/bulkMeta'

const emit = defineEmits(['changed'])

const FIELD_LABELS = bulkMetaFieldOptions()

const items = ref([])
const loading = ref(false)
const loadError = ref('')
const choices = reactive({})
const busy = reactive({})
const errors = reactive({})

/**
 * The fields a post has suggestions for, in display order.
 *
 * @param {Object} item Review item.
 * @returns {Array<{key: string, label: string}>}
 */
function fieldsOf(item) {
    return FIELD_LABELS.filter((field) => item.fields && item.fields[field.key])
}

/**
 * Label for a post without a title.
 *
 * @param {Object} item Review item.
 * @returns {string}
 */
function fallbackTitle(item) {
    /* translators: %d: post ID */
    return sprintf( __( 'Post #%d', 'statute-seo' ), item.post_id )
}

/**
 * Accessible name of a field's suggestion picker, naming the post.
 *
 * @param {Object}                       item  Review item.
 * @param {{key: string, label: string}} field Field.
 * @returns {string}
 */
function choiceLabel(item, field) {
    /* translators: 1: field name, for example SEO title, 2: post title */
    return sprintf( __( '%1$s for %2$s', 'statute-seo' ), field.label, item.title || fallbackTitle( item ) )
}

/**
 * Load the suggestions, choosing the first suggestion of every field.
 *
 * @returns {Promise<void>}
 */
async function load() {
    loading.value = true
    loadError.value = ''
    try {
        const data = await fetchSuggestions()
        items.value = Array.isArray(data.items) ? data.items : []
        items.value.forEach((item) => {
            choices[item.post_id] = {}
            fieldsOf(item).forEach((field) => { choices[item.post_id][field.key] = 0 })
        })
    } catch (err) {
        loadError.value = err.message || __( 'Could not load the suggestions.', 'statute-seo' )
    } finally {
        loading.value = false
    }
}

/**
 * Run a decision for a post and drop it from the list when it succeeds.
 *
 * @param {Object}   item   Review item.
 * @param {Function} action Request to send.
 * @returns {Promise<void>}
 */
async function decide(item, action) {
    busy[item.post_id] = true
    errors[item.post_id] = ''
    try {
        await action()
        items.value = items.value.filter((other) => other.post_id !== item.post_id)
        emit('changed', item.post_id)
    } catch (err) {
        errors[item.post_id] = err.message || __( 'That did not work. Try again.', 'statute-seo' )
    } finally {
        busy[item.post_id] = false
    }
}

/**
 * Write the chosen suggestions of a post.
 *
 * @param {Object} item Review item.
 * @returns {Promise<void>}
 */
function accept(item) {
    return decide(item, () => acceptSuggestion(item.post_id, choices[item.post_id] || {}))
}

/**
 * Drop a post's suggestions.
 *
 * @param {Object} item Review item.
 * @returns {Promise<void>}
 */
function reject(item) {
    return decide(item, () => rejectSuggestion(item.post_id))
}

defineExpose({ load })

onMounted(load)
</script>

<style scoped>
.bmr__list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 10px;
}
.bmr__item {
    border: 1px solid var(--line);
    border-radius: var(--radius);
    padding: 10px 12px;
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.bmr__title {
    font-weight: 600;
    font-size: 13px;
    color: var(--ink);
}
.bmr__field {
    display: flex;
    flex-direction: column;
    gap: 4px;
    font-size: 13px;
}
.bmr__label {
    font-size: 12px;
    font-weight: 600;
    color: var(--ink-2);
}
.bmr__current {
    color: var(--ink-3);
}
.bmr__choice {
    display: flex;
    align-items: center;
    gap: 8px;
}
.bmr__choice .select {
    flex: 1;
    min-width: 0;
}
.bmr__tag {
    display: inline-block;
    min-width: 34px;
    font-size: 11px;
    text-transform: uppercase;
    color: var(--ink-3);
}
.bmr__actions {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
}
.bmr__muted {
    font-size: 13px;
    color: var(--ink-3);
}
.bmr__error {
    font-size: 13px;
    color: var(--red);
}
</style>
