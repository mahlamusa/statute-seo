<template>
    <section class="card ai-meter" :aria-busy="cloud.loading ? 'true' : 'false'">
        <div class="eyebrow">{{ __( 'Credits', 'statute-seo' ) }}</div>

        <div class="ai-meter__balance" aria-live="polite">
            <template v-if="meter.balance !== null">
                <span class="ai-meter__num mono">{{ meter.balance }}</span>
                <span v-if="meter.topUp !== null" class="dim">
                    {{ sprintf(
                        /* translators: %d: credits included in the plan each month */
                        __( 'of %d monthly credits left', 'statute-seo' ),
                        meter.allowance,
                    ) }}
                </span>
                <span v-else-if="meter.allowance !== null" class="dim">
                    {{ sprintf(
                        /* translators: %d: credits included in the plan each month */
                        __( 'of %d credits left', 'statute-seo' ),
                        meter.allowance,
                    ) }}
                </span>
                <span v-else class="dim">{{ _n( 'credit left', 'credits left', meter.balance, 'statute-seo' ) }}</span>
            </template>
            <span v-else class="dim">
                {{ cloud.loading ? __( 'Checking your balance…', 'statute-seo' ) : __( 'Balance not available yet.', 'statute-seo' ) }}
            </span>
        </div>

        <Bar v-if="meter.percent !== null" :value="meter.percent" />

        <p v-if="meter.topUp" class="ai-meter__top-up">
            {{ sprintf(
                /* translators: %s: number of top-up credits */
                _n( '%s top-up credit, kept when monthly credits renew.', '%s top-up credits, kept when monthly credits renew.', meter.topUp, 'statute-seo' ),
                meter.topUp.toLocaleString(),
            ) }}
        </p>

        <p v-if="meter.endsAt" class="ai-meter__renews">
            {{ sprintf(
                /* translators: %s: date the cancelled subscription ends */
                __( 'Ends %s. The subscription was cancelled and does not renew.', 'statute-seo' ),
                dateLabel(meter.endsAt),
            ) }}
        </p>
        <p v-if="meter.renewsAt" class="dim ai-meter__renews">
            {{ sprintf(
                /* translators: %s: date the monthly credits renew */
                __( 'Monthly credits renew on %s.', 'statute-seo' ),
                dateLabel(meter.renewsAt),
            ) }}
        </p>

        <div class="ai-meter__actions">
            <a
                v-if="topUpUrl"
                class="btn"
                :href="topUpUrl"
                target="_blank"
                rel="noopener noreferrer"
                @click="armBillingReturn"
            >
                <Icon name="plus" :size="12" />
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
                <Icon name="arrow-up" :size="12" />
                {{ subscribed ? __( 'Upgrade plan', 'statute-seo' ) : __( 'Subscribe', 'statute-seo' ) }}
            </a>
        </div>
    </section>
</template>

<script setup>
/**
 * Statute SEO - Credit meter on the AI page.
 *
 * Balance against the monthly allowance, top-up credits kept after the
 * renewal (when the cloud splits the balance), the renewal date or, for a
 * cancelled subscription, the date it ends, and the Top up and
 * Subscribe (or Upgrade) links, all from the cloud context. The links open
 * billing in a new tab and the balance is refreshed when the user comes back.
 *
 * @since 1.0.0
 */
import { computed } from 'vue'
import { __, _n, sprintf } from '@wordpress/i18n'
import Bar from '@/js/components/ui/Bar.vue'
import Icon from '@/js/components/ui/Icon.vue'
import { useCloudContext } from '@/js/cloud/cloudContext'
import { creditMeter, isSubscribed } from './aiCatalog'
import { httpUrl } from '@/js/cloud/urls'
import { armBillingReturn } from '@/js/cloud/billingReturn'

const cloud = useCloudContext()

const meter = computed(() => creditMeter(cloud))

const subscribed = computed(() => isSubscribed(cloud))

const topUpUrl = computed(() => httpUrl(cloud.urls.top_up))

const planUrl = computed(() => httpUrl(subscribed.value ? cloud.urls.upgrade : cloud.urls.subscribe))

/**
 * A date as the meter shows it, for example "3 Dec 2026".
 *
 * @since 1.0.0
 *
 * @param {Date} date Renewal or end date.
 * @returns {string} Date in the browser's locale.
 */
function dateLabel(date) {
    return date.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' })
}
</script>

<style scoped>
.ai-meter {
    display: flex;
    flex-direction: column;
    gap: 12px;
}
.ai-meter__balance {
    display: flex;
    align-items: baseline;
    gap: 8px;
    flex-wrap: wrap;
    font-size: 14px;
}
.ai-meter__num {
    font-size: 34px;
    font-weight: 600;
    line-height: 1;
}
.ai-meter__renews {
    margin: 0;
    font-size: 12.5px;
}
.ai-meter__top-up {
    margin: 0;
    font-size: 13px;
}
.ai-meter__actions {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}
</style>
