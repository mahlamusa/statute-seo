<template>
  <div class="card cloud-panel">
    <div v-if="loadingState" class="cloud-panel__loading dim">
      <Icon name="refresh" :size="14" />
      {{ __( 'Checking cloud connection…', 'statute-seo' ) }}
    </div>

    <template v-else>
      <div class="cloud-panel__head">
        <Pill :tone="connected ? 'green' : ''">
          {{ connected ? __( 'Connected', 'statute-seo' ) : __( 'Not connected', 'statute-seo' ) }}
        </Pill>
      </div>

      <dl v-if="connected" class="cloud-panel__details">
        <div v-if="account.email">
          <dt>{{ __( 'Account', 'statute-seo' ) }}</dt>
          <dd>{{ account.email }}</dd>
        </div>
        <div>
          <dt>{{ __( 'Plan', 'statute-seo' ) }}</dt>
          <dd>{{ planLabel(account.plan) }}</dd>
        </div>
        <div v-if="typeof account.credit_balance === 'number'">
          <dt>{{ __( 'Credit balance', 'statute-seo' ) }}</dt>
          <dd>
            {{ sprintf(
              /* translators: %d: number of remaining AI credits */
              _n( '%d credit', '%d credits', account.credit_balance, 'statute-seo' ),
              account.credit_balance,
            ) }}
          </dd>
        </div>
      </dl>

      <p v-else class="dim cloud-panel__intro">
        {{ __( 'Connect Statute Cloud to unlock AI optimization, keyword research, and bulk content generation.', 'statute-seo' ) }}
      </p>

      <p v-if="connected && account.unreachable" class="cloud-panel__hint" role="status">
        {{ __( 'Statute Cloud is currently unreachable, so plan and credit details may be out of date. It will retry automatically in a few minutes.', 'statute-seo' ) }}
      </p>

      <div v-if="error" class="cloud-panel__error" role="alert">{{ error }}</div>

      <div class="cloud-panel__actions">
        <template v-if="connected">
          <button
            type="button"
            class="btn btn--ghost btn--sm"
            :disabled="connecting || disconnecting"
            @click="connect"
          >
            <Icon name="refresh" :size="12" />
            {{ connecting ? __( 'Opening cloud…', 'statute-seo' ) : __( 'Reconnect', 'statute-seo' ) }}
          </button>
          <button
            type="button"
            class="btn btn--ghost btn--sm cloud-panel__danger"
            :disabled="connecting || disconnecting"
            @click="onDisconnect"
          >
            {{ disconnecting ? __( 'Disconnecting…', 'statute-seo' ) : __( 'Disconnect', 'statute-seo' ) }}
          </button>
        </template>
        <button
          v-else
          type="button"
          class="btn btn--accent"
          :disabled="connecting"
          @click="connect"
        >
          <Icon :name="connecting ? 'refresh' : 'link'" :size="13" />
          {{ connecting ? __( 'Opening cloud…', 'statute-seo' ) : __( 'Connect Statute Cloud', 'statute-seo' ) }}
        </button>
      </div>
    </template>
  </div>
</template>

<script setup>
/**
 * Settings > Statute Cloud panel.
 *
 * Shows whether the site is connected to Statute Cloud (email, plan, credit
 * balance, unreachable hint) and offers Connect / Reconnect / Disconnect so
 * the connection can be managed after onboarding. The OAuth callback returns
 * to the Settings page.
 *
 * @since 1.0.0
 */
import { onMounted } from 'vue'
import { __, sprintf, _n } from '@wordpress/i18n'
import Icon from '@/js/components/ui/Icon.vue'
import Pill from '@/js/components/ui/Pill.vue'
import { useCloudAccount } from '@/js/composables/useCloudAccount'

const props = defineProps({
  // Error message carried back by the OAuth callback (?cloud_error=...).
  initialError: { type: String, default: '' },
})

const emit = defineEmits(['change'])

const {
  loadingState,
  connected,
  account,
  error,
  connecting,
  disconnecting,
  planLabel,
  fetchAccount,
  connect,
  disconnect,
} = useCloudAccount('statute-seo-settings')

/**
 * Disconnect, then tell the parent so cloud-gated sections re-lock.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function onDisconnect() {
  await disconnect()
  if (!connected.value) {
    emit('change', false)
  }
}

onMounted(async () => {
  error.value = props.initialError
  await fetchAccount()
  emit('change', connected.value)
})
</script>

<style scoped>
.cloud-panel__loading {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 13px;
}
.cloud-panel__head {
  margin-bottom: 14px;
}
.cloud-panel__details {
  display: grid;
  gap: 10px;
  margin: 0 0 14px;
}
.cloud-panel__details > div {
  display: flex;
  gap: 12px;
  font-size: 13px;
}
.cloud-panel__details dt {
  flex: 0 0 120px;
  color: var(--ink-3, #7d8290);
}
.cloud-panel__details dd {
  margin: 0;
  color: var(--ink-1, #18181b);
  word-break: break-word;
}
.cloud-panel__intro {
  margin: 0 0 14px;
  font-size: 13px;
  line-height: 1.5;
}
.cloud-panel__hint {
  margin: 0 0 14px;
  padding: 10px 12px;
  border-radius: 4px;
  background: color-mix(in oklab, var(--statute-gold, #c89020) 10%, #fff);
  border: 1px solid color-mix(in oklab, var(--statute-gold, #c89020) 35%, transparent);
  font-size: 12.5px;
}
.cloud-panel__error {
  margin: 0 0 14px;
  padding: 10px 12px;
  border-radius: 4px;
  background: color-mix(in oklab, var(--red, #c83a3a) 6%, #fff);
  border: 1px solid color-mix(in oklab, var(--red, #c83a3a) 30%, transparent);
  color: var(--red, #c83a3a);
  font-size: 12.5px;
}
.cloud-panel__actions {
  display: flex;
  gap: 8px;
  flex-wrap: wrap;
}
.cloud-panel__danger {
  color: var(--red, #c83a3a);
}
</style>
