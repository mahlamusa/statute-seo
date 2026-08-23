<script setup>
/**
 * Reusable social-image picker.
 *
 * Click the thumbnail to open the WordPress Media Library (pick existing or
 * upload), or drag-drop a file onto it to upload via WP core's /wp/v2/media.
 * Emits both the image URL and the attachment ID (the ID feeds og:image
 * dimensions). A URL field below allows manual entry/paste. Used for the OG and
 * Twitter image fields on the Social tab.
 *
 * @since 1.0.0
 */
import { ref, computed, onBeforeUnmount } from 'vue'
import { __ } from '@wordpress/i18n'
import Icon from '@/js/components/ui/Icon.vue'

const props = defineProps({
    /**
     * Current image URL.
     *
     * @since 1.0.0
     */
    url: { type: String, default: '' },

    /**
     * Current attachment ID (empty when the URL was typed manually).
     *
     * @since 1.0.0
     */
    attachmentId: { type: [String, Number], default: '' },

    /**
     * Fallback preview shown (faded) when no URL is set — e.g. the featured
     * image. Never emitted; purely a visual hint of what would be used.
     *
     * @since 1.0.0
     */
    placeholder: { type: String, default: '' },
})

const emit = defineEmits(['update:url', 'update:attachmentId'])

const config = window.statuteSeoDrawer || {}

const dragging    = ref(false)
const uploading   = ref(false)
const uploadError = ref('')

let mediaFrame = null

const previewSrc  = computed(() => props.url || props.placeholder || '')
const hasOwnImage = computed(() => !!props.url)

function setImage(url, id) {
    emit('update:url', url || '')
    emit('update:attachmentId', id ? String(id) : '')
}

function removeImage() {
    setImage('', '')
}

/**
 * Manual URL entry clears the attachment ID so og:image:width/height never
 * carry a stale uploaded image's dimensions.
 *
 * @param {string} value The typed URL.
 */
function onUrlInput(value) {
    emit('update:url', value)
    emit('update:attachmentId', '')
}

function openLibrary() {
    if (uploading.value) {
        return
    }
    if (!window.wp || !window.wp.media) {
        uploadError.value = __( 'Media library is unavailable on this screen.', 'statute-seo' )
        return
    }
    uploadError.value = ''

    if (!mediaFrame) {
        mediaFrame = window.wp.media({
            title: __( 'Select or upload an image', 'statute-seo' ),
            button: { text: __( 'Use this image', 'statute-seo' ) },
            library: { type: 'image' },
            multiple: false,
        })
        mediaFrame.on('select', () => {
            const att = mediaFrame.state().get('selection').first().toJSON()
            if (att && att.url) {
                setImage(att.url, att.id)
            }
        })
    }

    mediaFrame.open()
}

function onDrop(event) {
    dragging.value = false
    const file = event.dataTransfer && event.dataTransfer.files && event.dataTransfer.files[0]
    if (file) {
        uploadFile(file)
    }
}

async function uploadFile(file) {
    if (!file.type || file.type.indexOf('image/') !== 0) {
        uploadError.value = __( 'Please choose an image file.', 'statute-seo' )
        return
    }
    uploadError.value = ''
    uploading.value = true
    try {
        const body = new FormData()
        body.append('file', file)
        const res = await fetch(config.mediaUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-WP-Nonce': config.nonce || '' },
            body,
        })
        const data = await res.json().catch(() => null)
        if (!res.ok || !data || !data.source_url) {
            throw new Error((data && data.message) || __( 'Upload failed.', 'statute-seo' ))
        }
        setImage(data.source_url, data.id)
    } catch (err) {
        uploadError.value = err.message || __( 'Upload failed.', 'statute-seo' )
    } finally {
        uploading.value = false
    }
}

// Tear down the media-library frame so it doesn't outlive the component when
// the drawer closes or switches posts.
onBeforeUnmount(() => {
    if (mediaFrame) {
        mediaFrame.remove()
        mediaFrame = null
    }
})
</script>

<template>
    <div class="imgpick">
        <div
            class="imgpick__drop"
            :class="{ 'imgpick__drop--drag': dragging, 'imgpick__drop--busy': uploading }"
            role="button"
            tabindex="0"
            :aria-label="previewSrc
                ? __( 'Click to change the image, or drop a new one', 'statute-seo' )
                : __( 'Click or drop an image to upload', 'statute-seo' )"
            @click="openLibrary"
            @keydown.enter.prevent="openLibrary"
            @keydown.space.prevent="openLibrary"
            @dragover.prevent="dragging = true"
            @dragleave.prevent="dragging = false"
            @drop.prevent="onDrop"
        >
            <img v-if="previewSrc" :src="previewSrc" alt="" />
            <template v-else>
                <Icon name="image" :size="18" />
                <span>{{ __( 'Click or drop an image', 'statute-seo' ) }}</span>
            </template>
            <div v-if="uploading" class="imgpick__busy">
                <Icon name="refresh" :size="16" />
            </div>
            <div v-if="previewSrc && !uploading" class="imgpick__actions">
                <button
                    type="button"
                    class="imgpick__action"
                    :title="__( 'Change image', 'statute-seo' )"
                    @click.stop="openLibrary"
                >
                    <Icon name="refresh" :size="11" />
                    <span>{{ __( 'Change', 'statute-seo' ) }}</span>
                </button>
                <button
                    v-if="hasOwnImage"
                    type="button"
                    class="imgpick__action imgpick__action--danger"
                    :title="__( 'Remove image', 'statute-seo' )"
                    @click.stop="removeImage"
                >
                    <Icon name="x" :size="11" />
                    <span>{{ __( 'Remove', 'statute-seo' ) }}</span>
                </button>
            </div>
        </div>
        <input
            class="input imgpick__url"
            type="url"
            :value="url"
            :placeholder="placeholder || 'https://…'"
            @input="onUrlInput($event.target.value)"
        />
        <div v-if="uploadError" class="imgpick__error">{{ uploadError }}</div>
    </div>
</template>
