<template>
  <div style="text-align: center; padding: 16px 0;">
    <div class="done-step__check">
      <Icon name="check" :size="32" />
    </div>
    <div class="eyebrow" style="margin-bottom: 8px;">{{ __( 'Setup complete', 'seo-maestro' ) }}</div>
    <!-- eslint-disable-next-line vue/no-v-html -->
    <h1 class="h1" style="margin-bottom: 12px;" v-html="headline" />
    <p class="dim" style="font-size: 14.5px; line-height: 1.6; max-width: 480px; margin: 0 auto 28px;">
      {{ __( 'Your site is now connected to SEO Maestro. Run your first audit to see how your content scores, then dive into the modules and settings to tune things.', 'seo-maestro' ) }}
    </p>

    <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
      <button class="btn btn--primary" @click="finish('dashboard')">
        {{ __( 'Go to Dashboard', 'seo-maestro' ) }} <Icon name="arrow-right" :size="12" />
      </button>
      <button class="btn" @click="finish('audit')">{{ __( 'Run first audit', 'seo-maestro' ) }}</button>
      <button class="btn btn--ghost" @click="finish('modules')">{{ __( 'Configure modules', 'seo-maestro' ) }}</button>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { __ } from '@wordpress/i18n'
import Icon from '@/js/components/ui/Icon.vue'

const props = defineProps({
  settings: { type: Object, default: () => ({}) },
})

const emit = defineEmits(['finish'])

const headline = computed( () => __( "You're <em>all set.</em>", 'seo-maestro' ) )

const apiKeyStatus = computed(() => {
  return props.settings.api?.openai_api_key ? 'Configured' : 'Not set'
})

const postTypesDisplay = computed(() => {
  const types = props.settings.optimization?.post_types
  if (Array.isArray(types) && types.length) {
    return types.join(', ')
  }
  return 'post, page'
})

function finish(destination) {
  emit('finish', destination)
}
</script>

<style scoped>
.done-step__check {
  width: 72px;
  height: 72px;
  border-radius: 50%;
  background: var(--green-soft);
  color: var(--green);
  display: grid;
  place-items: center;
  margin: 0 auto 24px;
}

.h1 em {
  font-style: normal;
  color: var(--accent);
  border-bottom: 4px solid var(--accent);
  padding-bottom: 2px;
}
</style>
