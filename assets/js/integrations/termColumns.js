/**
 * Statute SEO - SEO column and Edit SEO row action of the Licensio Knowledge
 * Base Categories and Tags apps.
 *
 * The column shows an Edit SEO button on each term the user may edit, and
 * the row action opens the same drawer. Both open the SEO drawer for the
 * term. The first handler run starts refreshing the saved row after each
 * drawer save, once per screen, whichever of the two runs first.
 *
 * @since 1.0.0
 */
import { __ } from '@wordpress/i18n'
import { openSeoDrawer, refreshOnSave } from './drawerBridge'

/**
 * Column and row action keys, as PHP declares them.
 *
 * @since 1.0.0
 */
export const TERM_KEYS = Object.freeze({
    column: 'statute-seo/seo',
    edit: 'statute-seo/edit',
})

/**
 * Build the Edit SEO button of a term.
 *
 * It does not carry the drawer's `.statute-seo-trigger` class, whose own
 * click listener would open the drawer a second time.
 *
 * @since 1.0.0
 *
 * @param {number} id Term ID.
 * @param {Window} [target] Event target the drawer listens on.
 * @returns {HTMLButtonElement} The button.
 */
export function editSeoButton(id, target = window) {
    const button = document.createElement('button')
    button.type = 'button'
    button.className = 'button button-small statute-seo-edit-term'
    button.textContent = __('Edit SEO', 'statute-seo')
    button.addEventListener('click', (event) => {
        event.preventDefault()
        event.stopPropagation()
        openSeoDrawer(id, 'term', target)
    })
    return button
}

/**
 * Create the handlers of one term screen.
 *
 * @since 1.0.0
 *
 * @param {Window} [target] Event target the drawer listens and dispatches on.
 * @returns {{columns: Object, rowActions: Object}} The screen's column and row action handlers.
 */
export function termExtensions(target = window) {
    let wired = false

    /**
     * Wire the drawer save refresh the first time a handler runs.
     *
     * @param {Object} ctx The app context.
     * @returns {void}
     */
    const wire = (ctx) => {
        if (wired || !ctx || 'function' !== typeof ctx.refresh) return
        wired = true
        refreshOnSave(ctx, target)
    }

    return {
        columns: {
            [TERM_KEYS.column]: {
                render(el, row, ctx) {
                    wire(ctx)
                    const cell = (row && row.extensions && row.extensions[TERM_KEYS.column]) || {}
                    if (cell.can_edit) el.appendChild(editSeoButton(row.id, target))
                },
            },
        },
        rowActions: {
            [TERM_KEYS.edit]: {
                run(row, ctx) {
                    wire(ctx)
                    openSeoDrawer(row.id, 'term', target)
                },
            },
        },
    }
}

/**
 * Register the term handlers on the Categories and Tags screens.
 *
 * KB merges each registration into the screen's handlers by key, so this
 * sits beside the Articles registration without touching it.
 *
 * @since 1.0.0
 *
 * @param {Object|undefined} registry `window.licensioKb.extensions`, missing when KB has no extension API.
 * @returns {boolean} Whether the registry was there.
 */
export function registerTermExtensions(registry) {
    if (!registry || typeof registry.register !== 'function') return false

    for (const screen of ['categories', 'tags']) {
        registry.register(screen, termExtensions())
    }

    return true
}
