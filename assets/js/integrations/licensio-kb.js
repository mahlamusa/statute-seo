/**
 * Statute SEO - Licensio Knowledge Base apps entry.
 *
 * Loaded on the KB Articles, Categories and Tags app screens, next to the
 * SEO drawer, to register the Statute SEO extensions.
 *
 * @since 1.0.0
 */
import { registerExtensions } from './licensioKbExtensions'
import { registerTermExtensions } from './termColumns'

registerExtensions(window.licensioKb && window.licensioKb.extensions)
registerTermExtensions(window.licensioKb && window.licensioKb.extensions)
