<template>
    <section v-if="postId && !cloud.unreachable" class="dcard">
        <div class="dcard__head">
            <div>
                <div class="eyebrow">{{ __( 'Rank tracking', 'statute-seo' ) }}</div>
                <h2 class="dh2">{{ __( 'Google positions', 'statute-seo' ) }}</h2>
                <p class="dim" style="margin-top: 6px; font-size: 13px; line-height: 1.5;">
                    {{ __( 'Where the tracked keywords of this post rank, checked once a day by Statute Cloud.', 'statute-seo' ) }}
                </p>
                <p v-if="usageLabel" class="dim post-rank__note">{{ usageLabel }}</p>
            </div>
        </div>

        <div v-if="!cloud.connected" class="post-rank__notice" role="status">
            <p>{{ __( 'Connect this site to Statute Cloud to track where this post ranks on Google.', 'statute-seo' ) }}</p>
            <button v-if="cloud.can_connect" type="button" class="btn btn--sm btn--accent" @click="openConnectDialog()">
                {{ __( 'Connect Statute Cloud', 'statute-seo' ) }}
            </button>
            <p v-else class="dim">{{ __( 'Ask a site administrator to connect Statute Cloud.', 'statute-seo' ) }}</p>
        </div>
        <p v-else-if="loading" class="dim post-rank__note">{{ __( 'Loading positions…', 'statute-seo' ) }}</p>
        <p v-else-if="errorText" class="post-rank__note post-rank__error" role="alert">{{ errorText }}</p>
        <template v-else>
            <div v-if="planNotice" class="post-rank__notice" role="status">
                <p>{{ planNotice.text }}</p>
                <button type="button" class="btn btn--sm btn--accent" @click="openPlanDialog">{{ planNotice.button }}</button>
            </div>
            <p v-if="cloudErrorText && !planGated" class="post-rank__note" role="status">{{ cloudErrorText }}</p>
            <p v-else-if="!overview.cloud_error && rows.length && !overview.data_available" class="dim post-rank__note" role="status">
                {{ __( 'Rank data is not available yet. The first positions appear after the next daily check.', 'statute-seo' ) }}
            </p>

            <ul v-if="rows.length" class="post-rank__list">
                <li v-for="row in rows" :key="row.keyword" class="post-rank__row">
                    <span class="post-rank__keyword">{{ row.keyword }}</span>
                    <Spark v-if="row.history.length > 1" :data="historyPoints(row.history)" :w="80" :h="22" />
                    <span class="mono post-rank__position" :title="__( 'Position', 'statute-seo' )">
                        {{ typeof row.current_position === 'number' ? '#' + row.current_position : '—' }}
                    </span>
                    <RankDelta :delta="row.delta" />
                </li>
            </ul>

            <p v-if="untracked.length" class="dim post-rank__note">
                {{ untrackedLabel }}
                <a v-if="canTrack && trackUrl" :href="trackUrl">{{ __( 'Track them on the AI page', 'statute-seo' ) }}</a>
            </p>
            <p v-else-if="!rows.length" class="dim post-rank__note">
                {{ __( 'Add focus keywords to this post to track where it ranks.', 'statute-seo' ) }}
            </p>
        </template>
    </section>
</template>

<script setup>
/**
 * Statute SEO - Google positions of a post, in the editor drawer AI tab.
 *
 * Lists the post's tracked keywords (those added for the post and its
 * tracked focus keywords) with their current position, change and history,
 * and names the focus keywords that are not tracked yet, with a link to the
 * rank tracking tool on the AI page for users who may track keywords.
 * Shows how many keywords the site tracks against the plan's keyword limit
 * and, once the limit is reached or when the plan cannot track keywords, a
 * notice that opens the plan dialog to subscribe or upgrade.
 * Read only. While the site is not connected to Statute Cloud it offers to
 * connect instead, and it is hidden while Statute Cloud is unreachable.
 *
 * @since 1.0.0
 */
