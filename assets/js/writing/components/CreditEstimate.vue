<template>
    <p class="credit-estimate dim" role="status">
        <template v-if="gate">
            {{ gate }}
        </template>
        <template v-else-if="range">
            {{ label }}
        </template>
        <template v-else>
            {{ __( 'The cost of writing is not available yet.', 'statute-seo' ) }}
        </template>
    </p>
</template>

<script setup>
/**
 * Statute SEO - What a writing run may cost, before it starts.
 *
 * Reads the `pricing.writing` block of the cloud context. Without it (a
 * Statute Cloud that does not report writing prices yet) it says the cost is
 * not available instead of guessing. A tier the plan does not include shows
 * the plan it needs. The credits actually charged come from Statute Cloud
 * when the run ends.
 *
 * @since 1.0.0
 */
import { computed } from 'vue'
import { __, _n, sprintf } from '@wordpress/i18n'
import { requiredPlan, useCloudContext } from '@/js/cloud/cloudContext'
import { planLabel } from '@/js/pages/ai/aiCatalog'
import { estimateFromContext } from '../estimate'

const props = defineProps({
    tier: { type: String, default: 'standard' },
    // Most words the run may generate.
    maxWords: { type: Number, required: true },
    // Words sent as input.
    inputWords: { type: Number, default: 0 },
})

const cloud = useCloudContext()

const range = computed(() => estimateFromContext(cloud, { tier: props.tier, maxWords: props.maxWords, inputWords: props.inputWords }))

const gate = computed(() => {
    const plan = props.tier === 'premium' ? requiredPlan(cloud, 'write.premium') : null
    /* translators: %s: plan name */
    return plan ? sprintf( __( 'The Premium tier needs the %s plan or higher.', 'statute-seo' ), planLabel( plan ) ) : ''
})

const label = computed(() => {
    const { min, max } = range.value
    if (min === max) {
        /* translators: %d: credits */
        return sprintf( _n( 'Estimated cost: %d credit', 'Estimated cost: %d credits', max, 'statute-seo' ), max )
    }
    /* translators: 1: fewest credits, 2: most credits */
    return sprintf( __( 'Estimated cost: %1$d to %2$d credits', 'statute-seo' ), min, max )
})
</script>

<style scoped>
.credit-estimate {
    margin: 0;
    font-size: 12px;
}
</style>
