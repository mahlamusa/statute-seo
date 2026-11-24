<template>
    <p class="dim hub-sync-note">
        {{ __( 'Once connected, the site sends a daily summary to the Statute SEO Hub: the WordPress and plugin versions, the average SEO score and issue counts, and no content. You can turn this off in the AI settings with Send daily site stats to the Hub.', 'statute-seo' ) }}
    </p>
</template>

<script setup>
/**
 * Statute SEO - Hub sync notice shown wherever an administrator can connect Statute Cloud.
 *
 * Connecting turns on the daily Hub sync, so the AI page Connect view, the
 * Connect dialog, the Dashboard AI card, the setup wizard and the Search
 * Console page say what it sends and where to turn it off before the
 * administrator connects.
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
