/**
 * Statute SEO - Licensio Knowledge Base apps entry.
 *
 * Loaded on the KB Articles, Categories and Tags app screens, next to the
 * SEO drawer, to register the Statute SEO extensions, and on the Articles
 * app to show the bulk progress banner once the app has rendered.
 *
 * @since 1.0.0
 */
import { registerExtensions } from './licensioKbExtensions'
import { registerTermExtensions } from './termColumns'
import { installArticleBulkBanner } from './articleBulkBanner'

registerExtensions(window.licensioKb && window.licensioKb.extensions)
registerTermExtensions(window.licensioKb && window.licensioKb.extensions)

const startBanner = () => installArticleBulkBanner(window.statuteSeoKbBulk)
if ('loading' === document.readyState) {
    document.addEventListener('DOMContentLoaded', startBanner, { once: true })
} else {
    startBanner()
}
