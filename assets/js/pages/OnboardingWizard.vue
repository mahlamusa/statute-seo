<template>
  <div class="onboarding">
    <div class="onboarding__inner">

      <!-- Brand header -->
      <div class="onboarding__brand">
        <div class="onboarding__logo" aria-hidden="true">§</div>
        <div class="onboarding__brand-text">
          <span class="onboarding__brand-name">{{ __( 'Statute SEO', 'statute-seo' ) }}</span>
          <span class="onboarding__brand-tag">{{ __( 'Setup', 'statute-seo' ) }}</span>
        </div>
      </div>

      <!-- Progress indicator -->
      <div class="onboarding__steps">
        <div
          v-for="(s, i) in steps"
          :key="i"
          class="onboarding__step"
          :class="{
            'is-active': i === currentStep,
            'is-done': i < currentStep,
          }"
        >
          <span class="onboarding__step-num">{{ i + 1 }}</span>
          <span class="onboarding__step-label">{{ s.label }}</span>
        </div>
      </div>

      <!-- Step content card -->
      <div class="card card--lg onboarding__card">
        <Transition name="slide" mode="out-in">
          <WelcomeStep
            v-if="currentStep === 0"
            key="welcome"
            @next="next"
            @skip="skipSetup"
          />
          <PostTypesStep
            v-else-if="currentStep === 1"
            key="posttypes"
            v-model:postTypes="settings.optimization.post_types"
            :options="postTypeOptions"
            @next="saveAndNext"
            @back="prev"
            @skip="next"
          />
          <MigrationStep
            v-else-if="currentStep === 2"
            key="migration"
            ref="migrationStepRef"
            @next="next"
            @back="prev"
            @skip="next"
          />
          <DoneStep
            v-else-if="currentStep === 3"
            key="done"
            :settings="settings"
            @next="completeWizard"
            @finish="finishTo"
          />
        </Transition>

        <!--
          Footer navigation. Owns Back / Skip / Continue for every step so
          the steps themselves only render their step-specific actions.
        -->
        <div class="onboarding__nav">
          <button
            v-if="currentStep > 0 && currentStep < LAST_STEP"
            class="btn btn--ghost"
            @click="prev"
          >
            {{ __( 'Back', 'statute-seo' ) }}
          </button>
          <div class="onboarding__nav-spacer"></div>
          <button
            v-if="currentStep > 0 && currentStep < LAST_STEP"
            class="btn btn--ghost btn--sm"
            @click="next"
          >
            {{ __( 'Skip for now', 'statute-seo' ) }}
          </button>
          <button
            v-if="currentStep === 0"
            class="btn btn--primary"
            @click="next"
          >
            {{ __( 'Get Started', 'statute-seo' ) }} &rarr;
          </button>
          <button
            v-else-if="currentStep === 1"
            class="btn btn--primary"
            :disabled="saving"
            @click="saveAndNext"
          >
            {{ saving ? __( 'Saving…', 'statute-seo' ) : __( 'Continue →', 'statute-seo' ) }}
          </button>
          <button
            v-else-if="currentStep === 2"
            class="btn btn--primary"
            @click="next"
          >
            {{ __( 'Continue →', 'statute-seo' ) }}
          </button>
          <button
            v-else-if="currentStep === LAST_STEP"
            class="btn btn--primary"
            :disabled="completing"
            @click="completeWizard"
          >
            {{ completing ? __( 'Finishing…', 'statute-seo' ) : __( 'Go to Dashboard →', 'statute-seo' ) }}
          </button>
        </div>
      </div>

      <!-- Footer help link -->
      <p class="onboarding__footer dim">{{ __( 'Need help? Check the docs or contact support.', 'statute-seo' ) }}</p>

    </div>
  </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { __ } from '@wordpress/i18n'
import { message } from 'ant-design-vue'
import api from '@/js/api'
import WelcomeStep from './onboarding/WelcomeStep.vue'
import PostTypesStep from './onboarding/PostTypesStep.vue'
import MigrationStep from './onboarding/MigrationStep.vue'
import DoneStep from './onboarding/DoneStep.vue'

const currentStep = ref(0)
const saving = ref(false)
const completing = ref(false)
const migrationStepRef = ref(null)

// 4 steps. The previous "API Key" step was removed when AI features moved
// to Statute Cloud; the cloud connection is now offered as an optional
// suggested action on the final Complete step instead of a forced step.
const steps = computed( () => [
  { label: __( 'Welcome', 'statute-seo' ) },
  { label: __( 'Post Types', 'statute-seo' ) },
  { label: __( 'Migration', 'statute-seo' ) },
  { label: __( 'Complete', 'statute-seo' ) },
] )
const LAST_STEP = 3

const config = window.statuteSeoConfig || {}
const existingSettings = config.settings || {}

const postTypeOptions = (config.postTypeOptions || []).map((pt) => ({
  label: pt.label || pt.value,
  value: pt.value,
}))

const settings = reactive({
  optimization: {
    post_types: existingSettings.optimization?.post_types || ['post', 'page'],
  },
})

function goToStep(i) {
  currentStep.value = i
}

function prev() {
  if (currentStep.value > 0) {
    currentStep.value--
  }
}

function next() {
  if (currentStep.value < LAST_STEP) {
    currentStep.value++
  }
}

