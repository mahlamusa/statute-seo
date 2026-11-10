<template>
    <section class="card card--lg ai-connect">
        <Pill tone="gold">{{ __( '100 free credits', 'statute-seo' ) }}</Pill>
        <h2 class="h2 ai-connect__title">{{ __( 'Connect free and get 100 credits', 'statute-seo' ) }}</h2>
        <p class="dim ai-connect__lead">
            {{ __( 'AI runs on Statute Cloud. Connect this site to fix failed SEO checks, write titles and descriptions, and use every AI tool. New accounts get 100 credits once; after that, top up or subscribe.', 'statute-seo' ) }}
        </p>

        <p v-if="error" class="ai-connect__error" role="alert">{{ error }}</p>

        <div class="ai-connect__actions">
            <button
                v-if="cloud.can_connect"
                type="button"
                class="btn btn--accent"
                :disabled="connecting"
                @click="connect"
            >
                <Icon :name="connecting ? 'refresh' : 'plug'" :size="13" :class="{ 'is-spinning': connecting }" />
                {{ __( 'Connect Statute Cloud', 'statute-seo' ) }}
            </button>
            <p v-else class="dim">{{ __( 'Ask a site administrator to connect Statute Cloud.', 'statute-seo' ) }}</p>
        </div>

        <h3 class="h3 ai-connect__list-title">{{ __( 'What you can do with AI', 'statute-seo' ) }}</h3>
        <ul class="ai-connect__list">
            <li v-for="item in features" :key="item.key">
                <Icon :name="item.icon || 'spark'" :size="14" />
                <div>
                    <div class="ai-connect__item-label">
                        {{ item.label }}
                        <span v-if="item.cost" class="dim">· {{ item.cost }}</span>
                    </div>
                    <div v-if="item.description" class="dim ai-connect__item-desc">{{ item.description }}</div>
                </div>
            </li>
        </ul>
        <p class="dim ai-connect__foot">
            {{ __( 'Each AI button shows its cost in credits before it runs.', 'statute-seo' ) }}
        </p>
    </section>
</template>

<script setup>
/**
 * Statute SEO - AI page view for a site that is not connected to Statute Cloud.
 *
 * The free-credit offer, what each AI feature and registered tool does (with
 * its cost when the cloud reports one) and the Connect button, which returns
 * to the AI page after authorizing.
 *
 * @since 1.0.0
 */
import { computed, ref } from 'vue'
import { __, _n, sprintf } from '@wordpress/i18n'
import Icon from '@/js/components/ui/Icon.vue'
import Pill from '@/js/components/ui/Pill.vue'
import { actionCost, startCloudConnect, useCloudContext } from '@/js/cloud/cloudContext'
import { getAiTools } from '@/js/cloud/aiTools'
import { builtInFeatures } from './aiCatalog'

const props = defineProps({
    // Error carried back by the OAuth callback.
    initialError: { type: String, default: '' },
})

const cloud = useCloudContext()
const tools = getAiTools()

const connecting = ref(false)
const error = ref(props.initialError)

/**
 * Cost label for an action, or empty when the cloud does not report it.
 *
 * @param {string} action Pricing action key.
 * @returns {string} For example "1 credit".
 */
function costLabel(action) {
    const cost = actionCost(cloud, action)
    /* translators: %d: credits the action costs */
    return cost === null ? '' : sprintf( _n( '%d credit', '%d credits', cost, 'statute-seo' ), cost )
}

const features = computed(() => [
    ...builtInFeatures().map((feature) => ({ key: feature.action, ...feature, icon: 'wand', cost: costLabel(feature.action) })),
    ...tools.map((tool) => ({ key: 'tool-' + tool.id, label: tool.label, description: tool.description, icon: tool.icon, cost: costLabel(tool.action) })),
])

/**
 * Start connecting; the browser leaves the page on success.
 *
 * @returns {Promise<void>}
 */
async function connect() {
    connecting.value = true
    error.value = ''
    try {
        await startCloudConnect()
    } catch (err) {
        error.value = __( 'Could not start the Statute Cloud connection.', 'statute-seo' )
        connecting.value = false
    }
}
</script>

<style scoped>
.ai-connect {
    max-width: 720px;
}
.ai-connect__title {
    margin: 14px 0 8px;
}
.ai-connect__lead {
    margin: 0 0 18px;
    font-size: 14px;
    line-height: 1.6;
}
.ai-connect__actions {
    margin-bottom: 26px;
}
.ai-connect__error {
    margin: 0 0 14px;
    font-size: 13px;
}
.ai-connect__error {
    color: var(--red);
}
.ai-connect__list-title {
    margin: 0 0 10px;
}
.ai-connect__list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    gap: 12px;
}
.ai-connect__list li {
    display: flex;
    gap: 10px;
    align-items: flex-start;
    font-size: 13.5px;
}
.ai-connect__list li > :first-child {
    flex-shrink: 0;
    margin-top: 3px;
    color: var(--accent);
}
.ai-connect__item-label {
    font-weight: 600;
}
.ai-connect__item-desc {
    font-size: 12.5px;
    margin-top: 2px;
}
.ai-connect__foot {
    margin: 18px 0 0;
    font-size: 12.5px;
}
.is-spinning {
    animation: statute-ai-page-spin 0.8s linear infinite;
}
@keyframes statute-ai-page-spin {
    to { transform: rotate(360deg); }
}
</style>
