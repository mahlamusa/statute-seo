<template>
    <CloudDialog
        :open="state.open"
        :eyebrow="__( 'AI alt text', 'statute-seo' )"
        :title="title"
        title-id="statute-seo-alt-text-dialog-title"
        @close="cancel"
    >
        <p>{{ __( 'Statute Cloud writes alt text for each selected image, using the focus keyword of the post the image is attached to. Images that already have alt text are skipped and cost nothing.', 'statute-seo' ) }}</p>
        <p v-if="overLimit">{{ overLimitLabel }}</p>
        <p v-if="costLabel" class="alt-dlg__cost">{{ costLabel }}</p>
        <label class="alt-dlg__option">
            <input v-model="updateContent" type="checkbox" />
            <span>{{ __( 'Also add the alt text to posts that show these images without alt text', 'statute-seo' ) }}</span>
        </label>

        <template #actions>
            <button type="button" class="btn" :disabled="submitting" @click="cancel">
                {{ __( 'Cancel', 'statute-seo' ) }}
            </button>
            <!-- Stays enabled while sending, so focus never falls to the page; a second click is ignored. -->
            <button type="button" class="btn btn--accent" :aria-busy="submitting ? 'true' : 'false'" @click="confirm">
                {{ submitting ? __( 'Sending…', 'statute-seo' ) : __( 'Generate alt text', 'statute-seo' ) }}
            </button>
        </template>
    </CloudDialog>
</template>

<script setup>
/**
 * Statute SEO - Confirm dialog for the Media Library AI alt text bulk action.
 *
 * Shows how many images are selected, the most credits the run can cost (when
 * Statute Cloud reports the price) and whether posts get the alt text too.
 *
 * @since 1.0.0
 */
import { computed, ref, watch } from 'vue'
import { __, _n, sprintf } from '@wordpress/i18n'
import CloudDialog from '@/js/components/ai/CloudDialog.vue'
import { actionCost, ensureCloudContext, useCloudContext } from '@/js/cloud/cloudContext'
import { closeBulkAltText, maxRunCost, MAX_PER_RUN, useBulkAltText } from './useBulkAltText'

const state = useBulkAltText()
const cloud = useCloudContext()

const updateContent = ref(true)
const submitting = ref(false)

const sent = computed(() => Math.min(state.count, MAX_PER_RUN))
const overLimit = computed(() => state.count > MAX_PER_RUN)

/* translators: %d: number of selected images */
const title = computed(() => sprintf( _n( 'Generate alt text for %d image', 'Generate alt text for %d images', sent.value, 'statute-seo' ), sent.value ))

/* translators: %d: most images one run sends */
const overLimitLabel = computed(() => sprintf( __( 'One run handles up to %d images; the rest of the selection is not sent.', 'statute-seo' ), MAX_PER_RUN ))

const costLabel = computed(() => {
    const total = maxRunCost(state.count, actionCost(cloud, 'image_alt'))
    if (total === null) return ''
    /* translators: %d: most credits the run can cost */
    const cost = sprintf( _n( 'Up to %d credit', 'Up to %d credits', total, 'statute-seo' ), total )
    if (typeof cloud.credit_balance !== 'number') return cost
    /* translators: 1: cost label, 2: credits left on the account */
    return sprintf( __( '%1$s · %2$d left', 'statute-seo' ), cost, cloud.credit_balance )
})

watch(() => state.open, (open) => {
    if (!open) return
    updateContent.value = true
    submitting.value = false
    ensureCloudContext()
})

/**
 * Close without running.
 *
 * @returns {void}
 */
function cancel() {
    if (!submitting.value) closeBulkAltText()
}

/**
 * Run the bulk action once; the page leaves for the submit.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function confirm() {
    if (submitting.value) return
    submitting.value = true
    if (state.onConfirm) state.onConfirm({ updateContent: updateContent.value })
}
</script>

<style scoped>
.alt-dlg__cost {
    font-weight: 600;
    color: var(--ink);
}
.alt-dlg__option {
    display: flex;
    gap: 8px;
    align-items: flex-start;
    cursor: pointer;
}
.alt-dlg__option input {
    margin-top: 2px;
}
</style>
