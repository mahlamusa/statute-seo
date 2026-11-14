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

        <!-- Redirects: old URLs that send visitors to this page. Saved right
             away through the redirections routes, which need manage_options. -->
        <section v-if="canManageRedirects && store.objectUrl" class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Redirects', 'statute-seo' ) }}</div>
                    <h2 class="dh2">{{ __( 'Send old URLs to this page', 'statute-seo' ) }}</h2>
                </div>
            </div>
            <ul v-if="redirects.length > 0" class="redirect-list">
                <li v-for="row in redirects" :key="row.id" class="redirect-list__row">
                    <span class="redirect-list__source mono" :title="row.source_url">{{ row.source_url }}</span>
                    <span class="mono dim">{{ row.header_code }}</span>
                    <button
                        type="button"
                        class="btn btn--ghost btn--sm"
                        :disabled="deletingId === row.id"
                        @click="onDeleteRedirect(row.id)"
                    >{{ __( 'Delete', 'statute-seo' ) }}</button>
                </li>
            </ul>
            <div v-else-if="!loadingRedirects" class="hint">
                {{ __( 'No redirects point to this page yet.', 'statute-seo' ) }}
            </div>
            <Field
                :label="__( 'Old URL', 'statute-seo' )"
                :hint="__( 'A path on this site, such as /old-path/', 'statute-seo' )"
            >
                <input
                    v-model="oldUrl"
                    class="input mono"
                    type="text"
                    :placeholder="__( '/old-path/', 'statute-seo' )"
                    @keydown.enter.prevent="onAddRedirect"
                />
            </Field>
            <Field :label="__( 'Redirect type', 'statute-seo' )">
                <select v-model.number="redirectCode" class="select">
                    <option :value="301">301 — {{ __( 'Permanent', 'statute-seo' ) }}</option>
                    <option :value="302">302 — {{ __( 'Temporary', 'statute-seo' ) }}</option>
                </select>
            </Field>
            <div class="row">
                <button
                    type="button"
                    class="btn btn--sm"
                    :disabled="adding || !oldUrl.trim()"
                    @click="onAddRedirect"
                >{{ adding ? __( 'Adding…', 'statute-seo' ) : __( 'Add redirect', 'statute-seo' ) }}</button>
            </div>
            <div v-if="redirectError" class="drawer__error">{{ redirectError }}</div>
            <div class="hint">
                {{ __( 'Redirects are saved right away, without the Save button. Manage all redirects on the Redirections page.', 'statute-seo' ) }}
            </div>
        </section>
    </div>
</template>

<script setup>
import { ref, watch } from 'vue'
import { __ } from '@wordpress/i18n'
import { useDrawerStore } from '../store'
import { hasDirective, withDirective } from '../robots'
import { createRedirect, deleteRedirect, searchRedirects } from '../api'
import { isSameRedirectPath, redirectSearchText, redirectsTo, toRedirectPath } from '../redirects'
import Field  from '@/js/components/ui/Field.vue'
import Toggle from '@/js/components/ui/Toggle.vue'

const store = useDrawerStore()
const canonicalError = ref('')

const canManageRedirects = Boolean((window.statuteSeoDrawer || {}).canRedirect)
const redirects = ref([])
const loadingRedirects = ref(false)
const oldUrl = ref('')
const redirectCode = ref(301)
const adding = ref(false)
const deletingId = ref(0)
const redirectError = ref('')

/**
 * Load the active redirects that point to the page open in the drawer.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function loadRedirects() {
    redirects.value = []
    redirectError.value = ''
    const url = store.objectUrl
    if (!canManageRedirects || !url) {
        return
    }
    loadingRedirects.value = true
    try {
        const rows = await searchRedirects(redirectSearchText(url))
        if (url === store.objectUrl) {
            redirects.value = redirectsTo(rows, url)
        }
    } catch (e) {
        redirectError.value = e.message
    } finally {
        loadingRedirects.value = false
    }
}

/**
 * Create a redirect from the old URL typed in to this page.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function onAddRedirect() {
    const source = toRedirectPath(oldUrl.value)
    if (!source || adding.value) {
        return
    }
    if (isSameRedirectPath(source, toRedirectPath(store.objectUrl))) {
        redirectError.value = __( 'The old URL is the URL of this page.', 'statute-seo' )
        return
    }
    adding.value = true
    redirectError.value = ''
    try {
        const row = await createRedirect({
            source_url: source,
            target_url: store.objectUrl,
            header_code: redirectCode.value,
        })
        redirects.value = [...redirects.value, row]
        oldUrl.value = ''
    } catch (e) {
        redirectError.value = e.message
    } finally {
        adding.value = false
    }
}

/**
 * Delete a redirect that points to this page.
 *
 * @since 1.0.0
 *
 * @param {number} id Redirect ID.
 * @returns {Promise<void>}
 */
async function onDeleteRedirect(id) {
    deletingId.value = id
    redirectError.value = ''
    try {
        await deleteRedirect(id)
        redirects.value = redirects.value.filter((row) => row.id !== id)
    } catch (e) {
        redirectError.value = e.message
    } finally {
        deletingId.value = 0
    }
}

watch(() => store.objectUrl, loadRedirects, { immediate: true })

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

<style scoped>
.redirect-list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 6px;
}
.redirect-list__row {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 6px 10px;
    border: 1px solid var(--line);
    border-radius: 6px;
}
.redirect-list__source {
    flex: 1;
    min-width: 0;
    font-size: 12px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
</style>
