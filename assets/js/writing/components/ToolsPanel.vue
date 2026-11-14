<template>
    <div class="tools-panel">
        <ToolRunner
            v-if="selected"
            :key="selected.key"
            :entry="selected"
            :facts="facts"
            :post-id="postId"
            :can-insert="canInsert"
            :use-as-meta="useAsMeta"
            @back="selected = null"
            @saved="$emit('saved', $event)"
        />

        <template v-else>
            <label class="tools-panel__search">
                <span class="screen-reader-text">{{ __( 'Search the writing tools', 'statute-seo' ) }}</span>
                <input v-model="query" type="search" class="input" :placeholder="__( 'Search tools…', 'statute-seo' )" />
            </label>

            <p v-if="loading" class="dim tools-panel__note" role="status">{{ __( 'Loading the writing tools…', 'statute-seo' ) }}</p>
            <p v-else-if="loadError" class="dim tools-panel__note" role="alert">{{ loadError }}</p>
            <p v-else-if="!available" class="dim tools-panel__note" role="status">
                {{ __( 'The built-in writing tools are not available yet. Your custom templates still work.', 'statute-seo' ) }}
            </p>

            <section v-for="category in visible" :key="category.id" class="tools-panel__category">
                <h4 class="tools-panel__heading">{{ category.label }}</h4>
                <ul class="tools-panel__list">
                    <li v-for="entry in category.entries" :key="entry.key">
                        <button type="button" class="tools-panel__tool" @click="selected = entry">
                            <span class="tools-panel__name">
                                {{ entry.name }}
                                <span v-if="entry.kind === 'custom'" class="pill">{{ __( 'Custom', 'statute-seo' ) }}</span>
                            </span>
                            <span v-if="entry.description" class="dim tools-panel__desc">{{ entry.description }}</span>
                        </button>
                    </li>
                </ul>
            </section>

            <p v-if="!loading && library.length > 0 && visible.length === 0" class="dim tools-panel__note" role="status">
                {{ __( 'No tool matches your search.', 'statute-seo' ) }}
            </p>
        </template>
    </div>
</template>

<script setup>
/**
 * Statute SEO - The writing tools library.
 *
 * Lists the built-in tools (from Statute Cloud) and the site's custom
 * templates by category, with a search box; picking one opens its form in
 * {@see ToolRunner}. On a product, the Product tools come first and their
 * forms start with the product's facts. Used by the drawer Write tab and the
 * AI page Write tab.
 *
 * @since 1.0.0
 */
import { computed, onMounted, ref } from 'vue'
import { __ } from '@wordpress/i18n'
import ToolRunner from './ToolRunner.vue'
import { buildLibrary, filterLibrary } from '../toolLibrary'
import { listTools, productFacts } from '../toolsApi'

const props = defineProps({
    // Post the runs are for; 0 for none.
    postId: { type: Number, default: 0 },
    // Whether the post is a WooCommerce product, so its facts prefill the Product tools.
    isProduct: { type: Boolean, default: false },
    // Whether an editor is open to insert into.
    canInsert: { type: Boolean, default: false },
    // Sets the post's meta description, or null where there is none to set.
    useAsMeta: { type: Function, default: null },
})

defineEmits(['saved'])

const loading = ref(true)
const loadError = ref('')
const available = ref(true)
const library = ref([])
const facts = ref(null)
const query = ref('')
const selected = ref(null)

const visible = computed(() => filterLibrary(library.value, query.value))

onMounted(async () => {
    try {
        const [catalogue, product] = await Promise.all([
            listTools(),
            props.isProduct && props.postId > 0 ? productFacts(props.postId).catch(() => ({ product: null })) : Promise.resolve({ product: null }),
        ])
        available.value = Boolean(catalogue.available)
        facts.value = product.product || null
        const groups = buildLibrary(catalogue, { other: __( 'Other', 'statute-seo' ) })
        // On a product, the Product tools come first.
        library.value = facts.value ? [...groups.filter((group) => group.id === 'product'), ...groups.filter((group) => group.id !== 'product')] : groups
        if (catalogue.error === 'not_connected') loadError.value = __( 'Connect Statute Cloud to use the writing tools.', 'statute-seo' )
        else if (catalogue.error) loadError.value = __( 'The built-in writing tools could not be loaded from Statute Cloud. Try again in a few minutes; your custom templates still work.', 'statute-seo' )
    } catch (error) {
        loadError.value = (error && error.message) || __( 'The writing tools could not be loaded. Reload the page and try again.', 'statute-seo' )
    } finally {
        loading.value = false
    }
})
</script>

<style scoped>
.tools-panel__search {
    display: block;
    margin-bottom: 12px;
}
.tools-panel__search .input {
    width: 100%;
}
.tools-panel__note {
    font-size: 12.5px;
    margin: 0 0 12px;
}
.tools-panel__category {
    margin-bottom: 14px;
}
.tools-panel__heading {
    margin: 0 0 6px;
    font-size: 11.5px;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    color: var(--ink-3, #667085);
}
.tools-panel__list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
    gap: 6px;
}
.tools-panel__tool {
    display: flex;
    flex-direction: column;
    gap: 2px;
    width: 100%;
    text-align: left;
    padding: 8px 10px;
    border: 1px solid var(--border, #d0d5dd);
    border-radius: 6px;
    background: var(--surface, #fff);
    cursor: pointer;
    font: inherit;
}
.tools-panel__tool:hover,
.tools-panel__tool:focus-visible {
    border-color: var(--gold, #b8860b);
}
.tools-panel__name {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 13px;
    font-weight: 500;
}
.tools-panel__desc {
    font-size: 12px;
    line-height: 1.4;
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
