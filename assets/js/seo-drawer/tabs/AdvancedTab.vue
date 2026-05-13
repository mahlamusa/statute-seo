<template>
    <div class="dtab">

        <!-- Indexing section -->
        <section class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Indexing', 'seo-maestro' ) }}</div>
                    <h2 class="dh2">{{ __( 'How search engines see this page', 'seo-maestro' ) }}</h2>
                </div>
            </div>
            <Field
                :label="__( 'Canonical URL', 'seo-maestro' )"
                :hint="__( 'Leave blank to use page URL', 'seo-maestro' )"
            >
                <input
                    class="input mono"
                    type="url"
                    :value="store.fields._seo_maestro_canonical_url"
                    :placeholder="store.objectUrl || __( 'https://…', 'seo-maestro' )"
                    @input="onCanonical( $event.target.value )"
                />
                <span v-if="canonicalError" style="color: var(--red); font-size: 12px;">
                    {{ canonicalError }}
                </span>
            </Field>
            <Field :label="__( 'Robots directives', 'seo-maestro' )">
                <div class="rowcol">
                    <label class="check">
                        <input
                            type="checkbox"
                            :checked="store.fields._seo_maestro_robots_noindex"
                            @change="store.update('_seo_maestro_robots_noindex', $event.target.checked)"
                        />
                        <span>
                            <strong>noindex</strong>
                            <small>{{ __( 'Hide from search engines', 'seo-maestro' ) }}</small>
                        </span>
                    </label>
                    <label class="check">
                        <input
                            type="checkbox"
                            :checked="store.fields._seo_maestro_robots_nofollow"
                            @change="store.update('_seo_maestro_robots_nofollow', $event.target.checked)"
                        />
                        <span>
                            <strong>nofollow</strong>
                            <small>{{ __( "Don't pass link equity", 'seo-maestro' ) }}</small>
                        </span>
                    </label>
                </div>
            </Field>
        </section>

        <!-- On-page section -->
        <section class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'On-page', 'seo-maestro' ) }}</div>
                    <h2 class="dh2">{{ __( 'Content signals', 'seo-maestro' ) }}</h2>
                </div>
            </div>
            <Field
                :label="__( 'H1 tag', 'seo-maestro' )"
                :hint="__( 'The on-page headline; usually matches the title', 'seo-maestro' )"
            >
                <input
                    class="input"
                    type="text"
                    :value="store.fields._seo_maestro_h1_tag"
                    :placeholder="__( 'Override the H1 (optional)', 'seo-maestro' )"
                    @input="store.update('_seo_maestro_h1_tag', $event.target.value)"
                />
            </Field>
            <Field
                :label="__( 'Geo target', 'seo-maestro' )"
                :hint="__( 'Region this page is most relevant to', 'seo-maestro' )"
            >
                <input
                    class="input"
                    type="text"
                    :value="store.fields._seo_maestro_geo_target"
                    :placeholder="__( 'e.g. United States, California', 'seo-maestro' )"
                    @input="store.update('_seo_maestro_geo_target', $event.target.value)"
                />
            </Field>
            <Field
                :label="__( 'Pillar content', 'seo-maestro' )"
                :hint="__( 'Mark hub pages so internal linking favours them', 'seo-maestro' )"
            >
                <Toggle
                    :model-value="store.fields._seo_maestro_pillar_content"
                    @update:model-value="store.update('_seo_maestro_pillar_content', $event)"
                />
            </Field>
        </section>

        <!-- Redirects section (placeholder — disabled) -->
        <section class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Redirects', 'seo-maestro' ) }}</div>
                    <h2 class="dh2">{{ __( 'If this URL changes', 'seo-maestro' ) }}</h2>
                </div>
            </div>
            <Field :label="__( 'Old URL', 'seo-maestro' )">
                <input
                    class="input mono"
                    type="text"
                    disabled
                    :placeholder="__( '/old-path/', 'seo-maestro' )"
                />
            </Field>
            <Field :label="__( 'Redirect type', 'seo-maestro' )">
                <select class="select" disabled>
                    <option>301 — {{ __( 'Permanent', 'seo-maestro' ) }}</option>
                    <option>302 — {{ __( 'Temporary', 'seo-maestro' ) }}</option>
                </select>
            </Field>
            <div class="hint">{{ __( 'Redirect management coming soon.', 'seo-maestro' ) }}</div>
        </section>
    </div>
</template>

<script setup>
import { ref } from 'vue'
import { __ } from '@wordpress/i18n'
import { useDrawerStore } from '../store'
import Field  from '@/js/components/ui/Field.vue'
import Toggle from '@/js/components/ui/Toggle.vue'

const store = useDrawerStore()
const canonicalError = ref('')

function onCanonical(value) {
    store.update('_seo_maestro_canonical_url', value)
    if (!value) {
        canonicalError.value = ''
        return
    }
    try {
        new URL(value)
        canonicalError.value = ''
    } catch {
        canonicalError.value = __( 'Please enter a valid URL.', 'seo-maestro' )
    }
}
</script>
