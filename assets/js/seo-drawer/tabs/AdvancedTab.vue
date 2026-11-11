<template>
    <div class="dtab">

        <!-- Indexing section -->
        <section class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Indexing', 'statute-seo' ) }}</div>
                    <h2 class="dh2">{{ __( 'How search engines see this page', 'statute-seo' ) }}</h2>
                </div>
            </div>
            <Field
                :label="__( 'Canonical URL', 'statute-seo' )"
                :hint="__( 'Leave blank to use page URL', 'statute-seo' )"
            >
                <input
                    class="input mono"
                    type="url"
                    :value="store.fields._statute_seo_canonical_url"
                    :placeholder="store.objectUrl || __( 'https://…', 'statute-seo' )"
                    @input="onCanonical( $event.target.value )"
                />
                <span v-if="canonicalError" style="color: var(--red); font-size: 12px;">
                    {{ canonicalError }}
                </span>
            </Field>
            <Field :label="__( 'Robots directives', 'statute-seo' )">
                <div class="rowcol">
                    <label class="check">
                        <input
                            type="checkbox"
                            :checked="hasDirective(store.fields._statute_seo_robots, 'noindex')"
                            @change="store.update('_statute_seo_robots', withDirective(store.fields._statute_seo_robots, 'noindex', $event.target.checked))"
                        />
                        <span>
                            <strong>noindex</strong>
                            <small>{{ __( 'Hide from search engines', 'statute-seo' ) }}</small>
                        </span>
                    </label>
                    <label class="check">
                        <input
                            type="checkbox"
                            :checked="hasDirective(store.fields._statute_seo_robots, 'nofollow')"
                            @change="store.update('_statute_seo_robots', withDirective(store.fields._statute_seo_robots, 'nofollow', $event.target.checked))"
                        />
                        <span>
                            <strong>nofollow</strong>
                            <small>{{ __( "Don't pass link equity", 'statute-seo' ) }}</small>
                        </span>
                    </label>
                </div>
            </Field>
        </section>

        <!-- On-page section -->
        <section class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'On-page', 'statute-seo' ) }}</div>
                    <h2 class="dh2">{{ __( 'Content signals', 'statute-seo' ) }}</h2>
                </div>
            </div>
            <Field
                :label="__( 'H1 tag', 'statute-seo' )"
                :hint="__( 'The on-page headline; usually matches the title', 'statute-seo' )"
            >
                <input
                    class="input"
                    type="text"
                    :value="store.fields._statute_seo_h1_tag"
                    :placeholder="__( 'Override the H1 (optional)', 'statute-seo' )"
                    @input="store.update('_statute_seo_h1_tag', $event.target.value)"
                />
            </Field>
            <Field
                :label="__( 'Geo target', 'statute-seo' )"
                :hint="__( 'Region this page is most relevant to', 'statute-seo' )"
            >
                <input
                    class="input"
                    type="text"
                    :value="store.fields._statute_seo_geo_target"
                    :placeholder="__( 'e.g. United States, California', 'statute-seo' )"
                    @input="store.update('_statute_seo_geo_target', $event.target.value)"
                />
            </Field>
            <Field
                :label="__( 'Pillar content', 'statute-seo' )"
                :hint="__( 'Mark hub pages so internal linking favours them', 'statute-seo' )"
            >
                <Toggle
                    :model-value="store.fields._statute_seo_pillar_content"
                    @update:model-value="store.update('_statute_seo_pillar_content', $event)"
                />
            </Field>
        </section>

        <!-- Redirects section (placeholder — disabled) -->
        <section class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Redirects', 'statute-seo' ) }}</div>
                    <h2 class="dh2">{{ __( 'If this URL changes', 'statute-seo' ) }}</h2>
                </div>
            </div>
            <Field :label="__( 'Old URL', 'statute-seo' )">
                <input
                    class="input mono"
                    type="text"
                    disabled
                    :placeholder="__( '/old-path/', 'statute-seo' )"
                />
            </Field>
            <Field :label="__( 'Redirect type', 'statute-seo' )">
                <select class="select" disabled>
                    <option>301 — {{ __( 'Permanent', 'statute-seo' ) }}</option>
                    <option>302 — {{ __( 'Temporary', 'statute-seo' ) }}</option>
                </select>
            </Field>
            <div class="hint">{{ __( 'Redirect management coming soon.', 'statute-seo' ) }}</div>
        </section>
    </div>
</template>

<script setup>
import { ref } from 'vue'
import { __ } from '@wordpress/i18n'
import { useDrawerStore } from '../store'
import { hasDirective, withDirective } from '../robots'
import Field  from '@/js/components/ui/Field.vue'
import Toggle from '@/js/components/ui/Toggle.vue'

const store = useDrawerStore()
const canonicalError = ref('')

function onCanonical(value) {
    store.update('_statute_seo_canonical_url', value)
    if (!value) {
        canonicalError.value = ''
        return
    }
    try {
        new URL(value)
        canonicalError.value = ''
    } catch {
        canonicalError.value = __( 'Please enter a valid URL.', 'statute-seo' )
    }
}
</script>
