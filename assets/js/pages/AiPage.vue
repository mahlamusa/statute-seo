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

        <template v-if="cloud.unreachable">
            <div class="card ai-page__notice" role="status">
                <p>{{ __( 'Statute Cloud is unreachable right now. Try again in a few minutes.', 'statute-seo' ) }}</p>
                <button type="button" class="btn btn--sm" :disabled="cloud.loading" @click="refreshCloudContext(true)">
                    {{ cloud.loading ? __( 'Checking…', 'statute-seo' ) : __( 'Try again', 'statute-seo' ) }}
                </button>
            </div>
            <!-- Admins can still reconnect or disconnect while the cloud is down. -->
            <AiAccountCard v-if="cloud.can_connect" class="ai-page__notice" />
        </template>

        <AiConnectView v-else-if="!cloud.connected" />

        <template v-else>
            <div v-if="cloud.site_moved" class="card ai-page__notice" role="alert">
                <p>{{ siteMovedError().message }}</p>
                <button type="button" class="btn btn--sm btn--accent" @click="openConnectDialog(siteMovedError())">
                    {{ __( 'Connect Statute Cloud', 'statute-seo' ) }}
                </button>
            </div>

            <div class="ai-page__top">
                <AiCreditMeter />
                <AiAccountCard />
            </div>

            <AiToolGrid />

            <div class="ai-page__bottom">
                <AiCostTable />
                <AiPreferences />
            </div>
        </template>
    </div>

    <ConnectDialog />
    <CreditsDialog />
</template>

<script setup>
/**
 * Statute SEO - The AI page (Statute SEO › AI).
 *
 * Always listed, whatever the module or connection state. Not connected, it
 * shows the free-credit offer, what each AI feature does and the Connect
 * button. Connected, it shows the credit meter with Top up and Subscribe or
 * Upgrade, the account, the AI tools, the cost of each action and the AI
 * preferences, after a reconnect prompt when the site address changed since
 * it connected. Everything about the connection, plan, balance and prices
 * comes from the cloud context. The OAuth callback returns here with
 * `cloud_connected` or `cloud_error` in the query string.
 *
 * @since 1.0.0
 */
import { onMounted, ref } from 'vue'
import { __, sprintf } from '@wordpress/i18n'
import { message } from 'ant-design-vue'
import AppTopbar from '@/js/components/AppTopbar.vue'
import Icon from '@/js/components/ui/Icon.vue'
import ConnectDialog from '@/js/components/ai/ConnectDialog.vue'
import CreditsDialog from '@/js/components/ai/CreditsDialog.vue'
import { ensureCloudContext, refreshCloudContext, siteMovedError, useCloudContext } from '@/js/cloud/cloudContext'
import { openConnectDialog } from '@/js/cloud/cloudDialogs'
import AiConnectView from './ai/AiConnectView.vue'
import AiCreditMeter from './ai/AiCreditMeter.vue'
import AiAccountCard from './ai/AiAccountCard.vue'
import AiToolGrid from './ai/AiToolGrid.vue'
import AiCostTable from './ai/AiCostTable.vue'
import AiPreferences from './ai/AiPreferences.vue'

const cloud = useCloudContext()

const callbackError = ref('')

/**
 * Read the OAuth callback flags, then drop them so a reload does not repeat them.
 *
 * The error text comes from the URL, so it is shown as plain text behind a
 * fixed lead-in and never as HTML.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function handleCallbackParams() {
    const params = new URLSearchParams(window.location.search)
    if (!params.has('cloud_connected') && !params.has('cloud_error')) return

    if (params.get('cloud_error')) {
        /* translators: %s: reason Statute Cloud gave for not connecting */
        callbackError.value = sprintf( __( 'Statute Cloud did not connect: %s', 'statute-seo' ), params.get('cloud_error') )
    } else {
        message.success(__( 'Connected to Statute Cloud.', 'statute-seo' ))
    }

    params.delete('cloud_connected')
    params.delete('cloud_error')
    const query = params.toString()
    window.history.replaceState(null, '', window.location.pathname + (query ? '?' + query : '') + window.location.hash)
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
.ai-page__error {
    color: var(--red);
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
