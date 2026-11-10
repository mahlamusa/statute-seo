<template>
    <section class="card ai-account">
        <div class="eyebrow">{{ __( 'Statute Cloud account', 'statute-seo' ) }}</div>

        <dl class="ai-account__details">
            <div v-if="account.email">
                <dt>{{ __( 'Email', 'statute-seo' ) }}</dt>
                <dd>{{ account.email }}</dd>
            </div>
            <div v-if="plan">
                <dt>{{ __( 'Plan', 'statute-seo' ) }}</dt>
                <dd>{{ planLabel(plan) }}</dd>
            </div>
        </dl>

        <p v-if="error" class="ai-account__error" role="alert">{{ error }}</p>

        <div v-if="cloud.can_connect && connected" class="ai-account__actions">
            <button
                type="button"
                class="btn btn--ghost btn--sm"
                :disabled="connecting || disconnecting"
                @click="connect"
            >
                <Icon name="refresh" :size="12" />
                {{ connecting ? __( 'Opening Statute Cloud…', 'statute-seo' ) : __( 'Reconnect', 'statute-seo' ) }}
            </button>
            <button
                type="button"
                class="btn btn--ghost btn--sm ai-account__danger"
                :disabled="connecting || disconnecting"
                @click="onDisconnect"
            >
                {{ disconnecting ? __( 'Disconnecting…', 'statute-seo' ) : __( 'Disconnect', 'statute-seo' ) }}
            </button>
        </div>
    </section>
</template>

<script setup>
/**
 * Statute SEO - Statute Cloud account card on the AI page.
 *
 * The connected email and plan, with Reconnect and Disconnect for users who
 * may manage the connection. Reconnecting returns to the AI page. Also shown
 * while Statute Cloud is unreachable, so the site can still be disconnected;
 * the actions follow the stored connection, not the cloud context.
 *
 * @since 1.0.0
 */
import { computed, onMounted } from 'vue'
import { __ } from '@wordpress/i18n'
import Icon from '@/js/components/ui/Icon.vue'
import { refreshCloudContext, useCloudContext } from '@/js/cloud/cloudContext'
import { useCloudAccount } from '@/js/composables/useCloudAccount'

const cloud = useCloudContext()

const {
    connected,
    account,
    error,
    connecting,
    disconnecting,
    planLabel,
    fetchAccount,
    connect,
    disconnect,
} = useCloudAccount('statute-seo-ai')

// The stored plan stands in while the cloud is unreachable.
const plan = computed(() => cloud.plan || account.value.plan || '')

/**
 * Disconnect, then refresh the context so the page shows the Connect view.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function onDisconnect() {
    await disconnect()
    if (!error.value) {
        await refreshCloudContext(true)
    }
}

onMounted(() => {
    // The account details route is limited to users who manage the connection.
    if (cloud.can_connect) fetchAccount()
})
</script>

<style scoped>
.ai-account__details {
    display: grid;
    gap: 8px;
    margin: 10px 0 14px;
}
.ai-account__details > div {
    display: flex;
    gap: 12px;
    font-size: 13px;
}
.ai-account__details dt {
    flex: 0 0 64px;
    color: var(--ink-3);
}
.ai-account__details dd {
    margin: 0;
    word-break: break-word;
}
.ai-account__error {
    margin: 0 0 12px;
    color: var(--red);
    font-size: 12.5px;
}
.ai-account__actions {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}
.ai-account__danger {
    color: var(--red);
}
</style>
