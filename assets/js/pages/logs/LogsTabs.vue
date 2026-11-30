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
                @click="select(tab.id)"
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
 * made by AI agents through the Statute SEO abilities. The open sub-tab is
 * kept in the URL hash (`#logs/agent`), so a link can open the AI agent tab.
 *
 * @since 1.0.0
 */
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { __ } from '@wordpress/i18n'
import cx from '@/js/components/ui/cx.js'
import Logs from '@/js/pages/Logs.vue'
import AgentLog from './AgentLog.vue'
import { logsTabFromHash, logsTabHash } from './logsTab'

const TABS = [
    { id: 'activity', label: __( 'Activity', 'statute-seo' ) },
    { id: 'agent', label: __( 'AI agent', 'statute-seo' ) },
]

const active = ref(logsTabFromHash(window.location.hash))

/**
 * Put a hash in the URL without adding a history entry.
 *
 * @since 1.0.0
 *
 * @param {string} hash Hash, or an empty string for none.
 * @returns {void}
 */
function writeHash(hash) {
    if (!window.history?.replaceState || window.location.hash === hash) return
    window.history.replaceState(null, '', window.location.pathname + window.location.search + hash)
}

/**
 * Open a sub-tab and keep it in the URL hash.
 *
 * @since 1.0.0
 *
 * @param {string} tab Sub-tab.
 * @returns {void}
 */
function select(tab) {
    active.value = tab
    writeHash(logsTabHash(tab))
}

/**
 * Open the sub-tab a changed URL hash names.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function onHashChange() {
    active.value = logsTabFromHash(window.location.hash)
}

onMounted(() => window.addEventListener('hashchange', onHashChange))

// Leaving the Logs tab drops the sub-tab hash, so it does not follow the other Status & Tools tabs.
onBeforeUnmount(() => {
    window.removeEventListener('hashchange', onHashChange)
    if (logsTabHash(active.value)) writeHash('')
})
</script>

<style scoped>
.logs-tabs__bar {
    display: flex;
    gap: 6px;
    margin-bottom: 16px;
}
</style>
