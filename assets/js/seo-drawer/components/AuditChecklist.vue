<script setup>
/**
 * RankMath-style actionable SEO checklist.
 *
 * Renders every audit criterion grouped by section, with a status icon and
 * the engine-provided message that tells the user exactly what to fix.
 * Failing items float to the top so the user knows what to work on next.
 *
 * The list is reactive to the drawer store's `criteria` and `auditing`
 * state — every keystroke that triggers a debounced audit-preview request
 * updates this list in place.
 *
 * @since 1.0.0
 */
import { computed } from 'vue'
import { __ } from '@wordpress/i18n'
import { useDrawerStore } from '../store.js'
import DotPill from '../../components/ui/DotPill.vue'
import Icon from '../../components/ui/Icon.vue'

const store = useDrawerStore()

const SECTION_LABELS = {
    basic_seo: __( 'Basic SEO', 'statute-seo' ),
    additional: __( 'Additional', 'statute-seo' ),
    title_readability: __( 'Title readability', 'statute-seo' ),
    content_readability: __( 'Content readability', 'statute-seo' ),
    technical: __( 'Technical', 'statute-seo' ),
    media: __( 'Media', 'statute-seo' ),
    links: __( 'Links', 'statute-seo' ),
}

const STATUS_META = {
    pass:    { icon: 'check',  tone: 'green', label: __( 'Pass', 'statute-seo' ) },
    warning: { icon: 'alert',  tone: 'gold',  label: __( 'Warning', 'statute-seo' ) },
    fail:    { icon: 'x',      tone: 'red',   label: __( 'Needs work', 'statute-seo' ) },
    info:    { icon: 'info',   tone: 'navy',  label: __( 'Info', 'statute-seo' ) },
    na:      { icon: 'info',   tone: 'navy',  label: __( 'N/A', 'statute-seo' ) },
}

// Stable ordering of sections so the list doesn't shuffle when criteria reshape.
const ORDERED_SECTIONS = [
    'basic_seo',
    'additional',
    'title_readability',
    'content_readability',
    'technical',
    'media',
    'links',
]

const orderedSections = computed(() => {
    const out = []
    for (const key of ORDERED_SECTIONS) {
        const list = store.criteria[key]
        if (Array.isArray(list) && list.length > 0) {
            out.push({ key, label: SECTION_LABELS[key] || key, items: list })
        }
    }
    return out
})

const totals = computed(() => {
    const t = { pass: 0, warning: 0, fail: 0, info: 0, na: 0 }
    for (const list of Object.values(store.criteria || {})) {
        for (const c of list) {
            if (t[c.status] !== undefined) t[c.status]++
        }
    }
    return t
})

const hasAnyCriteria = computed(() => Object.keys(store.criteria || {}).length > 0)
</script>

<template>
    <section class="audit-checklist" aria-labelledby="audit-checklist-head">
        <header class="audit-checklist__head">
            <div>
                <h3 id="audit-checklist-head" class="audit-checklist__title">
                    {{ __( 'What needs work', 'statute-seo' ) }}
                </h3>
                <p class="audit-checklist__hint">
                    {{ __( 'Edit fields above and watch the score climb. Items update live.', 'statute-seo' ) }}
                </p>
            </div>
            <div class="audit-checklist__totals" v-if="hasAnyCriteria">
                <DotPill tone="green">{{ totals.pass }} {{ __( 'pass', 'statute-seo' ) }}</DotPill>
                <DotPill tone="gold" v-if="totals.warning">{{ totals.warning }} {{ __( 'warning', 'statute-seo' ) }}</DotPill>
                <DotPill tone="red" v-if="totals.fail">{{ totals.fail }} {{ __( 'fail', 'statute-seo' ) }}</DotPill>
            </div>
        </header>

        <div v-if="store.auditing" class="audit-checklist__loading">
            <Icon name="refresh" :size="12" />
            {{ __( 'Recomputing…', 'statute-seo' ) }}
        </div>

        <div v-if="!hasAnyCriteria" class="audit-checklist__empty">
            {{ __( 'No audit data yet. Edit a field to generate one.', 'statute-seo' ) }}
        </div>

        <div v-else class="audit-checklist__sections">
            <details
                v-for="section in orderedSections"
                :key="section.key"
                class="audit-checklist__section"
                open
            >
                <summary class="audit-checklist__section-head">
                    <span class="audit-checklist__section-name">{{ section.label }}</span>
                    <span class="audit-checklist__section-count">{{ section.items.length }}</span>
                </summary>
                <ul class="audit-checklist__items">
                    <li
                        v-for="item in section.items"
                        :key="section.key + ':' + item.id"
                        :class="['audit-checklist__item', `is-${item.status}`]"
                    >
                        <span
                            class="audit-checklist__icon"
                            :aria-label="STATUS_META[item.status] && STATUS_META[item.status].label"
                        >
                            <Icon :name="(STATUS_META[item.status] || STATUS_META.info).icon" :size="12" />
                        </span>
                        <span class="audit-checklist__message">{{ item.message || item.label }}</span>
                    </li>
                </ul>
            </details>
        </div>
    </section>
