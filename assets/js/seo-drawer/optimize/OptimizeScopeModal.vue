<template>
    <div v-if="scope.open" class="osm-root">
        <div class="osm-scrim" @click="cancel" />
        <section
            class="osm"
            role="dialog"
            aria-modal="true"
            aria-labelledby="statute-seo-osm-title"
        >
            <header class="osm__head">
                <div class="eyebrow">{{ __( 'AI optimize', 'statute-seo' ) }}</div>
                <h2 id="statute-seo-osm-title" class="osm__title">{{ title }}</h2>
                <p class="osm__lead">
                    {{ __( 'Choose what the AI may change. Only checks that fail in the chosen areas are sent, so you only pay for what needs fixing.', 'statute-seo' ) }}
                </p>
            </header>

            <div v-if="loading" class="osm__status">
                <Icon name="refresh" :size="14" />
                {{ __( 'Checking the selected posts…', 'statute-seo' ) }}
            </div>
            <div v-else-if="loadError" class="osm__error">{{ loadError }}</div>

            <template v-else>
                <div class="osm__presets">
                    <button type="button" class="btn btn--sm" @click="applyPreset">
                        {{ __( 'SEO meta only', 'statute-seo' ) }}
                    </button>
                    <button type="button" class="btn btn--sm btn--ghost" @click="selected = []">
                        {{ __( 'Clear', 'statute-seo' ) }}
                    </button>
                </div>

                <ul class="osm__groups">
                    <li v-for="group in OPTIMIZE_GROUPS" :key="group.key">
                        <label :class="['osm__group', !failing[group.key] && 'is-empty']">
                            <input
                                v-model="selected"
                                type="checkbox"
                                :value="group.key"
                                :disabled="!failing[group.key]"
                            >
                            <span class="osm__group-label">{{ group.label }}</span>
                            <span class="osm__group-count">{{ countLabel( group.key ) }}</span>
                        </label>
                    </li>
                </ul>

                <div class="osm__summary">
                    <div>{{ postsLabel }}</div>
                    <div v-if="pricing" class="osm__cost">{{ costLabel }}</div>
                    <div v-else class="osm__muted">{{ __( 'Credit estimate unavailable.', 'statute-seo' ) }}</div>
                </div>
            </template>

            <div v-if="submitError" class="osm__error">{{ submitError }}</div>

            <footer class="osm__foot">
                <button type="button" class="btn" :disabled="submitting" @click="cancel">
                    {{ __( 'Cancel', 'statute-seo' ) }}
                </button>
                <button
                    type="button"
                    class="btn btn--accent"
                    :disabled="!canConfirm"
                    @click="confirm"
                >
                    <Icon :name="submitting ? 'refresh' : 'bolt'" :size="12" />
                    {{ submitting ? __( 'Optimizing…', 'statute-seo' ) : __( 'Optimize', 'statute-seo' ) }}
                </button>
            </footer>
        </section>
    </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { __, _n, sprintf } from '@wordpress/i18n'
import Icon from '@/js/components/ui/Icon.vue'
import { fetchOptimizePreview } from '../api'
import { OPTIMIZE_GROUPS, SEO_META_ONLY_GROUPS } from '../constants'
import { closeOptimizeScope, postCost, useOptimizeScope } from './useOptimizeScope'

const scope = useOptimizeScope()

const loading     = ref(false)
const loadError   = ref('')
const submitting  = ref(false)
const submitError = ref('')
const posts       = ref({})
const pricing     = ref(null)
const selected    = ref([])

const postCount = computed(() => scope.postIds.length)

const title = computed(() => (postCount.value === 1
    ? __( 'Optimize this post', 'statute-seo' )
    /* translators: %d: number of selected posts */
    : sprintf( __( 'Optimize %d posts', 'statute-seo' ), postCount.value )))

// Failing checks per group, summed over the selected posts.
const failing = computed(() => {
    const totals = {}
    OPTIMIZE_GROUPS.forEach((group) => { totals[group.key] = 0 })
    Object.values(posts.value).forEach((counts) => {
        OPTIMIZE_GROUPS.forEach((group) => { totals[group.key] += Number(counts[group.key] || 0) })
    })
    return totals
})

// Selected failing checks per post; posts with none are skipped.
const checksPerPost = computed(() => Object.values(posts.value).map((counts) => (
    selected.value.reduce((sum, key) => sum + Number(counts[key] || 0), 0)
)))

const postsToSend = computed(() => checksPerPost.value.filter((checks) => checks > 0).length)

const credits = computed(() => checksPerPost.value.reduce((sum, checks) => sum + postCost(pricing.value, checks), 0))

