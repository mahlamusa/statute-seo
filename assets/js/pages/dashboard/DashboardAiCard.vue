<template>
    <section class="dash-ai" :aria-label="__( 'AI', 'statute-seo' )">
        <p v-if="callbackError" class="card dash-ai__notice dash-ai__error" role="alert">{{ callbackError }}</p>

        <div v-if="cloud.unreachable" class="card dash-ai__notice" role="status">
            {{ __( 'Statute Cloud is unreachable right now. Try again in a few minutes.', 'statute-seo' ) }}
        </div>

        <div v-else-if="!cloud.connected" class="card dash-ai__connect">
            <div>
                <h2 class="h2 dash-ai__title">{{ __( 'Connect Statute Cloud for free', 'statute-seo' ) }}</h2>
                <p class="dim dash-ai__lead">
                    {{ __( 'AI runs on Statute Cloud. Connect this site to write missing meta descriptions, fix failed SEO checks and use every AI tool.', 'statute-seo' ) }}
                </p>
                <CloudPricingNote />
                <HubSyncNote v-if="cloud.can_connect" />
                <p v-if="connectError" class="dash-ai__error" role="alert">{{ connectError }}</p>
            </div>
            <button
                v-if="cloud.can_connect"
                type="button"
                class="btn btn--accent"
                :disabled="connecting"
                @click="connect"
            >
                <Icon :name="connecting ? 'refresh' : 'plug'" :size="13" />
                {{ __( 'Connect Statute Cloud', 'statute-seo' ) }}
            </button>
            <p v-else class="dim">{{ __( 'Ask a site administrator to connect Statute Cloud.', 'statute-seo' ) }}</p>
        </div>

        <div v-else class="dash-ai__grid">
            <AiCreditMeter />

            <div class="card dash-ai__actions">
                <div class="card__head">
                    <div>
                        <div class="eyebrow">{{ __( 'AI', 'statute-seo' ) }}</div>
                        <h2 class="h2 dash-ai__heading">{{ __( 'Fix it with AI', 'statute-seo' ) }}</h2>
                    </div>
                    <a v-if="canManageAi || canRun" class="btn btn--sm btn--ghost" :href="aiPageUrl">
                        {{ __( 'All AI tools', 'statute-seo' ) }} <Icon name="arrow-right" :size="11" />
                    </a>
                </div>
                <p v-if="cloud.plan" class="dim dash-ai__plan">
                    {{ sprintf(
                        /* translators: %s: Statute Cloud plan name, for example Solo */
                        __( '%s plan', 'statute-seo' ),
                        planLabel( cloud.plan ),
                    ) }}
                </p>

                <div v-if="canRun" class="dash-ai__action">
                    <div>
                        <div class="dash-ai__action-title">{{ __( 'Write missing descriptions', 'statute-seo' ) }}</div>
                        <div class="dim dash-ai__action-desc">{{ missingMetaLabel }}</div>
                    </div>
                    <AiActionButton
                        :label="__( 'Write descriptions', 'statute-seo' )"
                        action="generate_meta"
                        icon="wand"
                        small
                        :disabled="!missingMeta"
                        :run="openBulkMetaTool"
                    />
                </div>

                <div v-if="canRun" class="dash-ai__action">
                    <div>
                        <div class="dash-ai__action-title">{{ __( 'Optimize low-score posts', 'statute-seo' ) }}</div>
                        <div class="dim dash-ai__action-desc">{{ lowScoreDescription }}</div>
                    </div>
                    <AiActionButton
                        :label="__( 'Optimize', 'statute-seo' )"
                        :busy-label="__( 'Finding posts…', 'statute-seo' )"
                        icon="bolt"
                        small
                        :disabled="!lowScore"
                        :run="optimizeLowScore"
                        @error="onError"
                    />
                </div>

                <p v-if="actionError" class="dash-ai__error" role="alert">{{ actionError }}</p>
            </div>
        </div>
    </section>
</template>

<script setup>
/**
 * Statute SEO - AI card on the Dashboard.
 *
 * Not connected, it offers Statute Cloud with a link to the public pricing
 * page (nothing is asked of Statute Cloud before connecting) and the Connect button,
 * which returns to the Dashboard. Connected, it shows the credit meter of
 * the AI page, the plan and two priced actions that open the existing
 * flows: Write missing descriptions opens the bulk titles and descriptions
 * tool on the AI page, and Optimize low-score posts opens the optimize scope
 * modal for the published posts scoring under 40. The scope modal and the
 * Connect and credits dialogs are the ones the editor drawer app mounts on
 * the Dashboard.
 *
 * @since 1.0.0
 */
import { computed, onMounted, ref } from 'vue'
import { __, _n, sprintf } from '@wordpress/i18n'
import { message } from 'ant-design-vue'
import Icon from '@/js/components/ui/Icon.vue'
import AiActionButton from '@/js/components/ai/AiActionButton.vue'
import AiCreditMeter from '@/js/pages/ai/AiCreditMeter.vue'
import { planLabel } from '@/js/pages/ai/aiCatalog'
import CloudPricingNote from '@/js/components/ai/CloudPricingNote.vue'
import HubSyncNote from '@/js/components/ai/HubSyncNote.vue'
import { actionCost, ensureCloudContext, startCloudConnect, useCloudContext } from '@/js/cloud/cloudContext'
import { BULK_META_TOOL_ID, aiToolUrl, canRunOptimizerTools } from '@/js/cloud/aiTools'
import { takeConnectCallback } from '@/js/cloud/connectCallback'
import { openPostsOptimize } from '@/js/seo-drawer/optimize/openOptimize'
import { fetchLowScorePostIds, lowScoreLabel, perPostLabel } from './dashboardAi'

