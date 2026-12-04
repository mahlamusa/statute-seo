<template>
    <AppTopbar :breadcrumb-current="__( 'AI', 'statute-seo' )" />

    <div class="page ai-page">
        <header class="ai-page__head">
            <div class="kicker"><Icon name="spark" :size="14" /> {{ __( 'AI', 'statute-seo' ) }}</div>
            <h1 class="h-display ai-page__title">
                {{ __( 'Write, fix and optimize', 'statute-seo' ) }} <em>{{ __( 'with AI.', 'statute-seo' ) }}</em>
            </h1>
        </header>

        <p v-if="callbackError" class="card ai-page__notice ai-page__error" role="alert">{{ callbackError }}</p>

        <!-- Users without the Overview still get their History, which is stored on this site. -->
        <template v-if="cloud.unreachable && canManageAi">
            <div class="card ai-page__notice" role="status">
                <p>{{ __( 'Statute Cloud is unreachable right now. Try again in a few minutes.', 'statute-seo' ) }}</p>
                <button type="button" class="btn btn--sm" :disabled="cloud.loading" @click="refreshCloudContext(true)">
                    {{ cloud.loading ? __( 'Checking…', 'statute-seo' ) : __( 'Try again', 'statute-seo' ) }}
                </button>
            </div>
            <!-- Admins can still reconnect or disconnect while the cloud is down. -->
            <AiAccountCard v-if="cloud.can_connect" class="ai-page__notice" />
        </template>

        <template v-else>
            <div v-if="cloud.can_connect && cloud.connected && cloud.site_moved" class="card ai-page__notice" role="alert">
                <p>{{ siteMovedError().message }}</p>
                <button type="button" class="btn btn--sm btn--accent" @click="openConnectDialog(siteMovedError())">
                    {{ __( 'Connect Statute Cloud', 'statute-seo' ) }}
                </button>
            </div>

            <div v-if="tabs.length > 1" class="tabs" role="tablist" :aria-label="__( 'AI page sections', 'statute-seo' )">
                <button
                    v-for="tab in tabs"
                    :id="`ai-tab-${tab.key}`"
                    :key="tab.key"
                    type="button"
                    role="tab"
                    class="tab"
                    :class="{ 'is-active': activeTab === tab.key }"
                    :aria-selected="activeTab === tab.key ? 'true' : 'false'"
                    :aria-controls="`ai-panel-${tab.key}`"
                    :tabindex="activeTab === tab.key ? 0 : -1"
                    @click="activeTab = tab.key"
                    @keydown="moveTab"
                >
                    {{ tab.label }}
                </button>
            </div>

            <div v-if="activeTab === 'overview'" id="ai-panel-overview" :role="tabs.length > 1 ? 'tabpanel' : undefined" :aria-labelledby="tabs.length > 1 ? 'ai-tab-overview' : undefined">
                <AiConnectView v-if="!cloud.connected" />
                <template v-else>
                    <div class="ai-page__top">
                        <AiCreditMeter />
                        <AiAccountCard />
                    </div>

                    <div v-if="canWrite" class="card ai-page__notice ai-page__wizard">
                        <div>
                            <strong>{{ __( 'Write an article with AI', 'statute-seo' ) }}</strong>
                            <p class="dim">{{ __( 'From a keyword to a researched, SEO-ready draft in a few minutes. The article opens as a new draft; nothing is published.', 'statute-seo' ) }}</p>
                        </div>
                        <a class="btn btn--accent btn--sm" :href="newDraftUrl('post')">{{ __( 'Write an article', 'statute-seo' ) }}</a>
                    </div>

                    <AiToolGrid />

                    <div class="ai-page__bottom">
                        <AiCostTable />
                        <div class="ai-page__settings">
                            <AiSettings />
                            <AiSettings
                                group="ai_images"
                                :title="__( 'Images', 'statute-seo' )"
                                :lead="__( 'The house style of AI images. The image tools and the article wizard start from the default style, and every image follows the style notes and brand colours unless its description says otherwise.', 'statute-seo' )"
                            />
                            <AiSettings
                                v-if="canManageSiteWide"
                                group="hub"
                                :title="__( 'Hub sync', 'statute-seo' )"
                                :lead="__( 'The daily summary this site sends to the Statute SEO Hub while it is connected. It never includes content.', 'statute-seo' )"
                            />
                        </div>
                    </div>
                </template>
            </div>

            <div v-else-if="activeTab === 'tools'" id="ai-panel-tools" :role="tabs.length > 1 ? 'tabpanel' : undefined" :aria-labelledby="tabs.length > 1 ? 'ai-tab-tools' : undefined">
                <AiToolGrid v-if="cloud.connected" />
                <p v-else class="card ai-page__notice" role="status">{{ __( 'The AI tools need Statute Cloud. Ask a site administrator to connect it.', 'statute-seo' ) }}</p>
            </div>
            <AiVoices v-else-if="activeTab === 'voices'" id="ai-panel-voices" role="tabpanel" aria-labelledby="ai-tab-voices" />
            <AiHistory v-else-if="activeTab === 'history'" id="ai-panel-history" :role="tabs.length > 1 ? 'tabpanel' : undefined" :aria-labelledby="tabs.length > 1 ? 'ai-tab-history' : undefined" />
            <div v-else-if="activeTab === 'write'" id="ai-panel-write" role="tabpanel" aria-labelledby="ai-tab-write" class="card ai-page__tab">
                <ToolsPanel />
            </div>
            <TemplateManager v-else-if="activeTab === 'templates'" id="ai-panel-templates" role="tabpanel" aria-labelledby="ai-tab-templates" />
        </template>
    </div>

    <ConnectDialog />
    <CreditsDialog />
