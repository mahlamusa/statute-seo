<template>
    <span v-if="direction" :class="['rank-delta', `rank-delta--${direction}`]" :title="title">
        <Icon v-if="direction === 'up'" name="arrow-up" :size="11" />
        <Icon v-else-if="direction === 'down'" name="arrow-down" :size="11" />
        <span class="mono">{{ direction === 'same' ? '=' : Math.abs(delta) }}</span>
        <span class="screen-reader-text">{{ title }}</span>
    </span>
    <span v-else class="dim">—</span>
</template>

<script setup>
/**
 * Statute SEO - Change in a keyword's position since the previous check.
 *
 * Green arrow up when the keyword moved up, red arrow down when it dropped,
 * "=" when it held. Used by the rank tracking panel and the editor drawer.
 *
 * @since 1.0.0
 */
import { computed } from 'vue'
import { __, _n, sprintf } from '@wordpress/i18n'
import Icon from '@/js/components/ui/Icon.vue'
import { deltaDirection } from '@/js/cloud/rankTracking'

const props = defineProps({
    // Positions gained (positive) or lost (negative); null when unknown.
    delta: { type: Number, default: null },
})

const direction = computed(() => deltaDirection(props.delta))

const title = computed(() => {
    const places = Math.abs(props.delta || 0)
    if (direction.value === 'up') {
        /* translators: %d: positions gained */
        return sprintf( _n( 'Up %d position', 'Up %d positions', places, 'statute-seo' ), places )
    }
    if (direction.value === 'down') {
        /* translators: %d: positions lost */
        return sprintf( _n( 'Down %d position', 'Down %d positions', places, 'statute-seo' ), places )
    }
    return __( 'No change', 'statute-seo' )
})
</script>

<style scoped>
.rank-delta {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    font-size: 12.5px;
}
.rank-delta--up {
    color: var(--green, #15803d);
}
.rank-delta--down {
    color: var(--red, #b91c1c);
}
</style>