import { computed, ref, watch } from 'vue'
import { __, sprintf } from '@wordpress/i18n'
import Spark from '@/js/components/ui/Spark.vue'
import RankDelta from '@/js/components/rank-tracking/RankDelta.vue'
import { useCloudContext } from '@/js/cloud/cloudContext'
import { openConnectDialog, openCreditsDialog } from '@/js/cloud/cloudDialogs'
import { handleCloudError } from '@/js/cloud/handleCloudError'
import {
    RANK_RANGES,
    fetchPostRankings,
    historyPoints,
    keywordLimit,
    keywordLimitReachedCopy,
    keywordLimitState,
    keywordUsageLabel,
    rankPlanGateCopy,
    rankTrackingAvailable,
} from '@/js/cloud/rankTracking'

const props = defineProps({
    postId: { type: Number, default: 0 },
})

const cloud = useCloudContext()
const canTrack = rankTrackingAvailable()

const overview = ref({ keywords: [], count: 0, data_available: false, cloud_error: null, untracked_focus_keywords: [] })
const loading = ref(false)
const errorText = ref('')

const rows = computed(() => (Array.isArray(overview.value.keywords) ? overview.value.keywords : []))
const untracked = computed(() => (Array.isArray(overview.value.untracked_focus_keywords) ? overview.value.untracked_focus_keywords : []))
const trackUrl = computed(() => (cloud.urls && cloud.urls.connect) || '')

const limit = computed(() => keywordLimit(cloud))
const limitState = computed(() => keywordLimitState(overview.value.count, limit.value))
const usageLabel = computed(() => (limitState.value === 'below' || limitState.value === 'reached' ? keywordUsageLabel(overview.value.count, limit.value) : ''))

const planGated = computed(() => {
    const error = overview.value.cloud_error
    return (Boolean(error) && error.code === 'plan_required') || limitState.value === 'none'
})

const planNotice = computed(() => {
    const error = overview.value.cloud_error
    if (planGated.value) return rankPlanGateCopy(cloud)
    if (!error && limitState.value === 'reached') return keywordLimitReachedCopy(cloud, limit.value)
    return null
})

const cloudErrorText = computed(() => {
    const error = overview.value.cloud_error
    if (!error) return ''
    return error.message || __( 'Statute Cloud could not load the positions.', 'statute-seo' )
})

/* translators: %s: comma separated focus keywords */
const untrackedLabel = computed(() => sprintf( __( 'Not tracked yet: %s.', 'statute-seo' ), untracked.value.join(', ') ))

/**
 * Open the plan dialog to subscribe or upgrade.
 *
 * A plan gate from Statute Cloud goes through the cloud error handler, which
 * keeps the plan it requires.
 *
 * @returns {void}
 */
function openPlanDialog() {
    const error = overview.value.cloud_error
    if (error && error.code === 'plan_required' && handleCloudError(error)) return
    openCreditsDialog({ code: 'plan_required', message: planNotice.value.text, current_plan: cloud.plan || null })
}

/**
 * Load the post's positions.
 *
 * @returns {Promise<void>}
 */
async function load() {
    if (!cloud.connected || !props.postId) return
    loading.value = true
    errorText.value = ''
    try {
        overview.value = await fetchPostRankings(props.postId, RANK_RANGES[0])
    } catch (err) {
        errorText.value = (err && err.message) || __( 'Could not load the positions.', 'statute-seo' )
    } finally {
        loading.value = false
    }
}

watch(() => [props.postId, cloud.connected], load, { immediate: true })
</script>

<style scoped>
.post-rank__note {
    font-size: 12px;
    margin: 8px 0 0;
}
.post-rank__notice {
    margin: 8px 0 0;
    padding: 10px 12px;
    border: 1px solid var(--line, #e4e4e7);
    border-radius: 6px;
    font-size: 12.5px;
}
.post-rank__notice p {
    margin: 0 0 8px;
}
.post-rank__error {
    color: var(--red);
}
.post-rank__list {
    list-style: none;
    margin: 0;
    padding: 0;
}
.post-rank__row {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 6px 0;
    border-bottom: 1px solid var(--line, #e4e4e7);
    font-size: 13px;
}
.post-rank__keyword {
    flex: 1 1 auto;
    min-width: 0;
    overflow-wrap: anywhere;
}
.post-rank__position {
    min-width: 36px;
    text-align: right;
}
</style>
