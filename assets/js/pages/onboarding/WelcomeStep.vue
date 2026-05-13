<template>
  <div class="welcome-step">
    <div class="eyebrow" style="margin-bottom: 8px;">{{ __( 'Welcome to Statute SEO', 'statute-seo' ) }}</div>
    <h1 class="h1" style="margin-bottom: 12px;">{{ __( "Let's get your site set up for search.", 'statute-seo' ) }}</h1>
    <p class="dim" style="font-size: 14.5px; line-height: 1.6;">
      {{ __( "We'll walk you through a few quick steps: connecting your AI provider, picking which post types to optimize, and (optionally) importing data from another SEO plugin.", 'statute-seo' ) }}
    </p>

    <div class="welcome-step__features">
      <div v-for="feature in features" :key="feature.icon" class="welcome-step__feature">
        <div class="welcome-step__feature-icon">
          <Icon :name="feature.icon" :size="18" />
        </div>
        <div>
          <div class="welcome-step__feature-title">{{ feature.title }}</div>
          <div class="dim" style="font-size: 13px;">{{ feature.description }}</div>
        </div>
      </div>
    </div>

    <div style="display: flex; gap: 10px; margin-top: 28px;">
      <button class="btn btn--primary" @click="emit('next')">
        {{ __( 'Get started', 'statute-seo' ) }} <Icon name="arrow-right" :size="12" />
      </button>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { __ } from '@wordpress/i18n'
import Icon from '@/js/components/ui/Icon.vue'

const emit = defineEmits(['next'])

const features = computed( () => [
  {
    icon: 'wand',
    title: __( 'AI optimization', 'statute-seo' ),
    description: __( 'Generate titles, meta, and content suggestions.', 'statute-seo' ),
  },
  {
    icon: 'audit',
    title: __( 'Site auditor', 'statute-seo' ),
    description: __( 'Find issues across all your pages in one pass.', 'statute-seo' ),
  },
  {
    icon: 'plug',
    title: __( 'Migrations', 'statute-seo' ),
    description: __( 'Import settings and meta from Yoast, RankMath, or AIOSEO.', 'statute-seo' ),
  },
] )
</script>

<style scoped>
.welcome-step {
  padding: var(--space-4) 0;
}

.welcome-step__features {
  display: flex;
  flex-direction: column;
  gap: 12px;
  margin-top: 24px;
}

.welcome-step__feature {
  display: flex;
  align-items: flex-start;
  gap: 12px;
  padding: 14px 16px;
  border: 1px solid var(--line);
  border-radius: var(--radius);
  background: var(--surface-2, var(--surface));
}

.welcome-step__feature-icon {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 34px;
  height: 34px;
  border-radius: var(--radius-sm);
  background: color-mix(in srgb, var(--accent) 12%, transparent);
  color: var(--accent);
  flex-shrink: 0;
}

.welcome-step__feature-title {
  font-size: 13.5px;
  font-weight: 600;
  color: var(--ink);
  margin-bottom: 2px;
}
</style>
