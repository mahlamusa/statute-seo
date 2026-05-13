<template>
    <div class="dtab">

        <!-- Schema type + stub fields -->
        <section class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Structured data', 'seo-maestro' ) }}</div>
                    <h2 class="dh2">{{ __( 'Tell Google what this page is', 'seo-maestro' ) }}</h2>
                </div>
            </div>
            <Field
                :label="__( 'Schema type', 'seo-maestro' )"
                :hint="__( 'Markup type for this content', 'seo-maestro' )"
            >
                <select
                    class="select"
                    :value="store.fields._seo_maestro_schema_type"
                    @change="store.update('_seo_maestro_schema_type', $event.target.value)"
                >
                    <option value="">{{ __( '— None —', 'seo-maestro' ) }}</option>
                    <option v-for="type in SCHEMA_TYPES" :key="type" :value="type">{{ type }}</option>
                </select>
            </Field>
            <Field
                :label="__( 'Article section', 'seo-maestro' )"
                :hint="__( 'The category this article belongs to', 'seo-maestro' )"
            >
                <input
                    class="input"
                    type="text"
                    :placeholder="__( 'e.g. Careers', 'seo-maestro' )"
                    disabled
                />
            </Field>
            <Field :label="__( 'Published date', 'seo-maestro' )">
                <input
                    class="input mono"
                    type="text"
                    placeholder="YYYY-MM-DD"
                    disabled
                />
            </Field>
            <Field :label="__( 'Author', 'seo-maestro' )">
                <input
                    class="input"
                    type="text"
                    :placeholder="__( 'Author name', 'seo-maestro' )"
                    disabled
                />
            </Field>
        </section>

        <!-- JSON-LD preview -->
        <section class="dcard dcard--code">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Output', 'seo-maestro' ) }}</div>
                    <h2 class="dh2">{{ __( 'JSON-LD preview', 'seo-maestro' ) }}</h2>
                </div>
                <div class="row">
                    <DotPill tone="green">
                        <Icon name="check" :size="10" />
                        {{ __( 'Valid', 'seo-maestro' ) }}
                    </DotPill>
                    <button
                        type="button"
                        class="btn btn--sm"
                        @click="copyJsonLd"
                    >
                        <Icon name="code" :size="11" />
                        {{ __( 'Copy', 'seo-maestro' ) }}
                    </button>
                </div>
            </div>
            <pre class="code" v-html="highlightedJsonLd" />
        </section>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { __ } from '@wordpress/i18n'
import { useDrawerStore } from '../store'
import DotPill from '@/js/components/ui/DotPill.vue'
import Field   from '@/js/components/ui/Field.vue'
import Icon    from '@/js/components/ui/Icon.vue'

const store = useDrawerStore()

const SCHEMA_TYPES = [
    'Article',
    'BlogPosting',
    'Product',
    'FAQ',
    'HowTo',
    'Recipe',
    'Event',
    'LocalBusiness',
]

const jsonLdObject = computed(() => {
    const type = store.fields._seo_maestro_schema_type || 'Article'
    const obj = {
        '@context': 'https://schema.org',
        '@type': type,
        name: store.fields._seo_maestro_title || store.objectLabel || '',
        description: store.fields._seo_maestro_meta_description || '',
    }
    if (store.objectUrl) obj.url = store.objectUrl
    return obj
})

const rawJsonLd = computed(() => JSON.stringify(jsonLdObject.value, null, 2))

/**
 * Produce HTML with syntax-highlight spans for the JSON-LD preview.
 * Keys get .c-kw, string values get .c-str.
 *
 * @returns {string}
 */
const highlightedJsonLd = computed(() => {
    return rawJsonLd.value.replace(
        /("(?:[^"\\]|\\.)*")(\s*:)?/g,
        (match, str, colon) => {
            if (colon) {
                return `<span class="c-kw">${str}</span>${colon}`
            }
            return `<span class="c-str">${str}</span>`
        },
    )
})

function copyJsonLd() {
    navigator.clipboard.writeText(rawJsonLd.value).catch(() => {})
}
</script>
