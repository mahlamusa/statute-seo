<template>
    <div>
        <div class="sm-field">
            <label class="sm-field__label">{{ t('Schema Type') }}</label>
            <a-select
                :value="store.fields._seo_maestro_schema_type"
                style="width: 100%"
                :options="options"
                @update:value="store.update('_seo_maestro_schema_type', $event)"
            />
            <div class="sm-field__help">
                {{ t('Select the structured data type for this content.') }}
            </div>
        </div>

        <div v-if="schemaType">
            <label class="sm-field__label">{{ t('JSON-LD Preview') }}</label>
            <pre class="sm-schema-preview">{{ jsonLd }}</pre>
        </div>
        <a-empty
            v-else
            :description="t('Pick a schema type to see the JSON-LD preview.')"
        />
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { useDrawerStore } from '../store'
import { t } from '../i18n'

const store = useDrawerStore()
const config = window.seoMaestroDrawer || {}

const options = computed(
    () => config.schemaTypeOptions || [
        { label: 'None', value: '' },
        { label: 'Article', value: 'Article' },
        { label: 'Product', value: 'Product' },
    ],
)

const schemaType = computed(() => store.fields._seo_maestro_schema_type)

const jsonLd = computed(() => {
    if (!schemaType.value) return ''
    const obj = {
        '@context': 'https://schema.org',
        '@type': schemaType.value,
        name: store.fields._seo_maestro_title || store.objectLabel || '',
        description: store.fields._seo_maestro_meta_description || '',
    }
    if (store.objectUrl) obj.url = store.objectUrl
    return JSON.stringify(obj, null, 2)
})
</script>
