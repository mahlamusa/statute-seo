/**
 * Statute SEO - Edit SEO row action of the Licensio Knowledge Base Articles app.
 *
 * Opens the SEO drawer for the row's article, and refreshes that row after
 * each drawer save. The label comes from PHP, which declares the action.
 *
 * @since 1.0.0
 */
import { openSeoDrawer, refreshOnSave } from './drawerBridge'

/**
 * Row action key, as PHP declares it.
 *
 * @since 1.0.0
 */
export const EDIT_ACTION_KEY = 'statute-seo/edit'

/**
 * The row action handlers of the Articles app.
 *
 * KB shows the action on every row outside Trash to anyone with the KB's
 * article capability, so the per-row rule of the Posts list (the user may
 * edit the post) is checked here: KB fills `edit_url` only for those rows.
 * On any other row the handler throws, and KB shows its failure toast
 * instead of the drawer opening on an article it would refuse to load.
 *
 * @since 1.0.0
 *
 * @param {Window} [target] Event target the drawer listens and dispatches on; the window when left out.
 * @returns {Object<string, {run: function}>} The handlers, keyed by action key.
 */
export function articleRowActions(target) {
    return {
        [EDIT_ACTION_KEY]: {
            run(row, ctx) {
                if (!row || !row.edit_url) {
                    throw new Error('The current user may not edit this article.')
                }

                const on = target || window
                refreshOnSave(ctx, on)
                openSeoDrawer(row.id, 'post', on)
            },
        },
    }
}
