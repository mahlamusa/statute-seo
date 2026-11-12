<template>
  <div>
    <div class="eyebrow" style="margin-bottom: 6px;">
      {{ sprintf(
        /* translators: 1: current step number, 2: total steps */
        __( 'Step %1$d of %2$d', 'statute-seo' ),
        stepNumber,
        stepCount,
      ) }}
    </div>
    <h2 class="h2" style="margin-bottom: 8px;">{{ __( 'Which post types should we optimize?', 'statute-seo' ) }}</h2>
    <p class="dim" style="margin-bottom: 24px;">
      {{ __( 'Pick the content you want Statute SEO to score, audit, and optimize. You can change this later in Settings > Optimization.', 'statute-seo' ) }}
    </p>

    <div class="grid-2" style="margin-bottom: 28px;">
      <label
        v-for="opt in options"
        :key="opt.value"
        :class="cx('post-type-card', selected.includes(opt.value) && 'is-on')"
      >
        <input
          type="checkbox"
          :checked="selected.includes(opt.value)"
          @change="togglePostType(opt.value)"
          style="display: none;"
        />
        <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px;">
          <div>
            <div style="font-weight: 600; color: var(--ink);">{{ opt.label }}</div>
            <div class="dim" style="font-size: 12.5px;">{{ opt.value }}</div>
          </div>
          <Toggle
            :model-value="selected.includes(opt.value)"
            @update:model-value="togglePostType(opt.value)"
          />
        </div>
      </label>
    </div>

    <p v-if="!options.length" class="dim" style="font-style: italic;">
      {{ __( 'No public post types found.', 'statute-seo' ) }}
    </p>

    <div style="display: flex; gap: 10px;">
      <button
        class="btn btn--primary"
        :disabled="!selected.length"
        @click="emit('next', selected)"
      >
        {{ __( 'Continue', 'statute-seo' ) }} <Icon name="arrow-right" :size="12" />
      </button>
      <button class="btn btn--ghost btn--sm" @click="emit('back')">{{ __( 'Back', 'statute-seo' ) }}</button>
      <button class="btn btn--ghost btn--sm" style="margin-left: auto;" @click="emit('skip')">{{ __( 'Skip for now', 'statute-seo' ) }}</button>
    </div>
  </div>
</template>

<script setup>
import { ref, watch } from 'vue'
import { __, sprintf } from '@wordpress/i18n'
import Toggle from '@/js/components/ui/Toggle.vue'
import Icon from '@/js/components/ui/Icon.vue'
import cx from '@/js/components/ui/cx.js'

const props = defineProps({
  postTypes: { type: Array, default: () => ['post', 'page'] },
  options: { type: Array, default: () => [] },
  // Position of this step and number of steps, from the wizard.
  stepNumber: { type: Number, required: true },
  stepCount: { type: Number, required: true },
})

const emit = defineEmits(['update:postTypes', 'next', 'back', 'skip'])

const selected = ref([...props.postTypes])

watch(
  () => props.postTypes,
  (val) => {
    selected.value = [...val]
  },
)

function togglePostType(value) {
  const idx = selected.value.indexOf(value)
  if (idx === -1) {
    selected.value = [...selected.value, value]
  } else {
    selected.value = selected.value.filter((v) => v !== value)
  }
  emit('update:postTypes', selected.value)
}
</script>

<style scoped>
.post-type-card {
  display: block;
  padding: 16px;
  border: 1px solid var(--line);
  border-radius: var(--radius-sm);
  background: var(--surface);
  cursor: pointer;
  transition: border-color 0.15s, background 0.15s;
}
.post-type-card:hover { border-color: var(--line-2); }
.post-type-card.is-on { border-color: var(--accent); background: var(--accent-soft); }
</style>
