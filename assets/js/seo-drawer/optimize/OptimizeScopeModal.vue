<template>
    <div v-if="scope.open" class="osm-root">
        <div class="osm-scrim" @click="cancel" />
        <section
            ref="dialog"
            class="osm"
            role="dialog"
            aria-modal="true"
            aria-labelledby="statute-seo-osm-title"
            aria-describedby="statute-seo-osm-lead"
            @keydown="onKeydown"
        >
            <header class="osm__head">
                <div class="eyebrow">{{ __( 'AI optimize', 'statute-seo' ) }}</div>
                <h2 id="statute-seo-osm-title" class="osm__title">{{ title }}</h2>
                <p id="statute-seo-osm-lead" class="osm__lead">
                    {{ __( 'Choose what the AI may change. Only checks that fail in the chosen areas are sent, and you only pay for the ones the AI fixes.', 'statute-seo' ) }}
                </p>
            </header>

            <div v-if="loading" class="osm__status" role="status">
                <Icon name="refresh" :size="14" />
                {{ __( 'Checking the selected posts…', 'statute-seo' ) }}
            </div>
            <div v-else-if="loadError" class="osm__error" role="alert">{{ loadError }}</div>

            <template v-else>
                <div class="osm__presets">
                    <button type="button" class="btn btn--sm" @click="applyPreset">
                        {{ __( 'SEO meta only', 'statute-seo' ) }}
                    </button>
                    <button type="button" class="btn btn--sm btn--ghost" @click="selected = []">
                        {{ __( 'Clear', 'statute-seo' ) }}
                    </button>
                </div>

                <fieldset class="osm__fieldset">
                    <legend class="osm__legend">{{ __( 'What to optimize', 'statute-seo' ) }}</legend>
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
                </fieldset>

                <label v-if="missingFeatured.length" class="osm__group osm__option">
                    <input v-model="featuredImage" type="checkbox">
                    <span class="osm__group-label">
                        {{ __( 'Set a featured image if missing', 'statute-seo' ) }}
                        <span class="osm__hint">{{ featuredHint }}</span>
                    </span>
                </label>

                <div class="osm__summary" aria-live="polite">
                    <div>{{ postsLabel }}</div>
                    <div v-if="limited">{{ limitLabel }}</div>
                    <div v-if="notAudited > 0">{{ notAuditedLabel }}</div>
                    <div v-if="pricing" class="osm__cost">{{ costLabel }}</div>
                    <div v-else class="osm__muted">{{ __( 'Credit estimate unavailable.', 'statute-seo' ) }}</div>
                    <div v-if="balanceLabel" class="osm__muted">{{ balanceLabel }}</div>
                </div>
            </template>

            <div v-if="submitError" class="osm__error" role="alert">{{ submitError }}</div>

            <footer class="osm__foot">
                <button type="button" class="btn" :disabled="submitting" @click="cancel">
                    {{ __( 'Cancel', 'statute-seo' ) }}
                </button>
                <!-- Stays enabled while the request runs, so focus stays on it when the request fails. -->
                <button
                    ref="confirmButton"
                    type="button"
                    class="btn btn--accent"
                    :disabled="!canConfirm && !submitting"
                    :aria-busy="submitting ? 'true' : 'false'"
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
import { computed, nextTick, ref, watch } from 'vue'
import { __, _n, sprintf } from '@wordpress/i18n'
import Icon from '@/js/components/ui/Icon.vue'
import { ensureCloudContext, useCloudContext } from '@/js/cloud/cloudContext'
import { fetchOptimizePreview } from '../api'
import { OPTIMIZE_GROUPS, SEO_META_ONLY_GROUPS } from '../constants'
import { closeOptimizeScope, postCost, useOptimizeScope } from './useOptimizeScope'
import '@/css/z-index.css'

const FOCUSABLE = 'button:not([disabled]), input:not([disabled]), [href], [tabindex]:not([tabindex="-1"])'

const scope = useOptimizeScope()
const cloud = useCloudContext()

