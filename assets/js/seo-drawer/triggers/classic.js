/**
 * SEO Maestro - Classic editor trigger installer.
 *
 * On classic edit screens PHP renders `<div class="seo-maestro-classic-trigger"
 * data-id data-type>...</div>`. The shared delegated click handler in
 * triggers/list.js handles the open dispatch — this installer only exists for
 * future hooks (e.g. injecting the trigger somewhere DOM-side when PHP can't).
 *
 * @since 1.0.0
 */
export function installClassicTrigger() {
    // No-op: the markup is rendered server-side and click delegation lives in
    // triggers/list.js. Kept as a named installer so the registration site in
    // main.js documents intent.
}
