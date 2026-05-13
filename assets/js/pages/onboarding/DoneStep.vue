<template>
  <div class="done-step">
    <div class="done-step__hero">
      <div class="done-step__check">
        <Icon name="check" :size="32" />
      </div>
      <div class="eyebrow" style="margin-bottom: 8px;">{{ __( 'Setup complete', 'statute-seo' ) }}</div>
      <!-- eslint-disable-next-line vue/no-v-html -->
      <h1 class="h1" style="margin-bottom: 12px;" v-html="headline" />
      <p class="dim" style="font-size: 14.5px; line-height: 1.6; max-width: 480px; margin: 0 auto;">
        {{ __( 'Your site is now connected to Statute SEO. Run your first audit to see how your content scores, then dive into the modules and settings to tune things.', 'statute-seo' ) }}
      </p>
    </div>

    <!-- Suggested next step: Connect Statute Cloud (optional) -->
    <div class="done-step__suggest">
      <div class="done-step__suggest-eyebrow">{{ __( 'Suggested next step', 'statute-seo' ) }}</div>

      <div v-if="loadingState" class="connect-state connect-state--loading">
        <Icon name="refresh" :size="14" />
        {{ __( 'Checking cloud connection…', 'statute-seo' ) }}
      </div>

      <div v-else-if="connected" class="connect-state connect-state--ok">
        <div class="connect-state__icon" aria-hidden="true">
          <Icon name="check" :size="18" />
        </div>
        <div class="connect-state__body">
          <div class="connect-state__title">{{ __( 'Connected to Statute Cloud', 'statute-seo' ) }}</div>
          <div class="connect-state__meta">
            <span v-if="account.email">{{ account.email }}</span>
            <span v-if="account.plan" class="connect-state__plan">
              <span class="dot" aria-hidden="true"></span>
              {{ planLabel(account.plan) }}
            </span>
            <span v-if="typeof account.credit_balance === 'number'" class="connect-state__credits">
              {{ sprintf(
                /* translators: %d: number of remaining AI credits */
                _n( '%d credit', '%d credits', account.credit_balance, 'statute-seo' ),
                account.credit_balance,
              ) }}
            </span>
          </div>
          <div v-if="error" class="connect-error connect-error--inline" role="alert">{{ error }}</div>
          <div class="connect-state__actions">
            <button
              type="button"
              class="btn btn--ghost btn--sm"
              :disabled="connecting || disconnecting"
              @click="startConnect"
            >
              <Icon name="refresh" :size="12" />
              {{ connecting ? __( 'Opening cloud…', 'statute-seo' ) : __( 'Reconnect', 'statute-seo' ) }}
            </button>
            <button
              type="button"
              class="btn btn--ghost btn--sm connect-state__danger"
              :disabled="connecting || disconnecting"
              @click="disconnect"
            >
              {{ disconnecting ? __( 'Disconnecting…', 'statute-seo' ) : __( 'Disconnect', 'statute-seo' ) }}
            </button>
          </div>
        </div>
      </div>

      <div v-else class="connect-card">
        <div class="connect-card__head">
          <div class="connect-card__title">{{ __( 'Connect Statute Cloud', 'statute-seo' ) }}</div>
          <div class="connect-card__sub dim">
            {{ __( 'Optional — unlock AI optimization, keyword research, and bulk content generation. 100 free credits included.', 'statute-seo' ) }}
          </div>
        </div>

        <div v-if="error" class="connect-error" role="alert">{{ error }}</div>

        <div class="connect-card__actions">
          <button
            class="btn btn--accent"
            :disabled="connecting"
            @click="startConnect"
          >
            <Icon v-if="connecting" name="refresh" :size="13" />
            <Icon v-else name="link" :size="13" />
            {{ connecting ? __( 'Opening cloud…', 'statute-seo' ) : __( 'Connect Statute Cloud', 'statute-seo' ) }}
          </button>
          <span class="dim done-step__skip-hint">
            {{ __( "You can also connect later from Settings.", 'statute-seo' ) }}
          </span>
        </div>
      </div>
    </div>

    <div class="done-step__secondary">
      <button class="btn" @click="finish('audit')">{{ __( 'Run first audit', 'statute-seo' ) }}</button>
      <button class="btn btn--ghost" @click="finish('modules')">{{ __( 'Configure modules', 'statute-seo' ) }}</button>
    </div>
  </div>
</template>

<script setup>
/**
 * Onboarding final step: Setup complete.
 *
 * Renders the "all set" confirmation and offers connecting to Statute Cloud
 * as a suggested, optional next step. The mandatory "API Key" step from the
 * earlier onboarding flow was removed (spec 039); cloud connection is now
 * surfaced here because it is genuinely optional.
 *
 * Behavior:
 *  - On mount we read /v1/cloud/account to detect an already-connected site
 *    (e.g. after the OAuth callback redirected back with ?cloud_connected=1).
 *  - If not connected, the Connect button POSTs /v1/cloud/connect with
 *    return_page=statute-seo-onboarding so the cloud's OAuth redirect lands
 *    back on the wizard (where the parent OnboardingWizard auto-jumps to
 *    this step via the ?cloud_connected=1 URL flag).
 *
 * @since 1.0.0
 */
import { ref, computed, onMounted } from 'vue'
import { __, sprintf, _n } from '@wordpress/i18n'
import Icon from '@/js/components/ui/Icon.vue'
import api from '@/js/api'

defineProps({
  settings: { type: Object, default: () => ({}) },
})

