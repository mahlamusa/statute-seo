/**
 * Statute SEO - Universal SEO drawer bootstrap.
 *
 * Mounts one Vue app into #statute-seo-drawer-root. Every "Edit SEO" trigger
 * across post lists, term lists, user lists, classic editor, and the block
 * editor dispatches a `statute-seo:open` CustomEvent that this app listens to;
 * its detail is `{ id, type }`, plus `tab` to open on a given tab.
 * The app also hosts the optimize scope modal used by the AI tab and the
 * Posts-list "Optimize SEO" bulk action, and the dialog of the Posts-list
 * "Generate SEO titles and descriptions" bulk action (also run for other
 * plugins' screens, such as the Licensio Knowledge Base Articles app), and the Content AI
 * article wizard with its Posts list "Add new with AI" button.
 *
 * @since 1.0.0
 */
import './drawer.css'
import { createApp } from 'vue'
import { createPinia } from 'pinia'
import { message } from 'ant-design-vue'
import App from './App.vue'
import { useDrawerStore } from './store'
import { installListTrigger } from './triggers/list'
import { installClassicTrigger } from './triggers/classic'
import { installGutenbergTrigger } from './triggers/gutenberg'
import { installBulkOptimizeTrigger } from './triggers/bulkOptimize'
import '../cloud/tools'
import { installBulkMetaTrigger } from './triggers/bulkMeta'
import { installHostBulkTrigger } from './triggers/hostBulk'
import { installAddNewWithAi } from '../writing/wizard/addNewWithAi'
import { openWizardWhenRequested } from '../writing/wizard/wizardLauncher'
import { configureMessage } from '../lib/configureMessage'
import { overlayLayer } from '../lib/overlayLayer'

function ensureRoot() {
    let root = document.getElementById('statute-seo-drawer-root')
    if (!root) {
        root = document.createElement('div')
        root.id = 'statute-seo-drawer-root'
        document.body.appendChild(root)
    }
    return root
}

function boot() {
    // Toasts clear the admin bar and show over the drawer and its dialogs.
    configureMessage()
    message.config({ getContainer: () => overlayLayer('toast') })

    const app = createApp(App)
    const pinia = createPinia()
    app.use(pinia)
    app.mount(ensureRoot())

    const store = useDrawerStore()

    window.addEventListener('statute-seo:open', (event) => {
        const detail = event.detail || {}
        if (!detail.id || !detail.type) {
            return
        }
        store.openFor(parseInt(detail.id, 10), detail.type, typeof detail.tab === 'string' ? detail.tab : '')
    })

    installListTrigger()
    installClassicTrigger()
    installGutenbergTrigger()
    installBulkOptimizeTrigger()
    installBulkMetaTrigger()
    installHostBulkTrigger()

    // The article wizard: a Posts list button, and the edit screen that button opens.
    const config = window.statuteSeoDrawer || {}
    if (config.canWrite) {
        installAddNewWithAi({ postTypes: Array.isArray(config.allowedPostTypes) ? config.allowedPostTypes : [] })
        openWizardWhenRequested()
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot, { once: true })
} else {
    boot()
}
