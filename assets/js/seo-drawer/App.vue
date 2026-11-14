<template>
    <div v-if="store.isOpen" class="drawer-root">
        <div class="drawer-scrim" @click="store.close()" />
        <aside class="drawer" role="dialog" aria-modal="true" :aria-label="__( 'SEO settings', 'statute-seo' )">

            <!-- Header -->
            <header class="drawer__head">
                <div class="drawer__head-row">
                    <button
                        class="drawer__close"
                        type="button"
                        :aria-label="__( 'Close drawer', 'statute-seo' )"
                        @click="store.close()"
                    >
                        <Icon name="x" :size="16" />
                    </button>

                    <div class="drawer__post">
                        <div class="kicker" style="margin-bottom: 6px;">
                            <Icon name="log" :size="12" />
                            {{ objectKicker }}
                        </div>
                        <h1 class="drawer__title">
                            <!-- translators: %s is the post/term/user title -->
                            {{ __( 'Editing', 'statute-seo' ) }} <em>{{ store.objectLabel }}</em>
                        </h1>
                        <a
                            v-if="store.objectUrl"
                            class="drawer__url mono"
                            :href="store.objectUrl"
                            target="_blank"
                            rel="noreferrer"
                        >
                            {{ store.objectUrl }}<Icon name="arrow-right" :size="11" />
                        </a>
                    </div>

                    <div v-if="isPost" class="drawer__head-score">
                        <Ring :value="headScore" :size="64" :stroke="6" label="" />
                        <div>
                            <div class="eyebrow">{{ __( 'SEO score', 'statute-seo' ) }}</div>
                            <div class="drawer__head-score-meta">
                                <DotPill :tone="scoreTone">{{ scoreLabel }}</DotPill>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tabs nav -->
                <nav class="drawer__tabs" role="tablist">
                    <button
                        v-for="tab in visibleTabs"
                        :key="tab.id"
                        role="tab"
                        type="button"
                        :aria-selected="activeTab === tab.id"
                        :class="['drawer__tab', activeTab === tab.id && 'is-active']"
                        @click="activeTab = tab.id"
                    >
                        <Icon :name="tab.icon" :size="13" />
                        {{ tab.label }}
                        <span v-if="tab.badge" class="drawer__tab-badge">{{ tab.badge }}</span>
                    </button>
                </nav>
            </header>

            <!-- Body -->
            <div class="drawer__body">
                <div v-if="store.loading" class="drawer__loading">
                    <Icon name="refresh" :size="16" />
                    {{ __( 'Loading…', 'statute-seo' ) }}
                </div>
                <template v-else>
                    <div v-if="store.error" class="drawer__error">{{ store.error }}</div>
                    <GeneralTab  v-if="activeTab === 'general'"  class="fade-in" />
                    <SocialTab   v-if="activeTab === 'social'"   class="fade-in" />
                    <AdvancedTab v-if="activeTab === 'advanced'" class="fade-in" />
                    <SchemaTab   v-if="activeTab === 'schema'"   class="fade-in" />
                    <LinksTab    v-if="activeTab === 'links'"    class="fade-in" />
                    <AiTab       v-if="activeTab === 'ai'"       class="fade-in" />
                    <WriteTab    v-if="activeTab === 'write'"    class="fade-in" />
                    <ChatTab     v-if="activeTab === 'chat'"     class="fade-in" />
                </template>
            </div>

            <!-- Footer -->
            <footer class="drawer__foot">
                <div class="drawer__foot-meta">
                    <DotPill v-if="store.dirty" tone="gold">
                        <Icon name="bolt" :size="10" />
                        {{ __( 'Unsaved changes', 'statute-seo' ) }}
                    </DotPill>
                    <DotPill v-else tone="green">
                        <Icon name="check" :size="10" />
                        {{ __( 'Saved', 'statute-seo' ) }}
                    </DotPill>
                </div>
                <div class="row">
                    <button class="btn" type="button" @click="store.close()">
                        {{ __( 'Close', 'statute-seo' ) }}
                    </button>
                    <button
                        :class="['btn', store.dirty ? 'btn--accent' : 'btn--ghost']"
                        type="button"
                        :disabled="!store.dirty || store.loading || store.saving"
                        @click="store.save()"
                    >
                        <Icon v-if="store.saving" name="refresh" :size="12" />
                        <Icon v-else name="check" :size="12" />
                        {{ store.saving ? __( 'Saving…', 'statute-seo' ) : __( 'Save changes', 'statute-seo' ) }}
                    </button>
                </div>
            </footer>
        </aside>
    </div>
    <OptimizeScopeModal />
    <BulkMetaDialog />
    <ArticleWizard v-if="canWrite" />
    <!--
        The one ConnectDialog and CreditsDialog of the drawer app, on every
        screen the drawer loads. The Posts list bulk optimize and the drawer
        AI tab open them through cloudDialogs / handleCloudError; do not
        mount them again in a tab or child component.
    -->
    <ConnectDialog />
    <CreditsDialog />
</template>

