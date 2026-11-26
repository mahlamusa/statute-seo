<template>
    <p class="dim hub-sync-note">
        {{ __( 'Connecting sends nothing to the Statute SEO Hub. If you turn on Send daily site stats to the Hub in the AI settings, the site sends a daily summary: the WordPress and plugin versions, the average SEO score and issue counts, and no content.', 'statute-seo' ) }}
    </p>
</template>

<script setup>
/**
 * Statute SEO - Hub sync notice shown wherever an administrator can connect Statute Cloud.
 *
 * The daily Hub sync is off until an administrator turns it on, so the AI
 * page Connect view, the Connect dialog, the Dashboard AI card, the setup
 * wizard and the Search Console page say that connecting sends nothing to
 * the Hub, what the sync would send and where to turn it on.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'
</script>

<style scoped>
.hub-sync-note {
    margin: 8px 0 0;
    font-size: 12.5px;
}
</style>
