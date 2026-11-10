<template>
    <!--
        The Connect and credits dialogs of the Media Library screen, which the
        SEO drawer does not load on; the AI alt text bulk action opens them
        through cloudDialogs / handleCloudError.
    -->
    <BulkAltTextModal />
    <ConnectDialog />
    <CreditsDialog />
</template>

<script setup>
/**
 * Statute SEO - Media Library app for the AI alt text bulk action.
 *
 * @since 1.0.0
 */
import BulkAltTextModal from './BulkAltTextModal.vue'
import ConnectDialog from '@/js/components/ai/ConnectDialog.vue'
import CreditsDialog from '@/js/components/ai/CreditsDialog.vue'
</script>