<script setup>
import { computed, ref, watch, onMounted, onUnmounted } from 'vue'
import { __ } from '@wordpress/i18n'
import { message } from 'ant-design-vue'
import { configureMessage } from '@/js/lib/configureMessage'
import { useDrawerStore } from './store'
import { OBJECT_TYPES } from './constants'
import { scoreBand } from '@/js/lib/scoreBands'
import Ring    from '@/js/components/ui/Ring.vue'
import DotPill from '@/js/components/ui/DotPill.vue'
import Icon    from '@/js/components/ui/Icon.vue'
import GeneralTab  from './tabs/GeneralTab.vue'
import SocialTab   from './tabs/SocialTab.vue'
import AdvancedTab from './tabs/AdvancedTab.vue'
import SchemaTab   from './tabs/SchemaTab.vue'
import AiTab       from './tabs/AiTab.vue'
import WriteTab    from './tabs/WriteTab.vue'
import ChatTab     from './tabs/ChatTab.vue'
import LinksTab    from './tabs/LinksTab.vue'
import OptimizeScopeModal from './optimize/OptimizeScopeModal.vue'
import ArticleWizard from '@/js/writing/wizard/ArticleWizard.vue'
import BulkMetaDialog from '@/js/components/bulk-meta/BulkMetaDialog.vue'
import ConnectDialog from '@/js/components/ai/ConnectDialog.vue'
import CreditsDialog from '@/js/components/ai/CreditsDialog.vue'
import { refreshCloudContext, useCloudContext } from '@/js/cloud/cloudContext'

configureMessage()

const store = useDrawerStore()
const activeTab = ref('general')

const TABS = [
    { id: 'general',  label: __( 'General',  'statute-seo' ), icon: 'settings' },
    { id: 'social',   label: __( 'Social',   'statute-seo' ), icon: 'image' },
    { id: 'advanced', label: __( 'Advanced', 'statute-seo' ), icon: 'code' },
    { id: 'schema',   label: __( 'Schema',   'statute-seo' ), icon: 'code',  postOnly: true },
    { id: 'links',    label: __( 'Links',    'statute-seo' ), icon: 'arrow-right', postOnly: true },
    { id: 'ai',       label: __( 'AI',       'statute-seo' ), icon: 'wand',  postOnly: true },
    { id: 'write',    label: __( 'Write',    'statute-seo' ), icon: 'wand',  postOnly: true, writeOnly: true },
    { id: 'chat',     label: __( 'Chat',     'statute-seo' ), icon: 'spark', postOnly: true, writeOnly: true },
]

// The Write and Chat tabs show only when the Content AI writer module is on and the user may use it.
const canWrite = Boolean((window.statuteSeoDrawer || {}).canWrite)

const isPost = computed(() => store.activeObject?.type === OBJECT_TYPES.POST)

const visibleTabs = computed(() => TABS.filter((tab) => (!tab.postOnly || isPost.value) && (!tab.writeOnly || canWrite)))

// Build the kicker line ("Post · post #123" etc.).
const objectKicker = computed(() => {
    const type = store.activeObject?.type || ''
    const id   = store.activeObject?.id   || ''
    const typeLabel = {
        [OBJECT_TYPES.POST]: __( 'Post', 'statute-seo' ),
        [OBJECT_TYPES.TERM]: __( 'Term', 'statute-seo' ),
        [OBJECT_TYPES.USER]: __( 'User', 'statute-seo' ),
    }[type] || ''
    /* translators: 1: object type label (Post/Term/User) 2: object ID number */
    return typeLabel ? `${typeLabel} · #${id}` : `#${id}`
})

// Score — read the audit-computed score the store fetched alongside the
// editable fields. `null` means we don't have a score yet (still loading,
// non-post object, or fetch error); the Ring renders a 0 placeholder.
const headScore = computed(() => {
    return typeof store.score === 'number' ? store.score : 0
})

// The pill uses the shared score bands so it matches the editor and list
// chips; DotPill only has green, gold and red tones, so the bands fold onto
// those, and a missing score shows the neutral "No data" pill.
const PILL_TONES = { excellent: 'green', good: 'green', 'needs-work': 'gold', poor: 'red', critical: 'red' }

const headBand = computed(() => scoreBand(typeof store.score === 'number' ? store.score : null))

const scoreTone = computed(() => PILL_TONES[headBand.value.band] || '')

const scoreLabel = computed(() => headBand.value.label)

// Toast on successful save.
const wasSaving = ref(false)
watch(
    () => store.saving,
    (saving) => {
        if (wasSaving.value && !saving && !store.error) {
            message.success(__( 'SEO data saved', 'statute-seo' ))
        }
        wasSaving.value = saving
    },
)

// Fetch the live balance each time the drawer opens, since credits can change
// elsewhere (another tab, a bulk run, billing) while this page stays open.
const cloud = useCloudContext()
watch(
    () => store.isOpen,
    (open) => {
        if (open && cloud.connected) refreshCloudContext(true)
    },
)

// Open on the tab the opener asked for when it is shown; otherwise reset the
// tab when the object type changes so schema/ai don't leak across types.
watch(
    () => store.activeObject,
    (object, previous) => {
        const requested = visibleTabs.value.find((tab) => tab.id === store.requestedTab)
        if (requested) {
            activeTab.value = requested.id
        } else if (object?.type !== previous?.type) {
            activeTab.value = 'general'
        }
    },
)

// Escape key closes the drawer.
function onKeydown(e) {
    if (e.key === 'Escape' && store.isOpen) {
        store.close()
    }
}

onMounted(() => window.addEventListener('keydown', onKeydown))
onUnmounted(() => window.removeEventListener('keydown', onKeydown))
</script>
