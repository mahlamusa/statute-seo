<template>
    <CloudDialog
        :open="dialogs.dialog === 'credits'"
        :eyebrow="copy.eyebrow"
        :title="copy.title"
        title-id="statute-seo-credits-dialog-title"
        @close="closeCloudDialog"
    >
        <p>{{ copy.lead }}</p>
        <p v-if="organizationLocked && supportEmail">
            {{ __( 'Statute Cloud support:', 'statute-seo' ) }}
            <a :href="'mailto:' + supportEmail">{{ supportEmail }}</a>
        </p>
        <p v-if="balance !== null">{{ balanceLabel }}</p>

        <template v-if="resolved" #actions>
            <button type="button" class="btn btn--accent" @click="closeCloudDialog">
                {{ __( 'Close', 'statute-seo' ) }}
            </button>
        </template>
        <template v-else #actions>
            <button type="button" class="btn" @click="closeCloudDialog">
                {{ organizationLocked ? __( 'Close', 'statute-seo' ) : __( 'Not now', 'statute-seo' ) }}
            </button>
            <a
                v-if="copy.topUp && cloud.urls.top_up"
                class="btn"
                :href="cloud.urls.top_up"
                target="_blank"
                rel="noopener noreferrer"
                @click="armBillingReturn"
            >
                {{ __( 'Top up', 'statute-seo' ) }}
            </a>
            <a
                v-if="copy.plan && planUrl"
                class="btn btn--accent"
                :href="planUrl"
                target="_blank"
                rel="noopener noreferrer"
                @click="armBillingReturn"
            >
                {{ copy.planLabel }}
            </a>
        </template>
    </CloudDialog>
</template>

<script setup>
/**
 * Statute SEO - Credits dialog: Top up, Subscribe or Upgrade.
 *
 * Opened when the balance does not cover an action or the plan does not
 * include it. For a low balance, free and pay as you go accounts are offered
 * a top-up and a subscription, subscribers a top-up and an upgrade. A plan
 * gate offers only Subscribe or Upgrade, because a top-up never unlocks a
 * plan-gated action. Users who cannot manage the Statute Cloud connection
 * are asked to contact a site administrator and offered no billing link.
 * Also explains a locked Statute Cloud organization with the reason the
 * server gave and a link to the support email when Statute Cloud sends one,
 * offering no billing button because paying does not unlock it.
 * Links come from the cloud context and open in a new tab; the balance is
 * refreshed when the user comes back. Once the balance rises or the plan
 * changes, the dialog confirms it and only offers Close. Mount once per app.
 * Used by the Content AI page, the editor drawer AI tab, the Posts list bulk
 * actions and every AI tool.
 *
 * @since 1.0.0
 */
import { computed } from 'vue'
import { __, _n, sprintf } from '@wordpress/i18n'
import CloudDialog from './CloudDialog.vue'
import { useCloudContext } from '@/js/cloud/cloudContext'
import { closeCloudDialog, useCloudDialogs } from '@/js/cloud/cloudDialogs'
import { armBillingReturn } from '@/js/cloud/billingReturn'
import { creditsDialogCopy, useCreditsDialogState } from '@/js/cloud/creditsDialogState'
import { isSubscribed } from '@/js/pages/ai/aiCatalog'

const cloud = useCloudContext()
const dialogs = useCloudDialogs()

const { planRequired, organizationLocked, resolved, balance } = useCreditsDialogState(cloud, dialogs)

const subscribed = computed(() => isSubscribed(cloud))

const copy = computed(() => creditsDialogCopy({
    planRequired: planRequired.value,
    organizationLocked: organizationLocked.value,
    message: (dialogs.error && dialogs.error.message) || '',
    resolved: resolved.value,
    subscribed: subscribed.value,
    canManage: Boolean(cloud.can_connect),
}))

const balanceLabel = computed(() => (resolved.value
    /* translators: %d: credits on the account after the top-up or plan change */
    ? sprintf( _n( 'You now have %d credit.', 'You now have %d credits.', balance.value, 'statute-seo' ), balance.value )
    /* translators: %d: credits left on the account */
    : sprintf( _n( 'You have %d credit left.', 'You have %d credits left.', balance.value, 'statute-seo' ), balance.value )))

const planUrl = computed(() => cloud.urls[copy.value.planLink] || '')

// Validated by the plugin before it reaches the browser; empty when Statute Cloud sent none.
const supportEmail = computed(() => (dialogs.error && dialogs.error.support_email) || '')
</script>
