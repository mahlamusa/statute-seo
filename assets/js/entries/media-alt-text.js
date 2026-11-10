/**
 * Statute SEO - Media Library entry for the AI alt text bulk action.
 *
 * Mounts the confirm, Connect and credits dialogs and installs the bulk action
 * interceptor.
 *
 * @since 1.0.0
 */
import '../media-alt-text/media-alt-text.css'
import { createApp } from 'vue'
import MediaAltTextApp from '../media-alt-text/MediaAltTextApp.vue'
import { installBulkAltTextTrigger } from '../media-alt-text/bulkAltText'

/**
 * Mount the app and install the trigger.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function boot() {
    const root = document.createElement('div')
    root.id = 'statute-seo-media-alt-root'
    document.body.appendChild(root)
    createApp(MediaAltTextApp).mount(root)
    installBulkAltTextTrigger()
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot, { once: true })
} else {
    boot()
}
