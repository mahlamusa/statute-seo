<template>
    <AppTopbar v-if="standalone" :breadcrumb-current="__( 'Connections', 'statute-seo' )" />

    <div :class="standalone ? 'page fade-in' : 'fade-in'">
        <!-- Intro -->
        <div class="card card--lg" style="margin-bottom: 24px;">
            <div class="h2" style="margin-bottom: 6px;">{{ __( 'Connections', 'statute-seo' ) }}</div>
            <p class="dim" style="margin: 0; font-size: 14px;">
                {{ __( 'Connect this site to the Statute SEO Hub — one place to manage SEO across your fleet of sites: health monitoring, AI, and Search Console, from hub.statuteseo.com.', 'statute-seo' ) }}
            </p>
        </div>

        <!-- Error -->
        <div v-if="error" class="card" style="margin-bottom: 24px;">
            <div class="issue">
                <div class="issue__sev issue__sev--critical"><Icon name="warn" :size="16" /></div>
                <div>
                    <div class="issue__title">{{ __( 'Something went wrong', 'statute-seo' ) }}</div>
                    <div class="issue__desc">{{ error }}</div>
                </div>
                <button class="btn btn--ghost btn--sm" type="button" @click="loadAll">
                    <Icon name="refresh" :size="13" /> {{ __( 'Retry', 'statute-seo' ) }}
                </button>
            </div>
        </div>

        <!-- Loading -->
        <div v-if="loading" class="card" style="text-align: center; padding: 36px;">
            <Icon name="refresh" :size="18" />
            <div style="margin-top: 8px;">{{ __( 'Loading connections…', 'statute-seo' ) }}</div>
        </div>

        <template v-else>
            <!-- Pro offer (only when one is pending) -->
            <div v-if="pro.offer_pending" class="card card--lg" style="margin-bottom: 20px; border-color: var(--accent);">
                <div class="connections__row">
                    <div>
                        <div style="display: inline-flex; margin-bottom: 8px;">
                            <Pill tone="gold">{{ __( 'Pro available', 'statute-seo' ) }}</Pill>
                        </div>
                        <div class="h3" style="margin-bottom: 4px;">{{ __( 'Statute SEO Pro is ready to install', 'statute-seo' ) }}</div>
                        <p class="dim" style="margin: 0; font-size: 13px;">
                            {{ pro.version
                                ? sprintf( __( 'Your agency made Pro %s available for this site. Install it in one click.', 'statute-seo' ), pro.version )
                                : __( 'Your agency made Pro available for this site. Install it in one click.', 'statute-seo' ) }}
                        </p>
                    </div>
                    <div class="connections__actions">
                        <button class="btn btn--accent" type="button" :disabled="busy.pro" @click="onInstallPro">
                            <Icon v-if="busy.pro" name="refresh" :size="13" />
                            {{ busy.pro ? __( 'Installing…', 'statute-seo' ) : __( 'Install Pro', 'statute-seo' ) }}
                        </button>
                        <button class="btn btn--ghost btn--sm" type="button" :disabled="busy.pro" @click="onDismissPro">
                            {{ __( 'Dismiss', 'statute-seo' ) }}
                        </button>
                    </div>
                </div>
            </div>

            <!-- Statute SEO Hub (the one connection) -->
            <div class="card card--lg" style="margin-bottom: 20px;">
                <div class="connections__row">
                    <div>
                        <div class="connections__title">
                            <Icon name="globe" :size="16" />
                            <span class="h3">{{ __( 'Statute SEO Hub', 'statute-seo' ) }}</span>
                            <Pill :tone="cloud.connected ? 'green' : 'gold'">
                                {{ cloud.connected ? __( 'Connected', 'statute-seo' ) : __( 'Not connected', 'statute-seo' ) }}
                            </Pill>
                            <Pill v-if="cloud.connected && cloud.unreachable" tone="red">{{ __( 'Unreachable', 'statute-seo' ) }}</Pill>
                        </div>
                        <p class="dim connections__desc">
                            <template v-if="cloud.connected">
                                {{ cloud.email }}<template v-if="cloud.plan"> · {{ cloud.plan }}</template>
                            </template>
                            <template v-else>
                                {{ __( 'Connect to register this site in your Hub. You get read-only health monitoring across your fleet, plus AI and Search Console — no keys to copy or rotate.', 'statute-seo' ) }}
                            </template>
                        </p>
                        <p v-if="cloud.connected" class="dim connections__substatus">
                            <Icon name="shield" :size="12" />
                            {{ hub.registered
                                ? sprintf( __( 'In your SEO Hub · read-only health · last heartbeat %s', 'statute-seo' ), fmtDate( hub.last_heartbeat_at ) )
                                : __( 'In your SEO Hub · read-only health · first sync shortly', 'statute-seo' ) }}
                        </p>
                    </div>
                    <div class="connections__actions">
                        <button v-if="!cloud.connected" class="btn btn--accent" type="button" :disabled="busy.cloud" @click="onConnect">
                            <Icon v-if="busy.cloud" name="refresh" :size="13" />
                            {{ busy.cloud ? __( 'Opening the Hub…', 'statute-seo' ) : __( 'Connect to the Hub', 'statute-seo' ) }}
                        </button>
                        <button v-else class="btn btn--ghost btn--sm" type="button" :disabled="busy.cloud" @click="onDisconnect">
                            {{ busy.cloud ? __( 'Working…', 'statute-seo' ) : __( 'Disconnect', 'statute-seo' ) }}
                        </button>
                    </div>
                </div>
            </div>

            <!-- Content AI (a Hub capability) -->
            <div class="card card--lg" style="margin-bottom: 20px;">
                <div class="connections__row">
                    <div>
                        <div class="connections__title">
                            <Icon name="wand" :size="16" />
                            <span class="h3">{{ __( 'Content AI', 'statute-seo' ) }}</span>
                            <Pill :tone="contentAi.enabled ? 'green' : 'gold'">
                                {{ contentAi.enabled ? __( 'On', 'statute-seo' ) : __( 'Off', 'statute-seo' ) }}
                            </Pill>
                            <Pill v-if="!cloud.connected" tone="gold">{{ __( 'Requires the Hub', 'statute-seo' ) }}</Pill>
                            <Pill v-else-if="cloud.credit_balance !== null && cloud.credit_balance !== undefined" tone="gray">
                                {{ sprintf( __( '%d credits', 'statute-seo' ), cloud.credit_balance ) }}
                            </Pill>
                        </div>
                        <p class="dim connections__desc">
                            {{ __( 'Generate AI-powered meta titles, descriptions, related keywords, and readability suggestions for your posts. Powered by the Statute SEO Hub.', 'statute-seo' ) }}
                        </p>
                    </div>
                    <div class="connections__actions">
                        <span v-if="!cloud.connected" class="dim" style="font-size: 12.5px;">
                            {{ __( 'Connect to enable.', 'statute-seo' ) }}
                        </span>
                        <template v-else>
                            <a v-if="contentAi.enabled" class="btn btn--ghost btn--sm" :href="contentAiSettingsUrl">{{ __( 'Settings', 'statute-seo' ) }}</a>
                            <button
                                class="btn"
                                :class="contentAi.enabled ? 'btn--ghost btn--sm' : 'btn--accent'"
                                type="button"
                                :disabled="busy.contentAi"
                                @click="onToggleContentAi(!contentAi.enabled)"
                            >
                                <Icon v-if="busy.contentAi" name="refresh" :size="13" />
                                {{ busy.contentAi
                                    ? __( 'Working…', 'statute-seo' )
                                    : ( contentAi.enabled ? __( 'Disable', 'statute-seo' ) : __( 'Enable', 'statute-seo' ) ) }}
                            </button>
                        </template>
                    </div>
                </div>
            </div>

            <!-- Google Search Console (a Hub capability; needs a Google grant) -->
            <div class="card card--lg">
                <div class="connections__row">
                    <div>
                        <div class="connections__title">
                            <Icon name="search" :size="16" />
                            <span class="h3">{{ __( 'Google Search Console', 'statute-seo' ) }}</span>
                            <Pill :tone="gsc.connected ? 'green' : 'gold'">
                                {{ gsc.connected ? __( 'Connected', 'statute-seo' ) : __( 'Not connected', 'statute-seo' ) }}
                            </Pill>
                        </div>
                        <p class="dim connections__desc">
                            <template v-if="gsc.connected">
                                {{ gsc.account_email }}<template v-if="gsc.property"> · {{ gsc.property }}</template>
                            </template>
                            <template v-else>
                                {{ __( 'Authorize Google to surface clicks, impressions, top queries and index coverage inside WordPress.', 'statute-seo' ) }}
                            </template>
                        </p>
                    </div>
                    <div class="connections__actions">
                        <button v-if="!gsc.connected" class="btn btn--accent" type="button" :disabled="busy.gsc" @click="onConnectGsc">
                            <Icon v-if="busy.gsc" name="refresh" :size="13" />
                            {{ busy.gsc ? __( 'Opening Google…', 'statute-seo' ) : __( 'Connect Google', 'statute-seo' ) }}
                        </button>
                        <template v-else>
                            <a class="btn btn--ghost btn--sm" :href="searchConsoleUrl">{{ __( 'Manage', 'statute-seo' ) }}</a>
                            <button class="btn btn--ghost btn--sm" type="button" :disabled="busy.gsc" @click="onDisconnectGsc">
                                {{ busy.gsc ? __( 'Working…', 'statute-seo' ) : __( 'Disconnect', 'statute-seo' ) }}
                            </button>
                        </template>
                    </div>
                </div>
            </div>
        </template>
    </div>