const dialog          = ref(null)
const confirmButton   = ref(null)
const loading         = ref(false)
const loadError       = ref('')
const submitting      = ref(false)
const submitError     = ref('')
const posts           = ref({})
const selected        = ref([])
const missingFeatured = ref([])
const featuredImage   = ref(false)
const limited         = ref(false)
const maxPosts        = ref(50)
const notAudited      = ref(0)

let returnFocus = null
// Bumped on every load, so a preview answered after the dialog closed or reopened is dropped.
let loadSeq = 0

// Optimize pricing Statute Cloud publishes on the account; null when it does not.
const pricing = computed(() => (cloud.pricing && cloud.pricing.optimize) || null)

const postCount = computed(() => scope.postIds.length)

const title = computed(() => (postCount.value === 1
    ? __( 'Optimize this post', 'statute-seo' )
    /* translators: %d: number of selected posts */
    : sprintf( _n( 'Optimize %d post', 'Optimize %d posts', postCount.value, 'statute-seo' ), postCount.value )))

// Failing checks per group, summed over the previewed posts.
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

// Posts in the batch window the user may not edit (the preview leaves them out, as it does posts not audited yet).
const notEditable = computed(() => Math.max(0, Math.min(postCount.value, maxPosts.value) - Object.keys(posts.value).length - notAudited.value))

const postsLabel = computed(() => {
    if (!selected.value.length) {
        return __( 'Pick at least one area to optimize.', 'statute-seo' )
    }
    const nothing = Object.keys(posts.value).length - postsToSend.value
    /* translators: %d: number of posts that will be sent */
    let label = sprintf( _n( '%d post will be optimized.', '%d posts will be optimized.', postsToSend.value, 'statute-seo' ), postsToSend.value )
    if (nothing > 0) {
        /* translators: %d: number of posts skipped */
        label += ' ' + sprintf( _n( '%d post has nothing to fix and is skipped.', '%d posts have nothing to fix and are skipped.', nothing, 'statute-seo' ), nothing )
    }
    if (notEditable.value > 0) {
        /* translators: %d: number of posts the user may not edit */
        label += ' ' + sprintf( _n( '%d post you cannot edit is skipped.', '%d posts you cannot edit are skipped.', notEditable.value, 'statute-seo' ), notEditable.value )
    }
    return label
})

/* translators: %d: maximum number of posts optimized at once */
const limitLabel = computed(() => sprintf( __( 'Only the first %d selected posts are optimized.', 'statute-seo' ), maxPosts.value ))

/* translators: %d: number of selected posts with no SEO audit yet */
const notAuditedLabel = computed(() => sprintf( _n( '%d post has no SEO audit yet and is skipped. An audit is now running in the background; optimize it again in a few minutes.', '%d posts have no SEO audit yet and are skipped. An audit is now running for them in the background; optimize them again in a few minutes.', notAudited.value, 'statute-seo' ), notAudited.value ))

/* translators: %d: estimated number of credits */
const costLabel = computed(() => sprintf( _n( 'Estimated cost: up to %d credit', 'Estimated cost: up to %d credits', credits.value, 'statute-seo' ), credits.value ))

const balanceLabel = computed(() => (typeof cloud.credit_balance === 'number'
    /* translators: %d: credits left on the account */
    ? sprintf( _n( 'You have %d credit left.', 'You have %d credits left.', cloud.credit_balance, 'statute-seo' ), cloud.credit_balance )
    : ''))

