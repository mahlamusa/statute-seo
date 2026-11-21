<template>
    <div class="dtab">

        <!-- Schema type -->
        <section class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Structured data', 'statute-seo' ) }}</div>
                    <h2 class="dh2">{{ __( 'Tell Google what this page is', 'statute-seo' ) }}</h2>
                </div>
            </div>
            <Field
                :label="__( 'Schema type', 'statute-seo' )"
                :hint="__( 'Markup type for this content', 'statute-seo' )"
            >
                <select
                    class="select"
                    :value="store.schemaTypeEditable ? store.fields._statute_seo_schema_type : ''"
                    :disabled="!store.schemaTypeEditable"
                    @change="store.update('_statute_seo_schema_type', $event.target.value)"
                >
                    <option v-for="option in typeOptions" :key="option.value" :value="option.value">{{ option.label }}</option>
                </select>
            </Field>
            <div v-if="!store.schemaTypeEditable" class="hint">
                {{ __( 'Turn on the Rich Snippet module to pick a schema type for this post.', 'statute-seo' ) }}
            </div>
            <div class="hint">
                {{ __( 'Article and BlogPosting schema use the publish date and author of this post.', 'statute-seo' ) }}
            </div>
        </section>

        <!-- JSON-LD preview -->
        <section class="dcard dcard--code">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Output', 'statute-seo' ) }}</div>
                    <h2 class="dh2">{{ __( 'JSON-LD preview', 'statute-seo' ) }}</h2>
                </div>
                <div class="row">
                    <span v-if="jsonLd" :title="jsonLd.message">
                        <DotPill :tone="jsonLd.tone">
                            <Icon :name="jsonLd.icon" :size="10" />
                            {{ jsonLd.label }}
                        </DotPill>
                    </span>
                    <button
                        type="button"
                        class="btn btn--sm"
                        @click="copyJsonLd"
                    >
                        <Icon name="code" :size="11" />
                        {{ __( 'Copy', 'statute-seo' ) }}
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
import { jsonLdStatus } from '../schemaStatus'
import { buildJsonLdPreview, highlightJson } from '../schemaPreview'
import { schemaTypeOptions } from '../schemaType'
import { useTemplateResolver } from '../useTemplateResolver'
import DotPill from '@/js/components/ui/DotPill.vue'
import Field   from '@/js/components/ui/Field.vue'
import Icon    from '@/js/components/ui/Icon.vue'

const store = useDrawerStore()

// Result of the page audit's JSON-LD check on the published page; hidden until there is one.
const jsonLd = computed(() => jsonLdStatus(store.criteria))

// The empty option names the type the post takes without one of its own.
const typeOptions = computed(() => schemaTypeOptions(store))

const { resolveTemplate } = useTemplateResolver()

const jsonLdObject = computed(() => buildJsonLdPreview(store, resolveTemplate))

const rawJsonLd = computed(() => JSON.stringify(jsonLdObject.value, null, 2))

// Escaped and highlighted, so markup in a schema value shows as text.
const highlightedJsonLd = computed(() => highlightJson(rawJsonLd.value))

function copyJsonLd() {
    navigator.clipboard.writeText(rawJsonLd.value).catch(() => {})
}
</script>
