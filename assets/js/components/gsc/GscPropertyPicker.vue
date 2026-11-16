<template>
    <div class="card gsc-picker">
        <div class="gsc-picker__head">
            <div>
                <div class="h3">{{ __( 'Choose a property to monitor', 'statute-seo' ) }}</div>
                <p class="dim gsc-picker__sub">
                    {{ __( 'Pick the Search Console property for this site. Only a property that covers this site’s address can be chosen.', 'statute-seo' ) }}
                </p>
            </div>
            <button class="btn btn--ghost btn--sm" type="button" :disabled="refreshing" @click="refresh">
                <Icon name="refresh" :size="13" :class="{ 'is-spinning': refreshing }" />
                {{ refreshing ? __( 'Refreshing…', 'statute-seo' ) : __( 'Refresh list', 'statute-seo' ) }}
            </button>
        </div>

        <p v-if="cleared" class="dim gsc-picker__note">
            {{ __( 'Statute Cloud has no Search Console property for this site, so the dashboard is paused until you choose one.', 'statute-seo' ) }}
        </p>

        <div class="gsc-picker__row">
            <a-select
                v-model:value="selected"
                class="gsc-picker__select"
                size="large"
                show-search
                :filter-option="filterOption"
                :options="options"
                :placeholder="__( 'Search your properties', 'statute-seo' )"
                :not-found-content="__( 'No property matches', 'statute-seo' )"
                option-label-prop="address"
                popup-class-name="gsc-picker__popup"
            >
                <template #option="{ value, address, kind, permission, covers }">
                    <div class="gsc-option" :class="{ 'is-disabled': !covers }" :title="value">
                        <Icon :name="kind === 'domain' ? 'globe' : 'link'" :size="15" class="gsc-option__icon" />
                        <div class="gsc-option__main">
                            <div class="gsc-option__address">{{ address }}</div>
                            <div class="gsc-option__meta">
                                {{ kind === 'domain' ? __( 'Domain property', 'statute-seo' ) : __( 'URL prefix', 'statute-seo' ) }}
                                · {{ permission }}
                            </div>
                        </div>
                        <span v-if="covers" class="gsc-option__badge gsc-option__badge--ok">
                            <Icon name="check" :size="11" /> {{ __( 'Covers this site', 'statute-seo' ) }}
                        </span>
                        <span v-else class="gsc-option__badge">{{ __( 'Another site', 'statute-seo' ) }}</span>
                    </div>
                </template>
            </a-select>
            <button class="btn btn--accent gsc-picker__confirm" type="button" :disabled="!selected || saving" @click="emit('confirm', selected)">
                <Icon v-if="saving" name="refresh" :size="13" class="is-spinning" />
                {{ saving ? __( 'Saving…', 'statute-seo' ) : __( 'Confirm', 'statute-seo' ) }}
            </button>
        </div>

        <p v-if="refreshError" class="gsc-picker__error" role="alert">{{ refreshError }}</p>

        <details class="gsc-add" :open="!hasCovering">
            <summary class="gsc-add__summary">
                <Icon name="plus" :size="13" />
                {{ hasCovering ? __( 'Not in the list? Add this site to Search Console', 'statute-seo' ) : __( 'None of your properties covers this site. Add it to Search Console', 'statute-seo' ) }}
            </summary>

            <p v-if="!publicSite" class="gsc-add__warn">
                <Icon name="warn" :size="13" />
                {{ __( 'Google cannot reach this address, so it cannot be added to Search Console. Connect Search Console from the live site instead.', 'statute-seo' ) }}
            </p>

            <ol class="gsc-add__steps">
                <li>
                    <div class="gsc-add__step-title">{{ __( 'Add a URL prefix property in Search Console', 'statute-seo' ) }}</div>
                    <div class="gsc-add__inline">
                        <code class="gsc-add__address">{{ siteUrl }}</code>
                        <button class="btn btn--ghost btn--sm" type="button" @click="copyAddress">
                            <Icon :name="copied ? 'check' : 'link'" :size="12" />
                            {{ copied ? __( 'Copied', 'statute-seo' ) : __( 'Copy address', 'statute-seo' ) }}
                        </button>
                        <a class="btn btn--sm" :href="SEARCH_CONSOLE_ADD_URL" target="_blank" rel="noopener noreferrer">
                            <Icon name="external" :size="12" /> {{ __( 'Open Search Console', 'statute-seo' ) }}
                        </a>
                    </div>
                </li>
                <li>
                    <div class="gsc-add__step-title">{{ __( 'Choose HTML tag under Other verification methods and paste the tag or its code here', 'statute-seo' ) }}</div>
                    <div class="gsc-add__inline">
                        <input
                            v-model="code"
                            class="input gsc-add__code"
                            type="text"
                            spellcheck="false"
                            :placeholder="__( '<meta name=&quot;google-site-verification&quot; content=&quot;…&quot; />', 'statute-seo' )"
                            :aria-label="__( 'Google verification code', 'statute-seo' )"
                        >
                        <button class="btn btn--accent" type="button" :disabled="!parsedCode || savingCode" @click="saveCode">
                            {{ savingCode ? __( 'Saving…', 'statute-seo' ) : __( 'Save code', 'statute-seo' ) }}
                        </button>
                    </div>
                    <p v-if="code && !parsedCode" class="gsc-picker__error">{{ __( 'That does not look like a Google verification tag or code.', 'statute-seo' ) }}</p>
                    <p v-else-if="savedCode" class="dim gsc-add__hint">
                        <Icon name="check" :size="12" />
                        {{ __( 'Statute SEO adds the tag to your homepage. You can also change it under Settings > General > Google verification.', 'statute-seo' ) }}
                    </p>
                    <p v-if="codeError" class="gsc-picker__error" role="alert">{{ codeError }}</p>
                </li>
                <li>
                    <div class="gsc-add__step-title">{{ __( 'Click Verify in Search Console, then Refresh list here', 'statute-seo' ) }}</div>
                </li>
            </ol>
        </details>
    </div>