const emit = defineEmits(['finish'])

const headline = computed( () => __( "You're <em>all set.</em>", 'statute-seo' ) )

const loadingState = ref(true)
const connected = ref(false)
const account = ref({})
const error = ref('')
const connecting = ref(false)
const disconnecting = ref(false)

function planLabel(plan) {
  if (plan === 'pro')     return __( 'Pro', 'statute-seo' )
  if (plan === 'starter') return __( 'Starter', 'statute-seo' )
  return __( 'Free', 'statute-seo' )
}

async function fetchAccount() {
  loadingState.value = true
  try {
    const { data } = await api.get('/cloud/account')
    if (data && data.connected) {
      connected.value = true
      account.value = data
    } else {
      connected.value = false
      account.value = {}
    }
  } catch (e) {
    // /v1/cloud/account 404s if the connector isn't loaded — render as disconnected.
    connected.value = false
    account.value = {}
  } finally {
    loadingState.value = false
  }
}

async function startConnect() {
  connecting.value = true
  error.value = ''
  try {
    const { data } = await api.post('/cloud/connect', { return_page: 'statute-seo-onboarding' })
    if (data && data.authorize_url) {
      window.location.href = data.authorize_url
      return
    }
    error.value = __( 'Could not get an authorization URL from Statute Cloud. Please try again.', 'statute-seo' )
  } catch (e) {
    error.value = e?.response?.data?.message || __( 'Could not start the connection flow.', 'statute-seo' )
  } finally {
    connecting.value = false
  }
}

async function disconnect() {
  disconnecting.value = true
  error.value = ''
  try {
    await api.post('/cloud/disconnect')
    connected.value = false
    account.value = {}
  } catch (e) {
    error.value = e?.response?.data?.message || __( 'Disconnect failed. Please try again.', 'statute-seo' )
  } finally {
    disconnecting.value = false
  }
}

function finish(destination) {
  emit('finish', destination)
}

onMounted(() => {
  // Surface an inbound OAuth error from Connector::maybe_handle_oauth_callback.
  const params = new URLSearchParams(window.location.search)
  if (params.get('cloud_error')) {
    error.value = params.get('cloud_error')
  }
  fetchAccount()
})
</script>

<style scoped>
.done-step {
  padding: 8px 0 4px;
}

.done-step__hero {
  text-align: center;
}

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

.done-step__suggest {
  margin-top: 28px;
  padding: 16px;
  border: 1px solid var(--statute-line, #e2dccc);
  border-radius: 6px;
  background: var(--statute-paper, #f9f6f0);
}

.done-step__suggest-eyebrow {
  font-size: 10.5px;
  letter-spacing: 0.18em;
  text-transform: uppercase;
  color: var(--statute-gold, #c89020);
  font-weight: 600;
  margin-bottom: 10px;
}

.connect-card__head {
  margin-bottom: 12px;
}

.connect-card__title {
  font-weight: 600;
  font-size: 14.5px;
  color: var(--statute-ink, #1c2540);
  margin-bottom: 4px;
}

.connect-card__sub {
  font-size: 12.5px;
  line-height: 1.5;
}

.connect-card__actions {
  display: flex;
  align-items: center;
  gap: 14px;
  flex-wrap: wrap;
}

.done-step__skip-hint {
  font-size: 12px;
}

.done-step__secondary {
  margin-top: 24px;
  display: flex;
  gap: 10px;
  justify-content: center;
  flex-wrap: wrap;
}

.connect-state {
  display: flex;
  gap: 12px;
  align-items: flex-start;
  padding: 14px 16px;
  border: 1px solid var(--statute-line, #e2dccc);
  border-radius: 6px;
  background: #fff;
}
.connect-state--loading {
  color: var(--statute-ink-mute, #6b7390);
  font-size: 13px;
  align-items: center;
}
.connect-state--ok {
  border-color: color-mix(in oklab, var(--green, #1f8a5b) 30%, transparent);
  background: color-mix(in oklab, var(--green, #1f8a5b) 6%, #fff);
}
.connect-state__icon {
  flex: 0 0 28px;
  width: 28px;
  height: 28px;
  border-radius: 999px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: var(--green, #1f8a5b);
  color: #fff;
}
.connect-state__body { flex: 1 1 auto; }
.connect-state__title {
  font-weight: 600;
  font-size: 14px;
  margin-bottom: 4px;
  color: var(--statute-ink, #1c2540);
}
.connect-state__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 12px;
  font-size: 12.5px;
  color: var(--statute-ink-mute, #6b7390);
  align-items: center;
}
.connect-state__plan { display: inline-flex; align-items: center; gap: 6px; }
.connect-state__plan .dot {
  width: 4px;
  height: 4px;
  border-radius: 999px;
  background: currentColor;
  opacity: 0.5;
}
.connect-state__actions {
  display: flex;
  gap: 8px;
  margin-top: 10px;
  flex-wrap: wrap;
}
.connect-state__danger {
  color: var(--red, #c83a3a);
}
.connect-error--inline {
  margin: 10px 0 0;
}
.connect-error {
  margin: 0 0 12px;
  padding: 10px 12px;
  border-radius: 4px;
  background: color-mix(in oklab, var(--red, #c83a3a) 6%, #fff);
  border: 1px solid color-mix(in oklab, var(--red, #c83a3a) 30%, transparent);
  color: var(--red, #c83a3a);
  font-size: 12.5px;
}
</style>
