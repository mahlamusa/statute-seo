<template>
    <p class="dim cloud-pricing-note">
        {{ offer }}
        {{ __( 'Connect to Statute Cloud to see credit prices.', 'statute-seo' ) }}
        <a v-if="pricingUrl" :href="pricingUrl" target="_blank" rel="noopener noreferrer">{{ __( 'See pricing', 'statute-seo' ) }}</a>
    </p>
</template>

<script setup>
/**
 * Statute SEO - free credit offer and pricing note shown before the site connects.
 *
 * The plugin asks Statute Cloud for nothing until an administrator connects
 * the site, so the AI page Connect view, the Connect dialog and the Dashboard
 * AI card name no prices: they state the fixed free credit offer and link
 * to the public pricing page instead.
 *
 * @since 1.0.0
 */
import { computed } from 'vue'
import { __ } from '@wordpress/i18n'
import { freeCreditOffer, pricingPageUrl, useCloudContext } from '@/js/cloud/cloudContext'

const cloud = useCloudContext()
const pricingUrl = computed(() => pricingPageUrl(cloud))
const offer = freeCreditOffer()
</script>