</template>

<script setup>
/**
 * Statute SEO - Search Console property picker.
 *
 * A searchable dropdown of the Google account's properties beside the
 * Confirm button. Each option shows its address, kind and permission and
 * whether it covers this site; only a covering property can be chosen.
 * When the site is not in the list, a guided panel helps add it to Search
 * Console: copy the address, paste Google's verification tag (saved to the
 * Google verification setting, which prints the tag on the homepage), verify
 * in Search Console and refresh the list.
 *
 * @since 1.0.0
 */
import { computed, ref, watch } from 'vue'
import { __ } from '@wordpress/i18n'
import api from '@/js/api'
import Icon from '@/js/components/ui/Icon.vue'
import { defaultProperty, isNotCovering, isPublicSiteUrl, permissionLabel, propertyAddress, propertyKind, verificationCode } from '@/js/cloud/searchConsole'

const SEARCH_CONSOLE_ADD_URL = 'https://search.google.com/search-console/welcome'

const props = defineProps({
    properties: { type: Array, default: () => [] },
    siteUrl: { type: String, default: '' },
    googleVerify: { type: String, default: '' },
    saving: { type: Boolean, default: false },
    cleared: { type: Boolean, default: false },
})

const emit = defineEmits(['confirm', 'refreshed'])

const selected = ref(defaultProperty(props.properties) || undefined)
const refreshing = ref(false)
const refreshError = ref('')
const copied = ref(false)
const code = ref(props.googleVerify)
const savingCode = ref(false)
const savedCode = ref(false)
const codeError = ref('')

const options = computed(() => props.properties.map((p) => ({
    value: p.siteUrl,
    address: propertyAddress(p.siteUrl),
    kind: propertyKind(p.siteUrl),
    permission: permissionLabel(p.permissionLevel),
    covers: !isNotCovering(p),
    disabled: isNotCovering(p),
})))

const hasCovering = computed(() => options.value.some((o) => o.covers))
const publicSite = computed(() => isPublicSiteUrl(props.siteUrl))
const parsedCode = computed(() => verificationCode(code.value))

watch(() => props.properties, (list) => {
    if (!list.some((p) => p.siteUrl === selected.value && !isNotCovering(p))) {
        selected.value = defaultProperty(list) || undefined
    }
})

/**
 * Match the search text against a property's address.
 *
 * @since 1.0.0
 *
 * @param {string} input  Search text.
 * @param {Object} option Select option.
 * @returns {boolean} True when the address contains the text.
 */
function filterOption(input, option) {
    return String(option.address || '').toLowerCase().includes(String(input || '').toLowerCase())
}

/**
 * List the Google account's properties again.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function refresh() {
    refreshing.value = true
    refreshError.value = ''
    try {
        const { data } = await api.post('/gsc/properties/refresh')
        emit('refreshed', Array.isArray(data?.properties) ? data.properties : [])
    } catch (e) {
        refreshError.value = e?.response?.data?.message || __( 'Could not refresh the property list. Try again in a moment.', 'statute-seo' )
    } finally {
        refreshing.value = false
    }
}

/**
 * Copy the site address for the Search Console form.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function copyAddress() {
    try {
        await navigator.clipboard.writeText(props.siteUrl)
        copied.value = true
        setTimeout(() => { copied.value = false }, 2000)
    } catch {
        copied.value = false
    }
}

/**
 * Save the verification code to the Google verification setting.
 *
 * @since 1.0.0
 *
 * @returns {Promise<void>}
 */
