<template>
    <CloudDialog
        :open="dialogs.dialog === 'connect'"
        :eyebrow="__( 'Statute Cloud', 'statute-seo' )"
        :title="title"
        title-id="statute-seo-connect-dialog-title"
        @close="closeCloudDialog"
    >
        <p v-if="cloud.unreachable">
            {{ __( 'Statute Cloud is unreachable right now. Try again in a few minutes.', 'statute-seo' ) }}
        </p>
        <template v-else>
            <p v-if="lockedMessage">{{ lockedMessage }}</p>
            <p v-else>{{ intro }}</p>
            <p v-if="!cloud.can_connect">{{ __( 'Ask a site administrator to connect Statute Cloud.', 'statute-seo' ) }}</p>
        </template>
        <p v-if="error" class="cdlg-error" role="alert">{{ error }}</p>

        <template #actions>
            <button type="button" class="btn" :disabled="connecting" @click="closeCloudDialog">
                {{ __( 'Not now', 'statute-seo' ) }}
            </button>
            <button
                v-if="cloud.unreachable"
                type="button"
                class="btn btn--accent"
                :disabled="cloud.loading"
                @click="retryCloudConnection"
            >
                <Icon name="refresh" :size="12" :class="{ 'is-spinning': cloud.loading }" />
                {{ __( 'Try again', 'statute-seo' ) }}
            </button>
            <button
                v-else-if="cloud.can_connect"
                type="button"
                class="btn btn--accent"
                :disabled="connecting"
                @click="connect"
            >
                <Icon :name="connecting ? 'refresh' : 'plug'" :size="12" :class="{ 'is-spinning': connecting }" />
                {{ __( 'Connect Statute Cloud', 'statute-seo' ) }}
            </button>
        </template>
    </CloudDialog>
</template>

<script setup>
/**
 * Statute SEO - Connect dialog.
 *
 * Opened by an AI button (or handleCloudError) when the site is not connected
 * to Statute Cloud, was removed from or paused in it, or its address changed
 * since it connected (then the dialog shows the explanation and the button
 * reconnects the site). While Statute Cloud is unreachable it offers Try
 * again, which checks the cloud again and closes once it is back. Says how
 * many free credits a new account gets when
 * the public price list reports it. Administrators
 * start the connection from here; other users are told to ask one. Mount once per app. Used by the Content AI page,
 * the editor drawer AI tab, the Posts list bulk actions and every AI tool.
 *
 * @since 1.0.0
 */
import { computed, ref } from 'vue'
import { __, _n, sprintf } from '@wordpress/i18n'
import Icon from '@/js/components/ui/Icon.vue'
import CloudDialog from './CloudDialog.vue'
import { freeBonusCredits, startCloudConnect, useCloudContext } from '@/js/cloud/cloudContext'
import { closeCloudDialog, retryCloudConnection, useCloudDialogs } from '@/js/cloud/cloudDialogs'

const cloud = useCloudContext()
const dialogs = useCloudDialogs()

const connecting = ref(false)
const error = ref('')

const lockedMessage = computed(() => (dialogs.error && ['site_locked', 'site_moved'].includes(dialogs.error.code) ? dialogs.error.message : ''))

const intro = computed(() => {
    const credits = freeBonusCredits(cloud)
    if (credits === null) return __( 'AI features run on Statute Cloud. Connect this site to use them.', 'statute-seo' )
    /* translators: %d: free credits a new Statute Cloud account gets */
    return sprintf( _n( 'AI features run on Statute Cloud. Connect this site to use them; new accounts get %d free credit.', 'AI features run on Statute Cloud. Connect this site to use them; new accounts get %d free credits.', credits, 'statute-seo' ), credits )
})

const title = computed(() => (cloud.unreachable
    ? __( 'Statute Cloud is unavailable', 'statute-seo' )
    : __( 'Connect Statute Cloud', 'statute-seo' )))

/**
 * Start the connection; the browser leaves the page on success.
 *
 * @returns {Promise<void>}
 */
async function connect() {
    connecting.value = true
    error.value = ''
    try {
        await startCloudConnect()
    } catch (err) {
        error.value = __( 'Could not start the Statute Cloud connection.', 'statute-seo' )
        connecting.value = false
    }
}
</script>

<style scoped>
.cdlg-error {
    color: var(--red);
}
.is-spinning {
    animation: statute-cloud-spin 0.8s linear infinite;
}
@keyframes statute-cloud-spin {
    to { transform: rotate(360deg); }
}
</style>
