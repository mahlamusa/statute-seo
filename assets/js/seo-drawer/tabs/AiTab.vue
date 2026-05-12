<template>
    <div>
        <a-alert
            :message="t('Generate SEO title, description, and focus keywords from the post content using AI.')"
            type="info"
            show-icon
            style="margin-bottom: 16px"
        />

        <a-button
            type="primary"
            :loading="busy"
            :disabled="!postId"
            @click="onGenerate"
        >
            {{ t('Generate SEO copy') }}
        </a-button>

        <a-alert
            v-if="message"
            :message="message"
            :type="messageType"
            show-icon
            style="margin-top: 16px"
            closable
            @close="message = ''"
        />

        <div v-if="afterPreview" class="sm-field" style="margin-top: 16px">
            <label class="sm-field__label">{{ t('Suggested title') }}</label>
            <a-input :value="afterPreview.title" readonly />
            <label class="sm-field__label" style="margin-top: 12px">
                {{ t('Suggested description') }}
            </label>
            <a-textarea :value="afterPreview.meta_description" :rows="3" readonly />
            <a-button style="margin-top: 12px" @click="applyToFields">
                {{ t('Apply to fields') }}
            </a-button>
        </div>
    </div>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useDrawerStore } from '../store'
import { optimizePost } from '../api'
import { t } from '../i18n'

const store = useDrawerStore()
const busy = ref(false)
const message = ref('')
const messageType = ref('info')
const afterPreview = ref(null)

const postId = computed(() => store.activeObject?.id || 0)

async function onGenerate() {
    busy.value = true
    message.value = ''
    afterPreview.value = null
    try {
        const result = await optimizePost(postId.value)
        if (result && result.after) {
            afterPreview.value = result.after
            messageType.value = 'success'
            message.value = t('Optimization queued. Apply the suggestions or save when ready.')
        } else {
            messageType.value = 'success'
            message.value = result.message || t('Optimization queued.')
        }
    } catch (err) {
        messageType.value = 'error'
        message.value = err.message || t('Optimization failed.')
    } finally {
        busy.value = false
    }
}

function applyToFields() {
    if (!afterPreview.value) return
    const { title, meta_description, focus_keywords } = afterPreview.value
    if (title) store.update('_seo_maestro_title', title)
    if (meta_description) store.update('_seo_maestro_meta_description', meta_description)
    if (focus_keywords) {
        const arr = Array.isArray(focus_keywords)
            ? focus_keywords
            : String(focus_keywords).split(',').map((s) => s.trim()).filter(Boolean)
        store.update('_seo_maestro_focus_keywords', arr.slice(0, 5))
    }
    afterPreview.value = null
    message.value = t('Suggestions applied. Click Save to persist.')
    messageType.value = 'success'
}
</script>