async function saveCode() {
    savingCode.value = true
    codeError.value = ''
    try {
        await api.post('/settings', { settings: { general: { google_verify: parsedCode.value } } })
        code.value = parsedCode.value
        savedCode.value = true
    } catch (e) {
        codeError.value = e?.response?.data?.message || __( 'Could not save the verification code.', 'statute-seo' )
    } finally {
        savingCode.value = false
    }
}
</script>

<style scoped>
.gsc-picker {
    margin-bottom: 16px;
}
.gsc-picker__head {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    margin-bottom: 14px;
}
.gsc-picker__sub {
    margin: 4px 0 0;
    font-size: 13px;
}
.gsc-picker__note {
    margin: 0 0 12px;
    font-size: 13px;
}
.gsc-picker__row {
    display: flex;
    align-items: stretch;
    gap: 10px;
}
.gsc-picker__select {
    flex: 1;
    min-width: 0;
}
.gsc-picker__select :deep(.ant-select-selector) {
    height: 42px !important;
    align-items: center;
    border-color: var(--line) !important;
    border-radius: var(--radius) !important;
}
.gsc-picker__select:hover :deep(.ant-select-selector),
.gsc-picker__select.ant-select-focused :deep(.ant-select-selector) {
    border-color: var(--gold) !important;
    box-shadow: none !important;
}
/* WordPress admin styles every focused text input; the search box inside the select is not one. */
.gsc-picker__select :deep(.ant-select-selection-search-input),
.gsc-picker__select :deep(.ant-select-selection-search-input:focus) {
    border: 0 !important;
    box-shadow: none !important;
    outline: 0 !important;
    min-height: 0;
    padding: 0;
    background: transparent;
}
.gsc-picker__select :deep(.ant-select-selection-item),
.gsc-picker__select :deep(.ant-select-selection-placeholder) {
    font-size: 13.5px;
}
.gsc-picker__confirm {
    height: 42px;
    min-width: 108px;
}
.gsc-picker__error {
    margin: 8px 0 0;
    color: var(--red);
    font-size: 13px;
}
.gsc-option {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 4px 0;
}
.gsc-option.is-disabled {
    opacity: 0.6;
}
.gsc-option__icon {
    flex: none;
    color: var(--ink-3);
}
.gsc-option__main {
    flex: 1;
    min-width: 0;
}
.gsc-option__address {
    font-size: 13.5px;
    color: var(--ink);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.gsc-option__meta {
    font-size: 12px;
    color: var(--ink-3);
}
.gsc-option__badge {
    flex: none;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 2px 8px;
    border-radius: var(--radius-sm);
    border: 1px solid var(--line);
    font-size: 11px;
    color: var(--ink-3);
}
.gsc-option__badge--ok {
    border-color: transparent;
    background: var(--green-soft);
    color: var(--green);
}
.gsc-add {
    margin-top: 18px;
    border-top: 1px solid var(--line);
    padding-top: 14px;
}
.gsc-add__summary {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    cursor: pointer;
    font-size: 13.5px;
    font-weight: 500;
    color: var(--ink);
}
.gsc-add__warn {
    display: flex;
    gap: 6px;
    align-items: flex-start;
    margin: 12px 0 0;
    padding: 10px 12px;
    border-radius: var(--radius);
    background: var(--gold-soft);
    font-size: 13px;
    color: var(--ink-2);
}
.gsc-add__steps {
    margin: 14px 0 0;
    padding-left: 20px;
    display: grid;
    gap: 14px;
}
.gsc-add__step-title {
    font-size: 13.5px;
    color: var(--ink);
    margin-bottom: 8px;
}
.gsc-add__inline {
    display: flex;
    flex-wrap: wrap;
    align-items: stretch;
    gap: 8px;
}
.gsc-add__address {
    display: inline-flex;
    align-items: center;
    padding: 0 10px;
    border: 1px solid var(--line);
    border-radius: var(--radius);
    background: var(--surface-2);
    font-size: 13px;
}
.gsc-add__code {
    flex: 1;
    min-width: 220px;
}
.gsc-add__hint {
    display: flex;
    align-items: center;
    gap: 6px;
    margin: 8px 0 0;
    font-size: 12.5px;
}
.is-spinning {
    animation: gsc-spin 0.8s linear infinite;
}
@keyframes gsc-spin {
    to { transform: rotate(360deg); }
}
</style>