const canConfirm = computed(() => !loading.value && !submitting.value && postsToSend.value > 0)

const postsLabel = computed(() => {
    if (!selected.value.length) {
        return __( 'Pick at least one area to optimize.', 'statute-seo' )
    }
    const skipped = postCount.value - postsToSend.value
    /* translators: %d: number of posts that will be sent */
    let label = sprintf( _n( '%d post will be optimized.', '%d posts will be optimized.', postsToSend.value, 'statute-seo' ), postsToSend.value )
    if (skipped > 0) {
        /* translators: %d: number of posts skipped */
        label += ' ' + sprintf( _n( '%d post has nothing to fix and is skipped.', '%d posts have nothing to fix and are skipped.', skipped, 'statute-seo' ), skipped )
    }
    return label
})

/* translators: %d: estimated number of credits */
const costLabel = computed(() => sprintf( _n( 'Estimated cost: %d credit', 'Estimated cost: %d credits', credits.value, 'statute-seo' ), credits.value ))

/**
 * Label for a group's failing-check count.
 *
 * @param {string} key Group key.
 * @returns {string}
 */
function countLabel(key) {
    const count = failing.value[key]
    if (!count) {
        return __( 'Nothing to fix', 'statute-seo' )
    }
    /* translators: %d: number of failing checks */
    return sprintf( _n( '%d failing check', '%d failing checks', count, 'statute-seo' ), count )
}

/**
 * Select the "SEO meta only" preset (only groups with something to fix).
 *
 * @returns {void}
 */
function applyPreset() {
    selected.value = SEO_META_ONLY_GROUPS.filter((key) => failing.value[key] > 0)
}

/**
 * Load the per-group counts and pricing for the posts.
 *
 * @returns {Promise<void>}
 */
async function load() {
    loading.value = true
    loadError.value = ''
    submitError.value = ''
    selected.value = []
    posts.value = {}
    pricing.value = null
    try {
        const data = await fetchOptimizePreview(scope.postIds)
        posts.value = data.posts || {}
        pricing.value = data.pricing || null
    } catch (err) {
        loadError.value = err.message || __( 'Could not check the selected posts.', 'statute-seo' )
    } finally {
        loading.value = false
    }
}

/**
 * Hand the chosen groups to the opener and close when it finishes.
 *
 * @returns {Promise<void>}
 */
async function confirm() {
    if (!canConfirm.value || typeof scope.onConfirm !== 'function') return
    submitting.value = true
    submitError.value = ''
    try {
        await scope.onConfirm(selected.value.slice())
        closeOptimizeScope()
    } catch (err) {
        submitError.value = err.message || __( 'Optimization failed.', 'statute-seo' )
    } finally {
        submitting.value = false
    }
}

/**
 * Close without optimizing.
 *
 * @returns {void}
 */
function cancel() {
    if (!submitting.value) closeOptimizeScope()
}

watch(() => scope.open, (open) => { if (open) load() })
</script>

<style scoped>
.osm-root {
    position: fixed;
    inset: 0;
    z-index: 100001;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 16px;
}
.osm-scrim {
    position: absolute;
    inset: 0;
    background: color-mix(in oklab, var(--ink) 38%, transparent);
}
.osm {
    position: relative;
    width: 100%;
    max-width: 480px;
    max-height: calc(100vh - 32px);
    overflow-y: auto;
    background: var(--surface);
    color: var(--ink);
    border: 1px solid var(--line);
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow-lg);
    padding: 20px;
    display: flex;
    flex-direction: column;
    gap: 14px;
}
.osm__title {
    margin: 4px 0 0;
    font-family: var(--serif);
    font-size: 20px;
    color: var(--ink);
}
.osm__lead {
    margin: 6px 0 0;
    font-size: 13px;
    line-height: 1.5;
    color: var(--ink-2);
}
.osm__presets {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}
.osm__groups {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 6px;
}
.osm__group {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 8px 10px;
    border: 1px solid var(--line);
    border-radius: var(--radius);
    font-size: 13px;
    cursor: pointer;
}
.osm__group.is-empty {
    cursor: default;
    color: var(--ink-3);
}
.osm__group-label {
    flex: 1;
}
.osm__group-count {
    font-size: 12px;
    color: var(--ink-3);
}
.osm__summary {
    font-size: 13px;
    display: flex;
    flex-direction: column;
    gap: 4px;
}
.osm__cost {
    font-weight: 600;
}
.osm__muted,
.osm__status {
    font-size: 13px;
    color: var(--ink-3);
}
.osm__error {
    font-size: 13px;
    color: var(--red);
}
.osm__foot {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
}
</style>