</template>

<script setup>
import { reactive, ref, onMounted } from 'vue'
import { __, sprintf } from '@wordpress/i18n'
import { message } from 'ant-design-vue'
import api from '@/js/api'
import AppTopbar from '@/js/components/AppTopbar.vue'
import Icon from '@/js/components/ui/Icon.vue'
import Pill from '@/js/components/ui/Pill.vue'
import { startCloudOAuth } from '@/js/lib/cloudConnect'
import { fetchHubStatus } from '@/js/lib/hubMembership'
import { fetchProStatus, installPro, dismissProOffer } from '@/js/lib/proOffer'

defineProps({
    standalone: { type: Boolean, default: false },
})

const loading = ref(true)
const error = ref('')

const cloud = reactive({ connected: false, email: '', plan: '', credit_balance: null, unreachable: false })
const gsc = reactive({ connected: false, account_email: '', property: null })
const hub = reactive({ registered: false, last_heartbeat_at: 0 })
const pro = reactive({ offer_pending: false, version: '' })
const contentAi = reactive({ enabled: Boolean(window.statuteSeoConfig?.modules?.contentAi) })

const busy = reactive({ cloud: false, gsc: false, pro: false, contentAi: false })

const adminUrl = (window.statuteSeoConfig?.adminUrl || '/wp-admin/').replace(/\/?$/, '/')
const connectionsUrl = `${adminUrl}admin.php?page=statute-seo-connections`
const searchConsoleUrl = `${adminUrl}admin.php?page=statute-seo-search-console`
const contentAiSettingsUrl = `${adminUrl}admin.php?page=statute-seo-settings#content_ai`