</template>

<script setup>
/**
 * Statute SEO - The AI page (Statute SEO › AI).
 *
 * Always listed for users with the Statute SEO settings permission, whatever
 * the module or connection state. Editors and authors who may write with
 * Content AI open it too, for the Write and History tabs only: History then
 * lists only their own runs, which the history REST routes enforce. Not connected, the
 * Overview tab shows the free-credit offer, what each AI feature does and the
 * Connect button. Connected, it shows the credit meter with Top up and Subscribe or
 * Upgrade, the account, the AI tools, the cost of each action, the AI
 * settings and the Images settings (the house style of AI images), after
 * a reconnect prompt when the site address changed since it connected. Users
 * without the settings permission who may run the AI actions (the Content
 * Optimizer permission) get the Tools tab instead, with the AI tools they may
 * use, such as bulk titles and descriptions. Users who manage AI templates also get the Voices tab, where
 * they edit the voice profiles. Users who may write with Content AI get
 * the Write tab (the writing tools library) and the History tab, listing what
 * Content AI wrote on this site; users who manage AI templates also get the
 * Templates tab (custom templates). Overview has the button that opens the
 * article wizard in a new draft. Voices and History show what is stored on
 * this site, so they also show when the site is not connected; Write and
 * Templates need Statute Cloud. The tab bar follows the WAI-ARIA tabs pattern:
 * only the selected tab is in the tab order, and the arrow keys, Home and End
 * move between tabs. Everything about the connection, plan, balance and prices
 * comes from the cloud context. The OAuth callback returns here with
 * `cloud_connected`, or `cloud_error` with an error code, in the query string.
 *
 * @since 1.0.0
 */
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { __ } from '@wordpress/i18n'
import { message } from 'ant-design-vue'
import AppTopbar from '@/js/components/AppTopbar.vue'
import Icon from '@/js/components/ui/Icon.vue'
import ConnectDialog from '@/js/components/ai/ConnectDialog.vue'
import CreditsDialog from '@/js/components/ai/CreditsDialog.vue'
import { ensureCloudContext, refreshCloudContext, siteMovedError, useCloudContext } from '@/js/cloud/cloudContext'
import { openConnectDialog } from '@/js/cloud/cloudDialogs'
import { newDraftUrl } from '@/js/writing/wizard/articleDraft'
import { takeConnectCallback } from '@/js/cloud/connectCallback'
import { nextTabKey } from '@/js/lib/tabKeys'
import { aiPageTabs } from './ai/aiPageTabs'
import AiConnectView from './ai/AiConnectView.vue'
import AiCreditMeter from './ai/AiCreditMeter.vue'
import AiAccountCard from './ai/AiAccountCard.vue'
import AiToolGrid from './ai/AiToolGrid.vue'
import AiCostTable from './ai/AiCostTable.vue'
import AiSettings from './ai/AiSettings.vue'
import AiVoices from './ai/AiVoices.vue'
import AiHistory from './ai/AiHistory.vue'
import ToolsPanel from '@/js/writing/components/ToolsPanel.vue'
import TemplateManager from '@/js/writing/components/TemplateManager.vue'