const props = defineProps({
    // Published posts without a meta description.
    missingMeta: { type: Number, default: 0 },
    // Published posts scoring under 40.
    lowScore: { type: Number, default: 0 },
})

const cloud = useCloudContext()
const adminUrl = (window.statuteSeoConfig && window.statuteSeoConfig.adminUrl) || '/wp-admin/'
const aiPageUrl = `${adminUrl}admin.php?page=statute-seo-ai`

const connecting = ref(false)
const connectError = ref('')
const callbackError = ref('')
const actionError = ref('')

const canRun = canRunOptimizerTools()
// The AI tools grid, where All AI tools and Write missing descriptions lead, is on the AI page Overview for users with the
// settings permission and on its Tools tab for users who may run the AI actions.
const canManageAi = Boolean(((window.statuteSeoConfig || {}).currentUser || {}).canManageAi)

const missingMetaLabel = computed(() => {
    /* translators: %d: number of posts without a meta description */
    const count = sprintf( _n( '%d post has no meta description.', '%d posts have no meta description.', props.missingMeta, 'statute-seo' ), props.missingMeta )
    const price = perPostLabel(actionCost(cloud, 'generate_meta'))
    return price ? `${count} ${price}.` : count
})

const lowScoreDescription = computed(() => lowScoreLabel(props.lowScore, cloud.pricing && cloud.pricing.optimize))

/**
 * Start connecting; the browser leaves the page on success.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function connect() {
    connecting.value = true
    connectError.value = ''
    try {
        await startCloudConnect()
    } catch (err) {
        connectError.value = __( 'Could not start the Statute Cloud connection.', 'statute-seo' )
        connecting.value = false
    }
}

/**
 * Open the bulk titles and descriptions tool on the AI page.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function openBulkMetaTool() {
    window.location.href = aiToolUrl(adminUrl, BULK_META_TOOL_ID)
}

/**
 * Open the optimize scope modal for the low-score posts.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 * @throws {Error} When the posts cannot be loaded.
 */
async function optimizeLowScore() {
    actionError.value = ''
    const postIds = await fetchLowScorePostIds()
    if (!postIds.length) {
        message.info(__( 'No published post scores under 40 right now.', 'statute-seo' ))
        return
    }
    openPostsOptimize(postIds, (result) => {
        const queued = Number((result && result.queued) || 0)
        /* translators: %d: number of posts queued */
        message.success(sprintf( _n( '%d post queued for AI optimize. Follow its progress on the Posts list.', '%d posts queued for AI optimize. Follow their progress on the Posts list.', queued, 'statute-seo' ), queued ))
    })
}

/**
 * Show an error no Connect or credits dialog handled.
 *
 * @since 1.0.0
 *
 * @param {Error} err Error from the action.
 * @returns {void}
 */
function onError(err) {
    actionError.value = (err && err.message) || __( 'Request failed. Try again.', 'statute-seo' )
}

onMounted(() => {
    const result = takeConnectCallback()
    if (result && result.error) {
        callbackError.value = result.error
    } else if (result) {
        message.success(__( 'Connected to Statute Cloud.', 'statute-seo' ))
    }
    ensureCloudContext()
})
</script>

<style scoped>
.dash-ai {
    margin-bottom: 22px;
}
.dash-ai__notice {
    font-size: 13.5px;
    margin-bottom: 12px;
}
.dash-ai__error {
    color: var(--red);
    font-size: 13px;
    margin: 8px 0 0;
}
.dash-ai__connect {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 24px;
    flex-wrap: wrap;
}
.dash-ai__title {
    margin: 10px 0 6px;
}
.dash-ai__lead {
    margin: 0;
    max-width: 620px;
    font-size: 13.5px;
    line-height: 1.55;
}
.dash-ai__grid {
    display: grid;
    grid-template-columns: minmax(0, 2fr) minmax(0, 3fr);
    gap: 22px;
    align-items: start;
}
.dash-ai__heading {
    margin-top: 4px;
}
.dash-ai__plan {
    margin: 0 0 6px;
    font-size: 12.5px;
}
.dash-ai__action {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    padding: 12px 0;
    border-top: 1px solid var(--line);
}
.dash-ai__action-title {
    font-weight: 500;
    color: var(--ink);
}
.dash-ai__action-desc {
    font-size: 12.5px;
    margin-top: 2px;
}
@media screen and (max-width: 960px) {
    .dash-ai__grid {
        grid-template-columns: minmax(0, 1fr);
    }
}
/* Phones: the button goes under the action text, and its label, cost and balance wrap. */
@media screen and (max-width: 600px) {
    .dash-ai__action {
        flex-wrap: wrap;
    }
    .dash-ai__action :deep(.ai-action) {
        flex-wrap: wrap;
        justify-content: flex-start;
        max-width: 100%;
        white-space: normal;
        text-align: left;
    }
}
</style>
