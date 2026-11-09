import { ref } from 'vue'
import { __ } from '@wordpress/i18n'
import api from '@/js/api'
import { startCloudOAuth } from '@/js/lib/cloudConnect'

/**
 * Statute Cloud account state and actions shared by every screen that lets
 * the user connect, reconnect or disconnect the site (onboarding Done step,
 * Settings > Statute Cloud panel).
 *
 * Example:
 *   const { connected, account, fetchAccount, connect } = useCloudAccount('statute-seo-settings')
 *   onMounted(fetchAccount)
 *
 * @since 1.0.0 Extracted from DoneStep.vue so the Settings page can manage the
 *              cloud connection after onboarding.
 *
 * @param {string} returnPage Admin page slug the OAuth callback returns to.
 *                            Must start with `statute-seo`.
 * @returns {Object} Reactive state refs plus fetchAccount, connect,
 *                   disconnect and planLabel helpers.
 */
export function useCloudAccount(returnPage) {
  const loadingState = ref(true)
  const connected = ref(false)
  const account = ref({})
  const error = ref('')
  const connecting = ref(false)
  const disconnecting = ref(false)

  /**
   * Human label for a cloud plan slug.
   *
   * @since 1.0.0
   *
   * @param {string} plan Plan slug returned by /cloud/account.
   * @returns {string} Translated plan label.
   */
  function planLabel(plan) {
    if (plan === 'pro')     return __( 'Pro', 'statute-seo' )
    if (plan === 'starter') return __( 'Starter', 'statute-seo' )
    return __( 'Free', 'statute-seo' )
  }

  /**
   * Load the connection state from /cloud/account.
   *
   * @since 1.0.0
   *
   * @returns {Promise<void>}
   */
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

  /**
   * Start (or restart) the OAuth flow; the browser redirects on success.
   *
   * @since 1.0.0
   *
   * @returns {Promise<void>}
   */
  async function connect() {
    connecting.value = true
    error.value = ''
    try {
      await startCloudOAuth({ return_page: returnPage })
      // On success the helper redirects; we never reach here.
    } catch (e) {
      error.value = e.message
      connecting.value = false
    }
  }

  /**
   * Disconnect the site from Statute Cloud.
   *
   * @since 1.0.0
   *
   * @returns {Promise<void>}
   */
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

  return {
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
  }
}