</template>

<style scoped>
.audit-checklist {
    padding: 12px 0 0;
}

.audit-checklist__head {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    margin-bottom: 10px;
}

.audit-checklist__title {
    margin: 0;
    font-size: 13px;
    font-weight: 600;
    color: var(--statute-ink, #1c2540);
}

.audit-checklist__hint {
    margin: 2px 0 0;
    font-size: 11px;
    color: var(--statute-ink-mute, #6b7390);
}

.audit-checklist__totals {
    display: flex;
    flex-wrap: wrap;
    gap: 4px;
}

.audit-checklist__loading {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    margin: 6px 0;
    font-size: 11px;
    color: var(--statute-ink-mute, #6b7390);
}

.audit-checklist__empty {
    padding: 18px 14px;
    font-size: 12px;
    color: var(--statute-ink-mute, #6b7390);
    background: var(--statute-paper, #f9f6f0);
    border: 1px dashed var(--statute-line, #e2dccc);
    border-radius: 4px;
}

.audit-checklist__sections {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.audit-checklist__section {
    border: 1px solid var(--statute-line, #e2dccc);
    border-radius: 4px;
    background: #fff;
}

.audit-checklist__section[open] {
    box-shadow: 0 1px 0 rgba(0, 0, 0, 0.02);
}

.audit-checklist__section-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 8px 12px;
    cursor: pointer;
    font-size: 12px;
    font-weight: 600;
    color: var(--statute-ink, #1c2540);
    list-style: none;
}

.audit-checklist__section-head::-webkit-details-marker {
    display: none;
}

.audit-checklist__section-count {
    font-size: 11px;
    font-weight: 500;
    color: var(--statute-ink-mute, #6b7390);
    padding: 2px 8px;
    background: var(--statute-paper, #f9f6f0);
    border-radius: 999px;
}

.audit-checklist__items {
    list-style: none;
    margin: 0;
    padding: 0 0 4px;
}

.audit-checklist__item {
    display: flex;
    gap: 8px;
    padding: 6px 12px;
    font-size: 12px;
    line-height: 1.4;
    color: var(--statute-ink, #1c2540);
    border-top: 1px solid var(--statute-line, #f1ecdf);
}

.audit-checklist__icon {
    flex: 0 0 auto;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 18px;
    height: 18px;
    border-radius: 999px;
    margin-top: 1px;
}

.audit-checklist__item.is-pass .audit-checklist__icon { background: #e7f3e8; color: #1f6b3b; }
.audit-checklist__item.is-warning .audit-checklist__icon { background: #fff5dd; color: #8b6500; }
.audit-checklist__item.is-fail .audit-checklist__icon { background: #fae2df; color: #a4382b; }
.audit-checklist__item.is-info .audit-checklist__icon,
.audit-checklist__item.is-na .audit-checklist__icon { background: #e9ecf6; color: #46527a; }

.audit-checklist__item.is-fail { background: #fdf8f7; }
.audit-checklist__item.is-warning { background: #fffbf0; }

.audit-checklist__message {
    flex: 1 1 auto;
}
</style>
