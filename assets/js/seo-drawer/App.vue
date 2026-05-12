<template>
    <a-drawer
        :open="store.isOpen"
        :title="drawerTitle"
        placement="right"
        :width="480"
        :body-style="{ padding: '0' }"
        @close="store.close()"
    >
        <div v-if="store.loading" class="sm-drawer__loading">
            <a-spin />
        </div>
        <div v-else class="sm-drawer__body">
            <a-alert
                v-if="store.error"
                :message="store.error"
                type="error"
                show-icon
                closable
                class="sm-drawer__error"
            />
            <a-tabs v-model:active-key="activeTab" tab-position="top">
                <a-tab-pane key="general" :tab="t('General')">
                    <general-tab />
                </a-tab-pane>
                <a-tab-pane key="social" :tab="t('Social')">
                    <social-tab />
                </a-tab-pane>
                <a-tab-pane key="advanced" :tab="t('Advanced')">
                    <advanced-tab />
                </a-tab-pane>
                <a-tab-pane v-if="isPost" key="schema" :tab="t('Schema')">
                    <schema-tab />
                </a-tab-pane>
                <a-tab-pane v-if="isPost" key="ai" :tab="t('AI')">
                    <ai-tab />
                </a-tab-pane>
            </a-tabs>
        </div>
        <template #footer>
            <div class="sm-drawer__footer">
                <a-button @click="store.close()">{{ t('Close') }}</a-button>
                <a-button
                    type="primary"
                    :loading="store.saving"
                    :disabled="!store.dirty || store.loading"
                    @click="store.save()"
                >
                    {{ t('Save') }}
                </a-button>
            </div>
        </template>
    </a-drawer>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { message } from 'ant-design-vue'
import { useDrawerStore } from './store'
import { OBJECT_TYPES } from './constants'
import { t } from './i18n'
import GeneralTab from './tabs/GeneralTab.vue'
import SocialTab from './tabs/SocialTab.vue'
import AdvancedTab from './tabs/AdvancedTab.vue'
import SchemaTab from './tabs/SchemaTab.vue'
import AiTab from './tabs/AiTab.vue'

// Push the toast container below the WP admin bar (32px desktop, 46px <=782px).
message.config({ top: '40px' })

const store = useDrawerStore()
const activeTab = ref('general')

// Toast on successful save: store.saving flips false with no error.
const wasSaving = ref(false)
watch(
    () => store.saving,
    (saving) => {
        if (wasSaving.value && ! saving && ! store.error) {
            message.success(t('SEO data saved'))
        }
        wasSaving.value = saving
    },
)

const isPost = computed(() => store.activeObject?.type === OBJECT_TYPES.POST)

const drawerTitle = computed(() => {
    const label = store.objectLabel || t('SEO settings')
    const typeLabels = {
        [OBJECT_TYPES.POST]: t('Post'),
        [OBJECT_TYPES.TERM]: t('Term'),
        [OBJECT_TYPES.USER]: t('User'),
    }
    const typeLabel = typeLabels[store.activeObject?.type] || ''
    return typeLabel ? `${typeLabel}: ${label}` : label
})

// Reset tab when object type changes so "schema"/"ai" don't leak across types.
watch(
    () => store.activeObject?.type,
    () => {
        activeTab.value = 'general'
    },
)
</script>

<style>
/* Keep the drawer (and its mask) below the WP admin bar. The toolbar is 32px
 * desktop / 46px mobile; mirror those breakpoints. The .ant-drawer node is
 * `position: fixed` so we can't rely on body padding. */
body.admin-bar .ant-drawer {
    top: 32px;
    height: calc(100% - 32px);
}
@media screen and (max-width: 782px) {
    body.admin-bar .ant-drawer {
        top: 46px;
        height: calc(100% - 46px);
    }
}
.sm-drawer__loading {
    display: flex;
    justify-content: center;
    padding: 64px 16px;
}
.sm-drawer__body {
    padding: 16px 20px 24px;
}
.sm-drawer__error {
    margin-bottom: 12px;
}
.sm-drawer__footer {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
}
.sm-field {
    margin-bottom: 18px;
}
.sm-field__label {
    display: block;
    font-weight: 600;
    margin-bottom: 6px;
    font-size: 13px;
}
.sm-field__help {
    color: rgba(0, 0, 0, 0.45);
    font-size: 12px;
    margin-top: 4px;
}
.sm-field__count {
    text-align: right;
    color: rgba(0, 0, 0, 0.45);
    font-size: 12px;
    margin-top: 4px;
}
.sm-field__count--over {
    color: #d4380d;
}
.sm-preview {
    border: 1px solid #d9d9d9;
    border-radius: 6px;
    padding: 12px 14px;
    margin-bottom: 18px;
    background: #fafafa;
}
.sm-preview__url {
    color: #006621;
    font-size: 12px;
}
.sm-preview__title {
    color: #1a0dab;
    font-size: 16px;
    line-height: 1.3;
    margin: 2px 0;
}
.sm-preview__desc {
    color: #545454;
    font-size: 13px;
    line-height: 1.4;
}
.sm-social-card {
    border: 1px solid #d9d9d9;
    border-radius: 6px;
    overflow: hidden;
    margin-bottom: 12px;
    background: #fff;
}
.sm-social-card__image {
    width: 100%;
    aspect-ratio: 1.91 / 1;
    background-color: #f0f0f0;
    background-size: cover;
    background-position: center;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #999;
}
.sm-social-card__text {
    padding: 10px 12px;
}
.sm-social-card__site {
    color: #65676b;
    font-size: 11px;
    text-transform: uppercase;
}
.sm-social-card__title {
    font-weight: 600;
    font-size: 14px;
    margin-top: 2px;
}
.sm-social-card__desc {
    color: #65676b;
    font-size: 13px;
    margin-top: 2px;
}
.sm-schema-preview {
    background: #1e1e1e;
    color: #f0f0f0;
    padding: 12px;
    border-radius: 4px;
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
    font-size: 12px;
    white-space: pre-wrap;
    word-break: break-word;
    max-height: 280px;
    overflow: auto;
}
</style>