async function saveAndNext() {
  saving.value = true
  try {
    const payload = {}
    if (currentStep.value === 1) {
      // Post Types step — persist the selection.
      payload.optimization = { post_types: settings.optimization.post_types }
    }
    if (Object.keys(payload).length > 0) {
      await api.post('/settings', { settings: payload })
    }
    next()
  } catch (e) {
    message.error(e.response?.data?.message || 'Failed to save settings')
  } finally {
    saving.value = false
  }
}

async function skipSetup() {
  try {
    await api.post('/settings/onboarding-complete')
    goToDashboard()
  } catch {
    goToDashboard()
  }
}

async function completeWizard() {
  completing.value = true
  try {
    await api.post('/settings/onboarding-complete')
  } catch {
    // Continue to dashboard even if the call fails
  } finally {
    completing.value = false
    goToDashboard()
  }
}

function goToDashboard() {
  window.location.href = (config.adminUrl || '/wp-admin/') + 'admin.php?page=statute-seo'
}

/**
 * Mark onboarding complete and navigate to a specific destination from the
 * final Complete step. Used by the "Run first audit" and "Configure modules"
 * shortcuts in DoneStep so the user lands directly on the requested screen
 * rather than the dashboard.
 *
 * @param {string} destination One of 'audit', 'modules', or anything else
 *                             (treated as the dashboard).
 */
async function finishTo(destination) {
  completing.value = true
  try {
    await api.post('/settings/onboarding-complete')
  } catch {
    // Continue to the destination even if marking complete fails.
  } finally {
    completing.value = false
    const base = (config.adminUrl || '/wp-admin/') + 'admin.php?page='
    if ( destination === 'audit' ) {
      window.location.href = base + 'statute-seo-site-auditor'
    } else if ( destination === 'modules' ) {
      window.location.href = base + 'statute-seo-modules'
    } else {
      goToDashboard()
    }
  }
}

// When the cloud OAuth callback redirects back to the wizard with
// ?cloud_connected=1 (or ?cloud_error=...), jump straight to the final
// Complete step where the connect card lives. Honors saved
// onboarding-complete state by simply landing on the relevant step — the
// user can then click "Go to Dashboard" to finish.
onMounted(() => {
  const params = new URLSearchParams(window.location.search)
  if ( params.get('cloud_connected') || params.get('cloud_error') ) {
    currentStep.value = LAST_STEP
  }
})
</script>

<style scoped>
.onboarding {
  min-height: 100vh;
  background: var(--bg);
  padding: 48px 24px;
}

.onboarding__inner {
  max-width: 720px;
  margin: 0 auto;
}

.onboarding__brand {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-bottom: 32px;
}

.onboarding__logo {
  width: 44px;
  height: 44px;
  border-radius: 2px;
  background: var(--ink);
  color: var(--gold);
  display: grid;
  place-items: center;
  font-family: var(--serif);
  font-weight: 700;
  font-size: 26px;
  line-height: 1;
}

.onboarding__brand-text {
  display: flex;
  flex-direction: column;
}

.onboarding__brand-name {
  font-family: var(--serif);
  font-weight: 600;
  font-size: 19px;
  color: var(--ink);
}

.onboarding__brand-tag {
  font-size: 9.5px;
  letter-spacing: 0.22em;
  text-transform: uppercase;
  color: var(--gold);
  font-weight: 600;
  margin-top: 4px;
}

.onboarding__steps {
  display: flex;
  gap: 8px;
  margin-bottom: 24px;
}

.onboarding__step {
  flex: 1;
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 10px 14px;
  background: var(--surface-2);
  border: 1px solid var(--line);
  border-radius: var(--radius-sm);
  font-size: 13px;
  color: var(--ink-3);
}

.onboarding__step-num {
  width: 22px;
  height: 22px;
  border-radius: 50%;
  background: var(--line);
  color: var(--ink-2);
  display: grid;
  place-items: center;
  font-size: 11px;
  font-weight: 600;
  flex-shrink: 0;
}

.onboarding__step-label {
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.onboarding__step.is-active {
  background: var(--surface);
  border-color: var(--accent);
  color: var(--ink);
}

.onboarding__step.is-active .onboarding__step-num {
  background: var(--accent);
  color: var(--accent-ink);
}

.onboarding__step.is-done .onboarding__step-num {
  background: var(--green);
  color: #fff;
}

.onboarding__card {
  padding: 32px;
}

.onboarding__nav {
  display: flex;
  align-items: center;
  gap: 10px;
  border-top: 1px solid var(--line);
  padding-top: 24px;
  margin-top: 32px;
}

.onboarding__nav-spacer {
  flex: 1;
}

.onboarding__footer {
  text-align: center;
  margin-top: 24px;
  font-size: 12.5px;
}

/* Step transition */
.slide-enter-active,
.slide-leave-active {
  transition: opacity 160ms ease, transform 160ms ease;
}

.slide-enter-from {
  opacity: 0;
  transform: translateX(20px);
}

.slide-leave-to {
  opacity: 0;
  transform: translateX(-20px);
}

@media (prefers-reduced-motion: reduce) {
  .slide-enter-active,
  .slide-leave-active {
    transition: none;
  }
}

@media (max-width: 600px) {
  .onboarding {
    padding: 24px 16px;
  }

  .onboarding__card {
    padding: 20px;
  }

  .onboarding__step-label {
    display: none;
  }
}
</style>
