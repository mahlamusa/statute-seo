<template>
    <button
        type="button"
        :class="['btn', 'btn--accent', small && 'btn--sm', 'ai-action']"
        :disabled="disabled || busy"
        :aria-busy="busy ? 'true' : 'false'"
        @click="onClick"
    >
        <Icon v-if="busy" name="refresh" :size="12" class="is-spinning" />
        <Icon v-else :name="icon" :size="12" />
        <span>{{ busy && busyLabel ? busyLabel : label }}</span>
        <span v-if="costLabel" class="ai-action__meta">· {{ costLabel }}</span>
        <span v-if="balanceLabel" class="ai-action__meta">· {{ balanceLabel }}</span>
    </button>
</template>

<script setup>
/**
 * Statute SEO - Button for an action that spends Statute Cloud credits.
 *
 * Shows the action, its cost and the balance left ("Generate · 1 credit ·
 * 94 left") when the cloud reports them, and hides them when it does not.
 * Before connecting it shows neither, as nothing is asked of Statute Cloud
 * until the site connects.
 * Not connected, or connected from an address that has since changed, opens
 * the Connect dialog; a plan below the one the action
 * needs, then a balance below the cost, is checked with the server once and,
 * if still too low, opens the credits dialog as a plan gate or a top-up; a
 * cloud error thrown by `run` opens the matching dialog. With
 * `serverChecksCredits` the balance is not checked first: the action can be
 * answered from a cached result that costs nothing, so the server decides and
 * a refusal opens the credits dialog through the thrown error.
 * Any other error is emitted as `error` for the caller to show. Needs
 * ConnectDialog and CreditsDialog mounted in the app. Used by the Content AI
 * page, the editor drawer AI tab and every AI tool.
 *
 * @since 1.0.0
 */
import { computed, onMounted, ref } from 'vue'
import { __, _n, sprintf } from '@wordpress/i18n'
import Icon from '@/js/components/ui/Icon.vue'
import { actionCost, confirmCredits, confirmPlan, ensureCloudContext, refreshCloudContext, useCloudContext } from '@/js/cloud/cloudContext'
import { openConnectWhenNeeded, openCreditsDialog } from '@/js/cloud/cloudDialogs'
import { handleCloudError } from '@/js/cloud/handleCloudError'

const props = defineProps({
    // Button text.
    label: { type: String, required: true },
    // Text while running, for example "Generating…"; the label stays when empty.
    busyLabel: { type: String, default: '' },
    // Cost key in the cloud pricing.actions map.
    action: { type: String, default: '' },
    // Known cost that overrides the pricing map, for example an optimize estimate.
    cost: { type: Number, default: null },
    // Icon name from the shared icon set.
    icon: { type: String, default: 'bolt' },
    // Async work to run on click; may throw a cloud error.
    run: { type: Function, required: true },
    // Busy state controlled by the caller, for example while a job is polled.
    loading: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
    small: { type: Boolean, default: false },
    // The server may answer from a cached result that costs nothing, so it decides whether the balance covers the run.
    serverChecksCredits: { type: Boolean, default: false },
})

const emit = defineEmits(['done', 'error'])

const cloud = useCloudContext()
const running = ref(false)

const busy = computed(() => running.value || props.loading)

const credits = computed(() => (props.cost !== null ? props.cost : actionCost(cloud, props.action)))

const costLabel = computed(() => {
    if (credits.value === null) return ''
    /* translators: %d: credits the action costs */
    return sprintf( _n( '%d credit', '%d credits', credits.value, 'statute-seo' ), credits.value )
})

const balanceLabel = computed(() => {
    if (!costLabel.value || typeof cloud.credit_balance !== 'number') return ''
    /* translators: %d: credits left on the account */
    return sprintf( __( '%d left', 'statute-seo' ), cloud.credit_balance )
})

/**
 * Check connection, plan and balance, then run the action.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function onClick() {
    if (busy.value) return

    running.value = true
    try {
        if (await openConnectWhenNeeded()) return
        const required = await confirmPlan(props.action)
        if (required) {
            openCreditsDialog({ code: 'plan_required', current_plan: cloud.plan, required_plan: required })
            return
        }
        if (!props.serverChecksCredits && !(await confirmCredits(() => credits.value))) {
            openCreditsDialog({ code: 'insufficient_credits', credit_balance: cloud.credit_balance })
            return
        }
        const result = await props.run()
        emit('done', result)
        if (credits.value !== null) refreshCloudContext(true)
    } catch (err) {
        if (!handleCloudError(err)) emit('error', err)
    } finally {
        running.value = false
    }
}

onMounted(ensureCloudContext)
</script>

<style scoped>
.ai-action__meta {
    font-weight: 400;
    opacity: 0.85;
}
.is-spinning {
    animation: statute-ai-action-spin 0.8s linear infinite;
}
@keyframes statute-ai-action-spin {
    to { transform: rotate(360deg); }
}
</style>
