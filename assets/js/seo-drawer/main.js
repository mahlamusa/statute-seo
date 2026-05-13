/**
 * SEO Maestro - Universal SEO drawer bootstrap.
 *
 * Mounts one Vue app into #seo-maestro-drawer-root. Every "Edit SEO" trigger
 * across post lists, term lists, user lists, classic editor, and the block
 * editor dispatches a `seo-maestro:open` CustomEvent that this app listens to.
 *
 * @since 1.0.0
 */
import './drawer.css'
import { createApp } from 'vue'
import { createPinia } from 'pinia'
import App from './App.vue'
import { useDrawerStore } from './store'
import { installListTrigger } from './triggers/list'
import { installClassicTrigger } from './triggers/classic'
import { installGutenbergTrigger } from './triggers/gutenberg'

function ensureRoot() {
    let root = document.getElementById('seo-maestro-drawer-root')
    if (!root) {
        root = document.createElement('div')
        root.id = 'seo-maestro-drawer-root'
        document.body.appendChild(root)
    }
    return root
}

function boot() {
    const app = createApp(App)
    const pinia = createPinia()
    app.use(pinia)
    app.mount(ensureRoot())

    const store = useDrawerStore()

    window.addEventListener('seo-maestro:open', (event) => {
        const detail = event.detail || {}
        if (!detail.id || !detail.type) {
            return
        }
        store.openFor(parseInt(detail.id, 10), detail.type)
    })

    installListTrigger()
    installClassicTrigger()
    installGutenbergTrigger()
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot, { once: true })
} else {
    boot()
}
