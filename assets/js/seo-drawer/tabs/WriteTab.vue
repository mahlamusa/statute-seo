<template>
    <div class="dtab">
        <section class="dcard">
            <div class="eyebrow">{{ __( 'Article wizard', 'statute-seo' ) }}</div>
            <h2 class="dh2">{{ __( 'Write a full article', 'statute-seo' ) }}</h2>
            <p class="dim" style="margin: 6px 0 10px; font-size: 13px; line-height: 1.5;">
                {{ __( 'From a keyword to a researched, SEO-ready draft: research, title, outline, the article, then SEO set-up, FAQ and internal links.', 'statute-seo' ) }}
            </p>
            <button type="button" class="btn btn--accent btn--sm" @click="openWizard">
                {{ __( 'Write an article', 'statute-seo' ) }}
            </button>
            <p v-if="wizardMessage" class="dim" role="alert" style="font-size: 12.5px; margin: 8px 0 0;">{{ wizardMessage }}</p>
        </section>

        <section class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Writing tools', 'statute-seo' ) }}</div>
                    <h2 class="dh2">{{ __( 'Pick a tool', 'statute-seo' ) }}</h2>
                </div>
            </div>
            <ToolsPanel :post-id="postId" :is-product="isProduct" :can-insert="canInsert" :use-as-meta="useAsMeta" @saved="toolHistoryId = $event" />
        </section>

        <section v-if="canUploadFiles" class="dcard">
            <div class="dcard__head">
                <div>
                    <div class="eyebrow">{{ __( 'Image', 'statute-seo' ) }}</div>
                    <h2 class="dh2">{{ __( 'Generate an image with AI', 'statute-seo' ) }}</h2>
                    <p class="dim" style="margin-top: 6px; font-size: 13px; line-height: 1.5;">
                        {{ __( 'Pick one of the options to add it to the Media Library. The others are never downloaded.', 'statute-seo' ) }}
                    </p>
                </div>
            </div>
            <ImageGenerator :post-id="postId" :initial-prompt="imagePrompt" @added="addedImage = $event" />
            <div v-if="addedImage" style="margin-top: 12px;">
                <p class="dim" role="status" style="font-size: 12.5px; margin: 0 0 6px;">
                    {{ __( 'The image is in the Media Library.', 'statute-seo' ) }}
                </p>
                <div v-if="canInsert" class="row" style="gap: 8px; flex-wrap: wrap;">
                    <button type="button" class="btn btn--sm" @click="insertImage">{{ __( 'Insert into post', 'statute-seo' ) }}</button>
                    <button type="button" class="btn btn--sm" @click="featureImage">{{ __( 'Set as featured image', 'statute-seo' ) }}</button>
                </div>
                <p v-if="imageMessage" class="dim" role="alert" style="font-size: 12.5px; margin: 6px 0 0;">{{ imageMessage }}</p>
            </div>
        </section>

        <PostHistory v-if="postId" :post-id="postId" :refresh-key="toolHistoryId" />
    </div>
</template>

<script setup>
/**
 * Statute SEO - Drawer Write tab (shell).
 *
 * The button that opens the article wizard, the writing tools (the
 * catalogue's Freeform tool writes from a free description), the Image tool,
 * which generates AI images, adds the chosen one to the Media Library and can
 * insert it or make it the featured image, and below them the post's Content
 * AI history. Shown only when the Content AI writer module is on and the
 * user may use it.
 *
 * @since 1.0.0
 */
import { computed, onMounted, ref } from 'vue'
import { __ } from '@wordpress/i18n'
import PostHistory from '@/js/writing/components/PostHistory.vue'
import ToolsPanel from '@/js/writing/components/ToolsPanel.vue'
import ImageGenerator from '@/js/writing/images/ImageGenerator.vue'
import { currentPostTitle, imageFigureHtml, setFeaturedImage } from '@/js/writing/images/imageOptions'
import { editsPostOrPage, isElementorEditor } from '@/js/writing/elementor/elementorDocument'
import { pickEditorAdapter } from '@/js/writing/pickEditorAdapter'
import { openArticleWizard } from '@/js/writing/wizard/wizardLauncher'
import { useDrawerStore } from '../store'

const store = useDrawerStore()

const wizardMessage = ref('')
// AI images go into the Media Library, so the Image tool needs the right to upload.
const canUploadFiles = typeof window !== 'undefined' && Boolean((window.statuteSeoDrawer || {}).canUploadFiles)
const imagePrompt = ref('')
const addedImage = ref(null)
const imageMessage = ref('')

// The post title is the first suggestion for the image prompt.
onMounted(() => { imagePrompt.value = currentPostTitle() })

const postId = computed(() => Number(store.activeObject && store.activeObject.id) || 0)
// WordPress names the post type of the edit screen in `typenow`.
const isProduct = typeof window !== 'undefined' && window.typenow === 'product'
// The drawer also opens from the posts list, where there is no editor to insert into. The editor may load after the drawer, so this checks the screen, not the editor.
const canInsert = typeof window !== 'undefined' && ['post-php', 'post-new-php'].includes(window.adminpage)
// The Meta description tool's result can go straight into the drawer's meta description field.
// The last history entry a writing tool saved, so the post history reloads after tool runs too.
const toolHistoryId = ref(0)
const useAsMeta = (text) => store.update('_statute_seo_meta_description', text)

/**
 * Open the article wizard on the post in the editor.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function openWizard() {
    if (openArticleWizard()) {
        wizardMessage.value = ''
    } else if (isElementorEditor(window) && !editsPostOrPage(window)) {
        wizardMessage.value = __( 'The article wizard writes into posts, pages and landing pages, not into headers, footers or other templates.', 'statute-seo' )
    } else {
        wizardMessage.value = __( 'Open the post in the editor to write an article with the wizard.', 'statute-seo' )
    }
}

/**
 * Put the added image into the editor below the selection.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function insertImage() {
    imageMessage.value = ''
    const adapter = pickEditorAdapter()
    const html = imageFigureHtml(addedImage.value)
    try {
        if (!adapter || html === '') throw new Error('no editor')
        adapter.insertBelow(html)
    } catch (error) {
        imageMessage.value = __( 'The image could not be added to the editor. Add it from the Media Library instead.', 'statute-seo' )
    }
}

/**
 * Make the added image the featured image of the post.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function featureImage() {
    imageMessage.value = setFeaturedImage(addedImage.value.id) ? '' : __( 'The featured image could not be set here. Set it from the Featured image box instead.', 'statute-seo' )
}
</script>
