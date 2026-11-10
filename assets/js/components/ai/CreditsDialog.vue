<template>
    <CloudDialog
        :open="dialogs.dialog === 'credits'"
        :eyebrow="__( 'Statute Cloud credits', 'statute-seo' )"
        :title="title"
        title-id="statute-seo-credits-dialog-title"
        @close="closeCloudDialog"
    >
        <p>{{ lead }}</p>
        <p v-if="balance !== null">{{ balanceLabel }}</p>

        <template #actions>
            <button type="button" class="btn" @click="closeCloudDialog">
                {{ __( 'Not now', 'statute-seo' ) }}
            </button>
            <a
                v-if="cloud.urls.top_up"
                class="btn"
                :href="cloud.urls.top_up"
                target="_blank"
                rel="noopener noreferrer"
                @click="armBillingReturn"
            >
                {{ __( 'Top up', 'statute-seo' ) }}
            </a>
            <a
                v-if="planUrl"
                class="btn btn--accent"
                :href="planUrl"
                target="_blank"
                rel="noopener noreferrer"
                @click="armBillingReturn"
            >
                {{ planLabel }}
            </a>
        </template>
    </CloudDialog>
</template>

<script setup>
/**
 * Statute SEO - Credits dialog: Top up, Subscribe or Upgrade.
 *
 * Opened when the balance does not cover an action or the plan does not
 * include it. Free accounts are offered a top-up and a subscription,
 * subscribers a top-up and an upgrade; a plan gate offers a top-up and an upgrade.
 * Links come from the cloud context and open in a new tab; the balance is
 * refreshed when the user comes back. Mount once per app. Used by the Content
 * AI page, the editor drawer AI tab, the Posts list bulk actions and every AI tool.
 *
 * @since 1.0.0
 */
import { computed } from 'vue'
import { __, _n, sprintf } from '@wordpress/i18n'
import CloudDialog from './CloudDialog.vue'
import { useCloudContext } from '@/js/cloud/cloudContext'
import { closeCloudDialog, useCloudDialogs } from '@/js/cloud/cloudDialogs'
import { armBillingReturn } from '@/js/cloud/billingReturn'

const cloud = useCloudContext()
const dialogs = useCloudDialogs()

const planRequired = computed(() => Boolean(dialogs.error && dialogs.error.code === 'plan_required'))

const subscribed = computed(() => Boolean(cloud.plan) && cloud.plan !== 'free')

const balance = computed(() => {
    if (dialogs.error && typeof dialogs.error.credit_balance === 'number') return dialogs.error.credit_balance
    return typeof cloud.credit_balance === 'number' ? cloud.credit_balance : null
})

const title = computed(() => (planRequired.value
    ? __( 'Upgrade your plan', 'statute-seo' )
    : __( 'Not enough credits', 'statute-seo' )))

const lead = computed(() => {
    if (planRequired.value) {
        return __( 'Your Statute Cloud plan does not include this. Upgrade your plan to use it.', 'statute-seo' )
    }
    return subscribed.value
        ? __( 'You do not have enough credits for this. Top up, or upgrade for a bigger monthly allowance.', 'statute-seo' )
        : __( 'You do not have enough credits for this. Top up, or subscribe for a monthly allowance.', 'statute-seo' )
})

/* translators: %d: credits left on the account */
const balanceLabel = computed(() => sprintf( _n( 'You have %d credit left.', 'You have %d credits left.', balance.value, 'statute-seo' ), balance.value ))

const planUrl = computed(() => ((subscribed.value || planRequired.value) ? cloud.urls.upgrade : cloud.urls.subscribe) || '')

const planLabel = computed(() => ((subscribed.value || planRequired.value)
    ? __( 'Upgrade plan', 'statute-seo' )
    : __( 'Subscribe', 'statute-seo' )))
</script>
