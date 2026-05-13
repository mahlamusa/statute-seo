<template>
    <div v-if="store.isOpen" class="drawer-root">
        <div class="drawer-scrim" @click="store.close()" />
        <aside class="drawer" role="dialog" aria-modal="true" :aria-label="__( 'SEO settings', 'seo-maestro' )">

            <!-- Header -->
            <header class="drawer__head">
                <div class="drawer__head-row">
                    <button
                        class="drawer__close"
                        type="button"
                        :aria-label="__( 'Close drawer', 'seo-maestro' )"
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
                            {{ __( 'Editing', 'seo-maestro' ) }} <em>{{ store.objectLabel }}</em>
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

                    <div class="drawer__head-score">
                        <Ring :value="headScore" :size="64" :stroke="6" label="" />
                        <div>
                            <div class="eyebrow">{{ __( 'SEO score', 'seo-maestro' ) }}</div>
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
                    {{ __( 'Loading…', 'seo-maestro' ) }}
                </div>
                <template v-else>
                    <div v-if="store.error" class="drawer__error">{{ store.error }}</div>
                    <GeneralTab  v-if="activeTab === 'general'"  class="fade-in" />
                    <SocialTab   v-if="activeTab === 'social'"   class="fade-in" />
                    <AdvancedTab v-if="activeTab === 'advanced'" class="fade-in" />
                    <SchemaTab   v-if="activeTab === 'schema'"   class="fade-in" />
                    <AiTab       v-if="activeTab === 'ai'"       class="fade-in" />
                </template>
            </div>

            <!-- Footer -->
            <footer class="drawer__foot">
                <div class="drawer__foot-meta">
                    <DotPill v-if="store.dirty" tone="gold">
                        <Icon name="bolt" :size="10" />
                        {{ __( 'Unsaved changes', 'seo-maestro' ) }}
                    </DotPill>
                    <DotPill v-else tone="green">
                        <Icon name="check" :size="10" />
                        {{ __( 'Saved', 'seo-maestro' ) }}
                    </DotPill>
                </div>
                <div class="row">
                    <button class="btn" type="button" @click="store.close()">
                        {{ __( 'Close', 'seo-maestro' ) }}
                    </button>
                    <button
                        :class="['btn', store.dirty ? 'btn--accent' : 'btn--ghost']"
                        type="button"
                        :disabled="!store.dirty || store.loading || store.saving"
                        @click="store.save()"
                    >
                        <Icon v-if="store.saving" name="refresh" :size="12" />
                        <Icon v-else name="check" :size="12" />
                        {{ store.saving ? __( 'Saving…', 'seo-maestro' ) : __( 'Save changes', 'seo-maestro' ) }}
                    </button>
                </div>
            </footer>
        </aside>
    </div>
</template>

<script setup>
import { computed, ref, watch, onMounted, onUnmounted } from 'vue'
import { __ } from '@wordpress/i18n'
import { message } from 'ant-design-vue'
import { useDrawerStore } from './store'
import { OBJECT_TYPES } from './constants'
import Ring    from '@/js/components/ui/Ring.vue'
import DotPill from '@/js/components/ui/DotPill.vue'
import Icon    from '@/js/components/ui/Icon.vue'
import GeneralTab  from './tabs/GeneralTab.vue'
import SocialTab   from './tabs/SocialTab.vue'
import AdvancedTab from './tabs/AdvancedTab.vue'
import SchemaTab   from './tabs/SchemaTab.vue'
import AiTab       from './tabs/AiTab.vue'

message.config({ top: '40px' })

const store = useDrawerStore()
const activeTab = ref('general')

const TABS = [
    { id: 'general',  label: __( 'General',  'seo-maestro' ), icon: 'settings' },
    { id: 'social',   label: __( 'Social',   'seo-maestro' ), icon: 'image' },
    { id: 'advanced', label: __( 'Advanced', 'seo-maestro' ), icon: 'code' },
    { id: 'schema',   label: __( 'Schema',   'seo-maestro' ), icon: 'code',  postOnly: true },
    { id: 'ai',       label: __( 'AI',       'seo-maestro' ), icon: 'wand',  postOnly: true, badge: __( 'Pro', 'seo-maestro' ) },
]

const isPost = computed(() => store.activeObject?.type === OBJECT_TYPES.POST)

const visibleTabs = computed(() => TABS.filter((tab) => !tab.postOnly || isPost.value))

// Build the kicker line ("Post · post #123" etc.).
const objectKicker = computed(() => {
    const type = store.activeObject?.type || ''
    const id   = store.activeObject?.id   || ''
    const typeLabel = {
        [OBJECT_TYPES.POST]: __( 'Post', 'seo-maestro' ),
        [OBJECT_TYPES.TERM]: __( 'Term', 'seo-maestro' ),
        [OBJECT_TYPES.USER]: __( 'User', 'seo-maestro' ),
    }[type] || ''
    /* translators: 1: object type label (Post/Term/User) 2: object ID number */
    return typeLabel ? `${typeLabel} · #${id}` : `#${id}`
})

// Score — use the stored score field when available; otherwise compute a
// rough signal from title + description length and keyword count.
const headScore = computed(() => {
    const stored = store.fields._seo_maestro_score
    if (typeof stored === 'number' && stored >= 0) return stored

    let pts = 0
    const titleLen = (store.fields._seo_maestro_title || '').length
    const descLen  = (store.fields._seo_maestro_meta_description || '').length
    const kwCount  = Array.isArray(store.fields._seo_maestro_focus_keywords)
        ? store.fields._seo_maestro_focus_keywords.length
        : 0

    if (titleLen >= 40 && titleLen <= 60) pts += 40
    else if (titleLen > 0) pts += 20

    if (descLen >= 120 && descLen <= 160) pts += 40
    else if (descLen > 0) pts += 20

    if (kwCount >= 1) pts += 20

    return pts
})

const scoreTone = computed(() => {
    if (headScore.value >= 70) return 'green'
    if (headScore.value >= 40) return 'gold'
    return 'red'
})

const scoreLabel = computed(() => {
    if (headScore.value >= 70) return __( 'Good', 'seo-maestro' )
    if (headScore.value >= 40) return __( 'Needs work', 'seo-maestro' )
    return __( 'Poor', 'seo-maestro' )
})

// Toast on successful save.
const wasSaving = ref(false)
watch(
    () => store.saving,
    (saving) => {
        if (wasSaving.value && !saving && !store.error) {
            message.success(__( 'SEO data saved', 'seo-maestro' ))
        }
        wasSaving.value = saving
    },
)

// Reset tab when object type changes so schema/ai don't leak across types.
watch(
    () => store.activeObject?.type,
    () => {
        activeTab.value = 'general'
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
