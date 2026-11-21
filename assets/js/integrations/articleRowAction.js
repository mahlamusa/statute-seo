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
 * KB declares the action to anyone with the KB's article capability, so the
 * per-row rule of the Posts list (the user may edit the post) is the
 * handler's `visible` check: KB fills `edit_url` only for those rows, and
 * hides the action on the others.
 *
 * @since 1.0.0
 *
 * @param {Window} [target] Event target the drawer listens and dispatches on.
 * @returns {Object<string, {run: function, visible: function}>} The handlers, keyed by action key.
 */
export function articleRowActions(target = window) {
    return {
        [EDIT_ACTION_KEY]: {
            run(row, ctx) {
                refreshOnSave(ctx, target)
                openSeoDrawer(row.id, 'post', target)
            },
            visible: (row) => Boolean(row && row.edit_url),
        },
    }
}