const featuredHint = computed(() => (postCount.value === 1
    ? __( 'Uses the first media library image in the post, after the AI changes are applied. Revert removes it again.', 'statute-seo' )
    /* translators: %d: number of selected posts without a featured image */
    : sprintf( _n( '%d selected post has none. Uses the first media library image in the post, after the AI changes are applied.', '%d selected posts have none. Uses the first media library image in each post, after the AI changes are applied.', missingFeatured.value.length, 'statute-seo' ), missingFeatured.value.length )))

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
 * Load the per-group counts for the posts and the cloud pricing when only cached data is known.
 *
 * Every area with a failing check starts ticked, so Optimize is ready to
 * run. An answer that arrives after the dialog closed or opened again is
 * dropped, so it never replaces the counts of a newer selection.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function load() {
    const seq = ++loadSeq
    loading.value = true
    loadError.value = ''
    submitError.value = ''
    selected.value = []
    posts.value = {}
    missingFeatured.value = []
    featuredImage.value = false
    limited.value = false
    notAudited.value = 0
    try {
        const [data] = await Promise.all([fetchOptimizePreview(scope.postIds, scope.bulk), ensureCloudContext()])
        if (seq !== loadSeq || !scope.open) return
        posts.value = data.posts || {}
        missingFeatured.value = Array.isArray(data.missing_featured_image) ? data.missing_featured_image : []
        limited.value = Boolean(data.limited)
        notAudited.value = Number(data.not_audited || 0)
        maxPosts.value = Number(data.max_posts || 50)
        selected.value = OPTIMIZE_GROUPS.filter((group) => failing.value[group.key] > 0).map((group) => group.key)
    } catch (err) {
        if (seq !== loadSeq || !scope.open) return
        loadError.value = err.message || __( 'Could not check the selected posts.', 'statute-seo' )
    } finally {
        if (seq === loadSeq) {
            loading.value = false
            await nextTick()
            focusFirst()
        }
    }
}

/**
 * Focusable elements inside the dialog.
 *
 * @returns {HTMLElement[]}
 */
function focusables() {
    return dialog.value ? Array.from(dialog.value.querySelectorAll(FOCUSABLE)) : []
}

/**
 * Move focus into the dialog.
 *
 * @returns {void}
 */
function focusFirst() {
    const first = focusables()[0]
    if (first) first.focus()
}

/**
 * Close on Escape and keep Tab focus inside the dialog.
 *
 * @param {KeyboardEvent} event Key event.
 * @returns {void}
 */
function onKeydown(event) {
    if (event.key === 'Escape') {
        event.preventDefault()
        event.stopPropagation()
        cancel()
        return
    }
    if (event.key !== 'Tab') return

    const items = focusables()
    if (!items.length) return
    const first = items[0]
    const last = items[items.length - 1]
    if (event.shiftKey && document.activeElement === first) {
        event.preventDefault()
        last.focus()
    } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault()
        first.focus()
    }
}

/**
 * Close the dialog and give focus back to whatever opened it.
 *
 * @returns {void}
 */
function close() {
    closeOptimizeScope()
    const target = returnFocus
    returnFocus = null
    if (target && typeof target.focus === 'function') {
        nextTick(() => target.focus())
    }
}

/**
 * Hand the chosen groups and options to the opener and close when it finishes.
 *
 * The options carry the previewed posts, the only ones the cost covers, and
 * how many selected posts were left out for lack of an audit.
 *
 * @returns {Promise<void>}
 */
async function confirm() {
    if (submitting.value || !canConfirm.value || typeof scope.onConfirm !== 'function') return
    submitting.value = true
    submitError.value = ''
    try {
        await scope.onConfirm(selected.value.slice(), {
            featuredImage: featuredImage.value && missingFeatured.value.length > 0,
            postIds: Object.keys(posts.value).map(Number),
            notAudited: notAudited.value,
        })
        close()
    } catch (err) {
        submitError.value = err.message || __( 'Optimization failed.', 'statute-seo' )
        if (confirmButton.value) confirmButton.value.focus()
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
    if (!submitting.value) close()
}

watch(() => scope.open, (open) => {
    if (open) {
        returnFocus = document.activeElement
        load()
        nextTick(focusFirst)
    }
})
</script>

<style scoped>
.osm-root {
    position: fixed;
    inset: 0;
    z-index: var(--statute-seo-z-dialog);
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
.osm__fieldset {
    border: 0;
    margin: 0;
    padding: 0;
    min-width: 0;
}
.osm__legend {
    font-size: 12px;
    font-weight: 600;
    color: var(--ink-2);
    margin-bottom: 6px;
    padding: 0;
}
.osm__hint {
    display: block;
    font-size: 12px;
    color: var(--ink-3);
    margin-top: 2px;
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
