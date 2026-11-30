<template>
    <section class="card agent-log">
        <div class="eyebrow">{{ __( 'AI agent log', 'statute-seo' ) }}</div>
        <p class="dim agent-log__lead">
            {{ __( 'Every change an AI agent made through the WordPress Abilities API, newest first: who, which ability, on what, the credits charged (or, for runs billed as they finish, the most the run could charge) and the result. Reads and refused calls are not listed. Entries are kept for 90 days.', 'statute-seo' ) }}
        </p>

        <form class="agent-log__filters" @submit.prevent="load(1)">
            <label class="agent-log__field">
                <span>{{ __( 'User', 'statute-seo' ) }}</span>
                <select v-model.number="filters.user_id" class="select" @change="load(1)">
                    <option :value="0">{{ __( 'Everyone', 'statute-seo' ) }}</option>
                    <option v-for="user in options.users" :key="user.id" :value="user.id">{{ user.name }}</option>
                </select>
            </label>
            <label class="agent-log__field">
                <span>{{ __( 'Ability', 'statute-seo' ) }}</span>
                <select v-model="filters.ability" class="select" @change="load(1)">
                    <option value="">{{ __( 'Any ability', 'statute-seo' ) }}</option>
                    <option v-for="name in options.abilities" :key="name" :value="name">{{ abilityLabel(name) }}</option>
                </select>
            </label>
        </form>

        <p v-if="error" class="agent-log__error" role="alert">
            {{ error }}
            <button type="button" class="btn btn--ghost btn--sm" @click="load(page)">{{ __( 'Retry', 'statute-seo' ) }}</button>
        </p>

        <p v-else-if="loading && !items.length" class="dim" role="status">{{ __( 'Loading…', 'statute-seo' ) }}</p>

        <p v-else-if="!items.length" class="dim agent-log__empty">
            {{ filtered
                ? __( 'No entries match these filters.', 'statute-seo' )
                : __( 'Nothing yet. Changes AI agents make through Statute SEO abilities are listed here.', 'statute-seo' ) }}
        </p>

        <div v-else class="agent-log__table-wrap" :aria-busy="loading ? 'true' : 'false'">
            <table class="table agent-log__table">
                <thead>
                    <tr>
                        <th scope="col">{{ __( 'Time', 'statute-seo' ) }}</th>
                        <th scope="col">{{ __( 'User', 'statute-seo' ) }}</th>
                        <th scope="col">{{ __( 'Ability', 'statute-seo' ) }}</th>
                        <th scope="col">{{ __( 'Objects', 'statute-seo' ) }}</th>
                        <th scope="col" class="agent-log__num">{{ __( 'Credits', 'statute-seo' ) }}</th>
                        <th scope="col">{{ __( 'Result', 'statute-seo' ) }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="item in rows" :key="item.id">
                        <td class="agent-log__date">{{ item.date }}</td>
                        <td>{{ item.user_name || '—' }}</td>
                        <td class="mono">{{ abilityLabel(item.ability) }}</td>
                        <td class="dim">
                            <template v-if="item.objects">
                                {{ item.objects.label }}
                                <template v-for="(object, index) in item.objects.items" :key="object.id">
                                    <a v-if="object.url" :href="object.url">{{ object.id }}</a><span v-else>{{ object.id }}</span><template v-if="index < item.objects.items.length - 1">, </template>
                                </template>
                                <template v-if="item.objects.more">{{ ' ' + item.objects.more }}</template>
                            </template>
                            <span v-else-if="item.job_id" class="mono" :title="item.job_id">{{ jobLabel(item.job_id) }}</span>
                            <template v-else>—</template>
                        </td>
                        <td class="agent-log__num mono">{{ creditsLabel(item.credits, item.credit_estimate) }}</td>
                        <td>
                            <Pill :tone="resultTone(item.result)">{{ resultLabel(item.result) }}</Pill>
                            <div v-if="item.error_code" class="dim agent-log__small mono">{{ item.error_code }}</div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-if="pages > 1" class="row agent-log__pager">
            <span class="dim">{{ sprintf( /* translators: %d: number of log entries. */ _n( '%d entry', '%d entries', total, 'statute-seo' ), total ) }}</span>
            <div class="row" style="gap: 6px;">
                <button type="button" class="btn btn--ghost btn--sm" :disabled="page <= 1 || loading" @click="load(page - 1)">{{ __( 'Previous', 'statute-seo' ) }}</button>
                <span class="dim">{{ sprintf( /* translators: 1: current page, 2: number of pages. */ __( 'Page %1$d of %2$d', 'statute-seo' ), page, pages ) }}</span>
                <button type="button" class="btn btn--ghost btn--sm" :disabled="page >= pages || loading" @click="load(page + 1)">{{ __( 'Next', 'statute-seo' ) }}</button>
            </div>
        </div>
    </section>
</template>

<script setup>
/**
 * Statute SEO - AI agent tab of Status & Tools > Logs.
 *
 * Lists the runs of Statute SEO abilities that write, made by AI agents,
 * 20 a page, filterable by user and ability. Posts the viewer may edit
 * link to their edit screen, and a run with a job and no objects shows
 * its short job ID.
 *
 * @since 1.0.0
 */
import { computed, onMounted, reactive, ref } from 'vue'
import { __, _n, sprintf } from '@wordpress/i18n'
import Pill from '@/js/components/ui/Pill.vue'
import { abilityLabel, agentLogFilters, creditsLabel, jobLabel, listAgentLog, objectsSummary, resultLabel, resultTone } from './agentLog'

const filters = reactive({ user_id: 0, ability: '' })
const options = reactive({ users: [], abilities: [] })
const items = ref([])
const total = ref(0)
const page = ref(1)
const pages = ref(0)
const loading = ref(false)
const error = ref('')

let requestId = 0

const filtered = computed(() => filters.user_id > 0 || filters.ability !== '')
const rows = computed(() => items.value.map((item) => ({ ...item, objects: objectsSummary(item.object_type, item.object_ids, item.edit_links) })))

/**
 * Load a page of rows with the current filters.
 *
 * A slower answer to an older request is ignored.
 *
 * @since 1.0.0
 *
 * @param {number} target Page number.
 * @returns {Promise<void>}
 */
async function load(target) {
    const id = ++requestId
    loading.value = true
    error.value = ''
    try {
        const result = await listAgentLog(filters, target)
        if (id !== requestId) return
        items.value = result.items || []
        total.value = result.total || 0
        page.value = result.page || target
        pages.value = result.pages || 0
    } catch (e) {
        if (id === requestId) error.value = e?.response?.data?.message || __( 'Could not load the AI agent log.', 'statute-seo' )
    } finally {
        if (id === requestId) loading.value = false
    }
}

onMounted(async () => {
    load(1)
    try {
        Object.assign(options, await agentLogFilters())
    } catch {
        /* The list still works without the filter options. */
    }
})
</script>

<style scoped>
.agent-log__lead {
    margin: 6px 0 14px;
    font-size: 13px;
}
.agent-log__filters {
    display: flex;
    flex-wrap: wrap;
    gap: 10px 12px;
    margin-bottom: 16px;
}
.agent-log__field {
    display: flex;
    flex-direction: column;
    gap: 4px;
    min-width: 160px;
    font-size: 12px;
    color: var(--ink-2);
}
.agent-log__table-wrap {
    overflow-x: auto;
}
.agent-log__table {
    width: 100%;
}
.agent-log__date {
    white-space: nowrap;
    font-size: 12.5px;
}
.agent-log__small {
    margin-top: 2px;
    font-size: 11.5px;
}
.agent-log__num {
    text-align: right;
    white-space: nowrap;
}
.agent-log__pager {
    justify-content: space-between;
    align-items: center;
    margin-top: 14px;
    font-size: 12.5px;
}
.agent-log__error {
    color: var(--red);
    font-size: 13px;
}
.agent-log__empty {
    font-size: 13px;
}
</style>
