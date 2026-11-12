<template>
    <section class="ai-tools">
        <div class="ai-tools__head">
            <h2 class="h2">{{ active ? active.label : __( 'AI tools', 'statute-seo' ) }}</h2>
            <button v-if="active" type="button" class="btn btn--ghost btn--sm" @click="active = null">
                {{ __( 'All tools', 'statute-seo' ) }}
            </button>
        </div>

        <div v-if="active" ref="panel" class="card ai-tools__panel" tabindex="-1">
            <component :is="active.component" :tool="active" />
        </div>

        <template v-else>
            <div v-if="tools.length" class="ai-tools__grid">
                <article v-for="tool in tools" :key="tool.id" class="card ai-tools__card">
                    <div class="ai-tools__icon"><Icon :name="tool.icon || 'spark'" :size="16" /></div>
                    <h3 class="h3 ai-tools__label">{{ tool.label }}</h3>
                    <p v-if="tool.description" class="dim ai-tools__desc">{{ tool.description }}</p>
                    <p v-if="planNote(cloud, tool.action)" class="ai-tools__plan">{{ planNote(cloud, tool.action) }}</p>
                    <div class="ai-tools__foot">
                        <span v-if="costLabel(tool)" class="dim mono ai-tools__cost">{{ costLabel(tool) }}</span>
                        <button v-if="tool.component" type="button" class="btn btn--sm" @click="openTool(tool)">
                            {{ __( 'Open', 'statute-seo' ) }}
                        </button>
                        <a v-else-if="httpUrl(tool.url)" class="btn btn--sm" :href="httpUrl(tool.url)">
                            {{ __( 'Open', 'statute-seo' ) }}
                        </a>
                        <span v-else class="dim ai-tools__unavailable">{{ __( 'Not available yet', 'statute-seo' ) }}</span>
                    </div>
                </article>
            </div>
            <p v-else class="dim ai-tools__empty">
                {{ __( 'Optimize, title and description suggestions, keyword suggestions and readability analysis run from the SEO panel in the post editor and from the Posts list. New AI tools appear here as they are added.', 'statute-seo' ) }}
            </p>
        </template>
    </section>
</template>

<script setup>
/**
 * Statute SEO - Grid of AI tools on the AI page.
 *
 * One card per tool in the AI tools registry, with its cost from the cloud
 * context and, when the current plan ranks too low, the plan it needs. A tool opens in place when its definition has a `component` (the
 * Vue component that renders it, given the definition as the `tool` prop),
 * or links away when it has a `url`; without either it shows as not
 * available yet. A `tool` query argument opens that tool on load, for the
 * entry points on other screens such as the Dashboard AI card.
 *
 * @since 1.0.0
 */
import { nextTick, onMounted, ref, shallowRef } from 'vue'
import { __, _n, sprintf } from '@wordpress/i18n'
import Icon from '@/js/components/ui/Icon.vue'
import { actionCost, useCloudContext } from '@/js/cloud/cloudContext'
import { getAiTools, requestedAiTool } from '@/js/cloud/aiTools'
import { httpUrl } from '@/js/cloud/urls'
import { planNote } from './aiCatalog'

const cloud = useCloudContext()
const tools = getAiTools()

const active = shallowRef(null)
const panel = ref(null)

/**
 * Open a tool in place and move focus to it, for keyboard and screen reader users.
 *
 * @since 1.0.0
 *
 * @param {Object} tool Tool definition with a `component`.
 * @returns {Promise<void>}
 */
async function openTool(tool) {
    active.value = tool
    await nextTick()
    if (panel.value) panel.value.focus()
}

/**
 * Cost label for a tool, or empty when the cloud does not report it.
 *
 * @since 1.0.0
 *
 * @param {Object} tool Tool definition.
 * @returns {string} For example "2 credits".
 */
function costLabel(tool) {
    const cost = actionCost(cloud, tool.action)
    /* translators: %d: credits one run of the tool costs */
    return cost === null ? '' : sprintf( _n( '%d credit', '%d credits', cost, 'statute-seo' ), cost )
}

onMounted(() => {
    const tool = requestedAiTool(window.location.search)
    if (tool) openTool(tool)
})
</script>

<style scoped>
.ai-tools__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 14px;
}
.ai-tools__grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
    gap: 14px;
}
.ai-tools__card {
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.ai-tools__icon {
    color: var(--accent);
}
.ai-tools__label {
    margin: 0;
}
.ai-tools__desc {
    margin: 0;
    font-size: 12.5px;
    line-height: 1.5;
    flex: 1 1 auto;
}
.ai-tools__plan {
    margin: 0;
    font-size: 12px;
    font-weight: 500;
    color: var(--ink-2);
}
.ai-tools__foot {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}
.ai-tools__cost,
.ai-tools__unavailable {
    font-size: 12px;
}
.ai-tools__empty {
    margin: 0;
    font-size: 13px;
    line-height: 1.6;
}
</style>