const cloud = useCloudContext()

// Overview (connection, credits, prices and AI settings) needs the Statute SEO settings permission.
const canManageAi = Boolean(((window.statuteSeoConfig || {}).currentUser || {}).canManageAi)
// The Hub sync switch sends site stats off the site, so only administrators may change it.
const canManageSiteWide = Boolean(((window.statuteSeoConfig || {}).currentUser || {}).canManageSiteWide)
const canManageVoices = Boolean(((window.statuteSeoConfig || {}).currentUser || {}).canManageAiTemplates)
// Users without the Overview who may run the AI actions get the AI tools in a Tools tab.
const canOptimize = Boolean(((window.statuteSeoConfig || {}).currentUser || {}).canOptimize)
// The Write and History tabs and the article wizard need the Content AI writer module and the right to write.
const canWrite = Boolean((window.statuteSeoConfig || {}).canWrite)
// The Templates tab needs the writer module and the Manage AI templates permission.
const writerOn = Boolean(((window.statuteSeoConfig || {}).modules || {}).contentWriter)
const tabs = computed(() => aiPageTabs({ canManageAi, canOptimize, canWrite, canManageVoices, writerOn, connected: Boolean(cloud.connected) }))
const activeTab = ref(tabs.value.length ? tabs.value[0].key : '')

// Write and Templates go away when the site disconnects: fall back to the first tab.
watch(tabs, (list) => {
    if (list.length && !list.some((tab) => tab.key === activeTab.value)) activeTab.value = list[0].key
})

/**
 * Move between tabs with the arrow keys, Home and End.
 *
 * Selects the tab the key moves to and focuses it.
 *
 * @since 1.0.0
 *
 * @param {KeyboardEvent} event Key press on a tab.
 * @returns {void}
 */
function moveTab(event) {
    const key = nextTabKey(tabs.value.map((tab) => tab.key), activeTab.value, event.key)
    if (!key) return
    event.preventDefault()
    activeTab.value = key
    nextTick(() => {
        const tab = document.getElementById(`ai-tab-${key}`)
        if (tab) tab.focus()
    })
}

const callbackError = ref('')

/**
 * Show the result of the connect flow the OAuth callback returned with.
 *
 * A failed connect shows the sentence for the error code in the URL.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function handleCallbackParams() {
    const result = takeConnectCallback()
    if (!result) return

    if (result.error) {
        callbackError.value = result.error
    } else {
        message.success(__( 'Connected to Statute Cloud.', 'statute-seo' ))
    }
}

onMounted(() => {
    handleCallbackParams()
    ensureCloudContext()
})
</script>

<style scoped>
.ai-page__head {
    margin-bottom: 24px;
}
.ai-page__title {
    font-size: 44px;
}
.ai-page__notice {
    max-width: 720px;
    margin-bottom: 18px;
    font-size: 13.5px;
}
.ai-page__tab {
    max-width: 960px;
}
.ai-page__error {
    color: var(--red);
}
.ai-page__wizard {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
}
.ai-page__settings {
    display: flex;
    flex-direction: column;
    gap: 18px;
    min-width: 0;
}
.ai-page__notice p {
    margin: 0 0 12px;
}
.ai-page__top,
.ai-page__bottom {
    display: grid;
    grid-template-columns: minmax(0, 3fr) minmax(0, 2fr);
    gap: 18px;
    align-items: start;
    margin-bottom: 28px;
}
.ai-page__bottom {
    grid-template-columns: minmax(0, 2fr) minmax(0, 3fr);
    margin-top: 28px;
}
@media screen and (max-width: 960px) {
    .ai-page__top,
    .ai-page__bottom {
        grid-template-columns: minmax(0, 1fr);
    }
}
</style>
