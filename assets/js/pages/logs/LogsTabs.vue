<template>
    <div class="logs-tabs">
        <div class="logs-tabs__bar" role="tablist" :aria-label="__( 'Logs', 'statute-seo' )">
            <button
                v-for="tab in TABS"
                :id="`logs-tab-${tab.id}`"
                :key="tab.id"
                type="button"
                role="tab"
                :aria-selected="active === tab.id ? 'true' : 'false'"
                :aria-controls="`logs-panel-${tab.id}`"
                :class="cx('btn', 'btn--sm', active === tab.id ? 'btn--primary' : 'btn--ghost')"
                @click="active = tab.id"
            >
                {{ tab.label }}
            </button>
        </div>
        <div :id="`logs-panel-${active}`" role="tabpanel" :aria-labelledby="`logs-tab-${active}`">
            <AgentLog v-if="active === 'agent'" />
            <Logs v-else />
        </div>
    </div>
</template>

<script setup>
/**
 * Statute SEO - Logs tab of Status & Tools, with its sub-tabs.
 *
 * Activity is the plugin's operation log; AI agent is the log of changes
 * made by AI agents through the Statute SEO abilities.
 *
 * @since 1.0.0
 */
import { ref } from 'vue'
import { __ } from '@wordpress/i18n'
import cx from '@/js/components/ui/cx.js'
import Logs from '@/js/pages/Logs.vue'
import AgentLog from './AgentLog.vue'

const TABS = [
    { id: 'activity', label: __( 'Activity', 'statute-seo' ) },
    { id: 'agent', label: __( 'AI agent', 'statute-seo' ) },
]

const active = ref('activity')
</script>

<style scoped>
.logs-tabs__bar {
    display: flex;
    gap: 6px;
    margin-bottom: 16px;
}
</style>