/**
 * Load all connection statuses in parallel. Individual failures degrade to a
 * "not connected" card rather than blanking the whole page.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function loadAll() {
    loading.value = true
    error.value = ''
    try {
        const [acct, gscRes, hubRes, proRes] = await Promise.all([
            api.get('/cloud/account').then((r) => r.data).catch(() => ({ connected: false })),
            api.get('/gsc/status').then((r) => r.data).catch(() => ({ connected: false })),
            fetchHubStatus().catch(() => ({})),
            fetchProStatus().catch(() => ({})),
        ])
        Object.assign(cloud, acct)
        Object.assign(gsc, gscRes)
        Object.assign(hub, hubRes)
        Object.assign(pro, proRes)
    } catch (e) {
        error.value = e.message
    } finally {
        loading.value = false
    }
}

async function onConnect() {
    busy.cloud = true
    try {
        await startCloudOAuth({ return_url: connectionsUrl })
    } catch (e) {
        message.error(e.message)
        busy.cloud = false
    }
}

async function onDisconnect() {
    busy.cloud = true
    try {
        await api.post('/cloud/disconnect')
        message.success( __( 'Disconnected from the Statute SEO Hub.', 'statute-seo' ) )
        await loadAll()
    } catch (e) {
        message.error(e?.response?.data?.message || __( 'Could not disconnect.', 'statute-seo' ))
    } finally {
        busy.cloud = false
    }
}

async function onConnectGsc() {
    busy.gsc = true
    try {
        const { data } = await api.post('/gsc/connect')
        if (data && data.authorize_url) {
            window.location.href = data.authorize_url
            return
        }
        message.error(data?.message || __( 'Could not start the Google connection.', 'statute-seo' ))
    } catch (e) {
        message.error(e?.response?.data?.message || __( 'Could not start the Google connection.', 'statute-seo' ))
    } finally {
        busy.gsc = false
    }
}

async function onDisconnectGsc() {
    busy.gsc = true
    try {
        await api.delete('/gsc/disconnect')
        message.success( __( 'Disconnected Google Search Console.', 'statute-seo' ) )
        await loadAll()
    } catch (e) {
        message.error(e?.response?.data?.message || __( 'Could not disconnect.', 'statute-seo' ))
    } finally {
        busy.gsc = false
    }
}

async function onToggleContentAi(next) {
    busy.contentAi = true
    try {
        await api.post('/modules/toggle', { module: 'content-ai', enabled: next })
        contentAi.enabled = next
        message.success(next ? __( 'Content AI enabled.', 'statute-seo' ) : __( 'Content AI disabled.', 'statute-seo' ))
    } catch (e) {
        message.error(e?.response?.data?.message || __( 'Could not update Content AI.', 'statute-seo' ))
    } finally {
        busy.contentAi = false
    }
}

async function onInstallPro() {
    busy.pro = true
    try {
        await installPro()
        message.success( __( 'Statute SEO Pro installed and activated.', 'statute-seo' ) )
        await loadAll()
    } catch (e) {
        message.error(e.message)
    } finally {
        busy.pro = false
    }
}

async function onDismissPro() {
    busy.pro = true
    try {
        await dismissProOffer()
        message.success( __( 'Pro offer dismissed.', 'statute-seo' ) )
        await loadAll()
    } catch (e) {
        message.error(e.message)
    } finally {
        busy.pro = false
    }
}

/**
 * Format a Unix timestamp (seconds) for display, or "never" when absent.
 *
 * @since 1.0.0
 *
 * @param {number} ts Unix timestamp in seconds.
 * @returns {string}
 */
function fmtDate(ts) {
    if (!ts) {
        return __( 'never', 'statute-seo' )
    }
    try {
        return new Date(ts * 1000).toLocaleString()
    } catch (e) {
        return String(ts)
    }
}

onMounted(loadAll)
</script>

<style scoped>
.connections__row {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 24px;
    flex-wrap: wrap;
}

.connections__title {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 6px;
}

.connections__desc {
    margin: 0;
    font-size: 13px;
    max-width: 620px;
}

.connections__substatus {
    display: flex;
    align-items: center;
    gap: 6px;
    margin: 8px 0 0;
    font-size: 12.5px;
    color: var(--green, #2e7d32);
}

.connections__actions {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-shrink: 0;
}
</style>
