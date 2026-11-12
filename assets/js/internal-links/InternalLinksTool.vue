<template>
    <div class="ilinks-tool">
        <p class="dim ilinks-tool__intro">
            {{ __( 'Pick a published post or page to get links from it to your other content. Nothing is added to the post until you insert a suggestion.', 'statute-seo' ) }}
        </p>

        <label class="ilinks-tool__label" for="statute-seo-ilinks-search">{{ __( 'Post or page', 'statute-seo' ) }}</label>
        <input
            id="statute-seo-ilinks-search"
            v-model="search"
            type="search"
            class="ilinks-tool__search"
            :placeholder="__( 'Search by title…', 'statute-seo' )"
            autocomplete="off"
            @input="onSearch"
        >
        <ul v-if="results.length" class="ilinks-tool__results" role="listbox">
            <li v-for="post in results" :key="post.id">
                <button
                    type="button"
                    :class="['ilinks-tool__result', post.id === selected?.id && 'is-selected']"
                    role="option"
                    :aria-selected="post.id === selected?.id ? 'true' : 'false'"
                    @click="select(post)"
                >
                    {{ post.title || __( '(no title)', 'statute-seo' ) }}
                </button>
            </li>
        </ul>
        <p v-if="searchError" class="ilinks-tool__error" role="alert">{{ searchError }}</p>

        <div v-if="selected" class="ilinks-tool__panel">
            <div class="ilinks-tool__selected">
                <strong>{{ selected.title }}</strong>
                <a :href="selected.url" target="_blank" rel="noopener noreferrer" class="dim">{{ __( 'View', 'statute-seo' ) }}</a>
            </div>
            <InternalLinksPanel :post-id="selected.id" />
        </div>
    </div>
</template>

<script setup>
/**
 * Statute SEO - Internal link suggestions tool on the AI page.
 *
 * Lets the user pick one of the site's posts or pages, then shows the same
 * suggestions panel as the editor drawer Links tab. Rendered by the AI page
 * tool grid, which passes the tool definition as the `tool` prop.
 *
 * @since 1.0.0
 */
import { ref } from 'vue'
import { __ } from '@wordpress/i18n'
import { cloudConfig } from '@/js/cloud/cloudContext'
import { withQuery } from '@/js/cloud/urls'
import InternalLinksPanel from './InternalLinksPanel.vue'
import { decodeEntities } from './api'

defineProps({
    // Tool definition from the AI tools registry.
    tool: { type: Object, default: null },
})

const search = ref('')
const results = ref([])
const selected = ref(null)
const searchError = ref('')

let timer = null
let run = 0

/**
 * Root of the WordPress REST API, derived from the plugin's REST URL.
 *
 * @returns {string} Root URL ending in a slash, or a query-style root.
 */
function restRoot() {
    const base = cloudConfig().restUrl || '/wp-json/statute-seo/v1/'
    return base.replace(/statute-seo\/v1\/?$/, '')
}

/**
 * Search the site's posts and pages by title.
 *
 * @param {string} term Search term.
 * @returns {Promise<void>}
 */
async function find(term) {
    const current = ++run
    searchError.value = ''
    const query = new URLSearchParams({ search: term, type: 'post', subtype: 'post,page', per_page: '10', _fields: 'id,title,url' })
    try {
        const res = await fetch(withQuery(`${restRoot()}wp/v2/search`, query), {
            credentials: 'same-origin',
            headers: { 'X-WP-Nonce': cloudConfig().nonce || '' },
        })
        const body = await res.json().catch(() => [])
        if (current !== run) return
        if (!res.ok) throw new Error(body && body.message)
        results.value = Array.isArray(body) ? body.map((post) => ({ id: Number(post.id), title: decodeEntities(post.title), url: post.url })) : []
    } catch (err) {
        if (current !== run) return
        results.value = []
        searchError.value = __( 'Could not search your posts.', 'statute-seo' )
    }
}

/**
 * Debounce the search as the user types.
 *
 * @returns {void}
 */
function onSearch() {
    window.clearTimeout(timer)
    const term = search.value.trim()
    if (term.length < 2) {
        run++
        results.value = []
        return
    }
    timer = window.setTimeout(() => find(term), 300)
}

/**
 * Show suggestions for a post.
 *
 * @param {Object} post Search result.
 * @returns {void}
 */
function select(post) {
    selected.value = post
    results.value = []
    search.value = post.title
}
</script>

<style scoped>
.ilinks-tool__intro {
    margin: 0 0 12px;
    font-size: 13px;
    line-height: 1.5;
}
.ilinks-tool__label {
    display: block;
    margin-bottom: 4px;
    font-size: 12px;
    font-weight: 600;
}
.ilinks-tool__search {
    width: 100%;
    max-width: 420px;
}
.ilinks-tool__results {
    list-style: none;
    margin: 6px 0 0;
    padding: 0;
    max-width: 420px;
    border: 1px solid rgba(0, 0, 0, 0.08);
    border-radius: 6px;
}
.ilinks-tool__result {
    display: block;
    width: 100%;
    padding: 8px 10px;
    border: 0;
    background: none;
    text-align: left;
    cursor: pointer;
}
.ilinks-tool__result:hover,
.ilinks-tool__result.is-selected {
    background: rgba(0, 0, 0, 0.04);
}
.ilinks-tool__error {
    margin: 8px 0 0;
    color: var(--red, #b42318);
    font-size: 12.5px;
}
.ilinks-tool__panel {
    margin-top: 16px;
}
.ilinks-tool__selected {
    display: flex;
    align-items: baseline;
    gap: 10px;
    margin-bottom: 10px;
}
</style>
