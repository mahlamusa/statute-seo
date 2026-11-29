<template>
    <section class="card ai-costs">
        <div class="eyebrow">{{ __( 'What each action costs', 'statute-seo' ) }}</div>

        <table v-if="rows.length" class="ai-costs__table">
            <thead>
                <tr>
                    <th scope="col">{{ __( 'Action', 'statute-seo' ) }}</th>
                    <th scope="col" class="ai-costs__num">{{ __( 'Credits', 'statute-seo' ) }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in rows" :key="row.action">
                    <td>
                        <div class="ai-costs__label">{{ row.label }}</div>
                        <div v-if="row.description" class="dim ai-costs__desc">{{ row.description }}</div>
                        <div v-if="planNote(cloud, row.action)" class="ai-costs__plan">{{ planNote(cloud, row.action) }}</div>
                    </td>
                    <td class="ai-costs__num mono">{{ formatCost(row) }}</td>
                </tr>
            </tbody>
        </table>

        <p v-else class="dim ai-costs__empty">
            {{ cloud.loading ? __( 'Loading prices…', 'statute-seo' ) : __( 'Prices are not available yet. Each AI button still shows its cost when Statute Cloud reports it.', 'statute-seo' ) }}
        </p>
    </section>
</template>

<script setup>
/**
 * Statute SEO - Cost table on the AI page.
 *
 * Lists what each action costs exactly as Statute Cloud publishes it in
 * `GET /v1/account`, read from the cloud context, with the plan an action
 * needs when the current plan ranks too low. The Content AI writing rows
 * come from the same `pricing.writing` block as the editor estimate. Shows a "not available yet"
 * note when the cloud does not report prices.
 *
 * @since 1.0.0
 */
import { computed } from 'vue'
import { __, sprintf } from '@wordpress/i18n'
import { useCloudContext } from '@/js/cloud/cloudContext'
import { costRows, planNote } from './aiCatalog'

const cloud = useCloudContext()

const rows = computed(() => costRows(cloud))

/**
 * Cost text for a row.
 *
 * @since 1.0.0
 *
 * @param {Object} row Row from costRows().
 * @returns {string} For example "2", "Free", "1 per 10 keywords", "1 per 10 keywords a day", "1 per 1,000 words" or "1 + 1 per check it sends a fix for, up to 10".
 */
function formatCost(row) {
    if (row.kind === 'optimize') {
        /* translators: 1: base credits, 2: credits per SEO check the AI sends a fix for, 3: most credits one post can cost */
        return sprintf( __( '%1$d + %2$d per check it sends a fix for, up to %3$d', 'statute-seo' ), row.base, row.perMetric, row.max )
    }
    if (row.kind === 'rank_check') {
        /* translators: 1: credits per batch of tracked keywords, 2: keywords in a batch */
        return sprintf( __( '%1$d per %2$d keywords a day', 'statute-seo' ), row.cost, row.perKeywords )
    }
    if (row.kind === 'per_words') {
        /* translators: 1: credits, 2: words written for those credits, for example 1,000 */
        return sprintf( __( '%1$d per %2$s words', 'statute-seo' ), row.cost, row.perWords.toLocaleString() )
    }
    if (row.kind === 'per_ten') {
        /* translators: %d: credits per 10 keywords */
        return sprintf( __( '%d per 10 keywords', 'statute-seo' ), row.cost )
    }
    return row.cost === 0 ? __( 'Free', 'statute-seo' ) : String(row.cost)
}
</script>

<style scoped>
.ai-costs__table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 10px;
    font-size: 13px;
}
.ai-costs__table th {
    text-align: left;
    font-size: 11.5px;
    font-weight: 600;
    color: var(--ink-3);
    padding: 6px 0;
    border-bottom: 1px solid var(--line);
}
.ai-costs__table td {
    padding: 9px 0;
    border-bottom: 1px solid var(--line);
    vertical-align: top;
}
.ai-costs__table tr:last-child td {
    border-bottom: 0;
}
.ai-costs__num {
    text-align: right;
    white-space: nowrap;
    padding-left: 12px;
}
.ai-costs__label {
    font-weight: 500;
}
.ai-costs__desc {
    font-size: 12px;
    margin-top: 2px;
}
.ai-costs__plan {
    font-size: 12px;
    font-weight: 500;
    color: var(--ink-2);
    margin-top: 2px;
}
.ai-costs__empty {
    margin: 10px 0 0;
    font-size: 13px;
}
</style>
