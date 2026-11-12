/**
 * Statute SEO - Extension hooks for the Redirections screen.
 *
 * Other plugins extend the screen through the global `wp.hooks` instance
 * (the `wp-hooks` script), never a copy bundled here, so a script that loads
 * before or after the app registers on the same instance. This module reads
 * the hooks and checks what extensions return; it has no DOM or Vue so the
 * rules stay testable. Nothing changes on the screen when no extension is
 * registered.
 *
 * Filters (`wp.hooks.addFilter( name, namespace, callback )`):
 *
 * - `statuteSeo.redirections.formFields` ( fields, { mode, row } )
 *   Add `{ id, render( el, context ), slot? }` to the add/edit form. `slot`
 *   is `afterSource` or `beforeAdvanced` (default). `render` gets an empty
 *   element and `{ mode, row, form }`; it may return a cleanup function.
 * - `statuteSeo.redirections.savePayload` ( payload, { mode, id, row, form } )
 *   Return the request body for POST /redirections or PUT /redirections/{id},
 *   with extra keys added. A value that is not a plain object is ignored.
 * - `statuteSeo.redirections.listColumns` ( columns )
 *   Add `{ id, label, render( el, row ) }`. `label` is the header text.
 * - `statuteSeo.redirections.rowActions` ( actions, row )
 *   Add `{ id, label, icon?, onClick( row, api ) }` to a row's actions.
 * - `statuteSeo.redirections.bulkActions` ( actions )
 *   Add `{ id, label, onApply( ids, api ) }` to the bulk action select.
 * - `statuteSeo.redirections.toolbarActions` ( actions )
 *   Add `{ id, label, onClick( api ) }` buttons next to Add Redirect.
 *
 * Actions:
 *
 * - `statuteSeo.redirections.saved` ( { mode, id, redirect, payload } ) fires
 *   after a redirect is created or updated, before the list reloads.
 * - `statuteSeo.redirections.reload` - fire it with `wp.hooks.doAction()` to
 *   make the screen reload the list.
 *
 * `api` is `{ reload }`. The screen reloads the list itself after a bulk
 * `onApply` resolves.
 *
 * Rules for extension authors:
 *
 * - Register under your own namespace, not `statute-seo/redirections`.
 * - Ids must match `/^[a-z0-9_-]+$/i`. Invalid or duplicate ids, missing
 *   labels and missing callbacks are dropped without notice.
 * - A filter callback that throws drops every extension item of that hook
 *   for that render, so keep callbacks cheap and free of side effects. Do
 *   not add or remove hooks of this screen inside a filter callback.
 * - A `savePayload` callback that throws cancels the save with an error.
 * - `render` runs when its element mounts: when the form opens, when the list
 *   reloads and when a hook of this screen is added or removed. It does not
 *   run again when a row changes in place (e.g. the status toggle). A form
 *   field's cleanup runs when the form opens next, not when it closes.
 * - `form` is the live form model ({ source_url, header_code, target_url,
 *   status, position }); `row` is the redirect as the list REST route
 *   returned it. Both are Vue proxies.
 * - Labels are shown as text. What `render` puts in its element is up to the
 *   extension: write row and form values with `textContent`, never
 *   `innerHTML`, since source and target URLs come from user input.
 * - `icon` is an icon name the screen already uses (e.g. `log`, `wand`,
 *   `filter`); without one the button shows its label.
 * - `saved.id` is null when the response carried no id.
 *
 * Load the script on this screen only from the PHP action
 * `statute_seo_admin_app_enqueued` ( $page, $handle ) when $page is
 * `statute-seo-redirections`, with `$handle` and `wp-hooks` as dependencies.
 *
 * @since 1.0.0
 */

/**
 * Prefix shared by every hook name of the Redirections screen.
 *
 * @since 1.0.0
 */
export const HOOK_PREFIX = 'statuteSeo.redirections.'

/**
 * Hook names of the Redirections screen.
 *
 * @since 1.0.0
 */
export const HOOKS = Object.freeze({
    formFields: HOOK_PREFIX + 'formFields',
    savePayload: HOOK_PREFIX + 'savePayload',
    listColumns: HOOK_PREFIX + 'listColumns',
    rowActions: HOOK_PREFIX + 'rowActions',
    bulkActions: HOOK_PREFIX + 'bulkActions',
    toolbarActions: HOOK_PREFIX + 'toolbarActions',
    saved: HOOK_PREFIX + 'saved',
    reload: HOOK_PREFIX + 'reload',
})

/**
 * Namespace the screen registers its own hook callbacks under.
 *
 * @since 1.0.0
 */
export const NAMESPACE = 'statute-seo/redirections'

/**
 * Form slots an extension field can render in.
 *
 * @since 1.0.0
 */
export const FORM_SLOTS = Object.freeze(['afterSource', 'beforeAdvanced'])

const ID_PATTERN = /^[a-z0-9_-]+$/i

/**
 * Report an extension error without breaking the screen.
 *
 * @since 1.0.0
 *
 * @param {string} where What was running when the error was thrown.
 * @param {*}      error The error.
 * @returns {void}
 */
export function reportExtensionError(where, error) {
    if (typeof console !== 'undefined') {
        console.error('[statute-seo] Redirections extension failed in ' + where, error)
    }
}

/**
 * Run an extension callback, reporting instead of throwing on error.
 *
 * @since 1.0.0
 *
 * @param {string}   where    What is running, for the error report.
 * @param {Function} callback Extension callback.
 * @param {...*}     args     Arguments for the callback.
 * @returns {*} The callback's return value, or undefined when it threw.
 */
export function runSafely(where, callback, ...args) {
    try {
        return callback(...args)
    } catch (error) {
        reportExtensionError(where, error)
        return undefined
    }
}

/**
 * Whether a value is a plain object (not an array, not null).
 *
 * @since 1.0.0
 *
 * @param {*} value Value to check.
 * @returns {boolean} True for a plain object.
 */
function isPlainObject(value) {
    return value !== null && typeof value === 'object' && !Array.isArray(value)
}

/**
 * Keep the valid descriptors of a filter result, first id wins.
 *
 * @since 1.0.0
 *
 * @param {*}        list    Filter result.
 * @param {Function} isValid Returns true for a usable descriptor.
 * @returns {Array<object>} Valid descriptors.
 */
function keepValid(list, isValid) {
    if (!Array.isArray(list)) {
        return []
    }
    const seen = new Set()
    return list.filter((item) => {
        if (!isPlainObject(item) || typeof item.id !== 'string' || !ID_PATTERN.test(item.id) || seen.has(item.id)) {
            return false
        }
        if (!isValid(item)) {
            return false
        }
        seen.add(item.id)
        return true
    })
}

/**
 * Whether a descriptor has a non-empty string label.
 *
 * @since 1.0.0
 *
 * @param {object} item Descriptor.
 * @returns {boolean} True when the label can be shown.
 */
function hasLabel(item) {
    return typeof item.label === 'string' && item.label.trim() !== ''
}

/**
 * Create the extension reader for a hooks instance.
 *
 * With no hooks instance (no `wp.hooks` on the page) every list is empty,
 * the payload is returned unchanged and the signals do nothing.
 *
 * @since 1.0.0
 *
 * @param {object|null|undefined} hooks A `@wordpress/hooks` instance, usually `window.wp.hooks`.
 * @returns {object} Extension reader.
 */
export function createRedirectionExtensions(hooks) {
    const ready = Boolean(hooks && typeof hooks.applyFilters === 'function')

    /**
     * Apply a list filter and keep the valid descriptors.
     *
     * @since 1.0.0
     *
     * @param {string}   name    Filter name.
     * @param {Function} isValid Descriptor check.
     * @param {...*}     args    Extra filter arguments.
     * @returns {Array<object>} Valid descriptors.
     */
    function list(name, isValid, ...args) {
        if (!ready) {
            return []
        }
        return runSafely(name, () => keepValid(hooks.applyFilters(name, [], ...args), isValid)) || []
    }

    return {
        /**
         * Extra form fields, each with a known slot.
         *
         * @since 1.0.0
         *
         * @param {{mode: string, row: (object|null)}} context Form context.
         * @returns {Array<{id: string, render: Function, slot: string}>} Fields.
         */
        formFields(context) {
            const fields = list(HOOKS.formFields, (item) => typeof item.render === 'function', context)
            return runSafely(HOOKS.formFields, () => fields.map((item) => ({
                ...item,
                slot: FORM_SLOTS.includes(item.slot) ? item.slot : 'beforeAdvanced',
            }))) || []
        },

        /**
         * Extra list columns.
         *
         * @since 1.0.0
         *
         * @returns {Array<{id: string, label: string, render: Function}>} Columns.
         */
        listColumns() {
            return list(HOOKS.listColumns, (item) => hasLabel(item) && typeof item.render === 'function')
        },

        /**
         * Extra actions for one row.
         *
         * @since 1.0.0
         *
         * @param {object} row Redirect row.
         * @returns {Array<{id: string, label: string, icon: (string|undefined), onClick: Function}>} Actions.
         */
        rowActions(row) {
            return list(HOOKS.rowActions, (item) => hasLabel(item) && typeof item.onClick === 'function', row)
        },

        /**
         * Extra bulk actions.
         *
         * @since 1.0.0
         *
         * @returns {Array<{id: string, label: string, onApply: Function}>} Actions.
         */
        bulkActions() {
            return list(HOOKS.bulkActions, (item) => hasLabel(item) && typeof item.onApply === 'function')
        },

        /**
         * Extra toolbar buttons.
         *
         * @since 1.0.0
         *
         * @returns {Array<{id: string, label: string, onClick: Function}>} Buttons.
         */
        toolbarActions() {
            return list(HOOKS.toolbarActions, (item) => hasLabel(item) && typeof item.onClick === 'function')
        },

        /**
         * Let extensions add keys to a save request body.
         *
         * A filter that throws is reported and the error is thrown on, so the
         * screen cancels the save instead of dropping the extension's fields.
         *
         * @since 1.0.0
         *
         * @param {object} payload Request body built by the screen.
         * @param {object} context `{ mode, id, row, form }`.
         * @returns {object} The filtered body, or the original when a filter returned something else.
         * @throws {*} What a filter threw.
         */
        savePayload(payload, context) {
            if (!ready) {
                return payload
            }
            let result
            try {
                result = hooks.applyFilters(HOOKS.savePayload, { ...payload }, context)
            } catch (error) {
                reportExtensionError(HOOKS.savePayload, error)
                throw error
            }
            return isPlainObject(result) ? result : payload
        },

        /**
         * Tell extensions a redirect was saved.
         *
         * @since 1.0.0
         *
         * @param {{mode: string, id: number, redirect: object, payload: object}} detail Saved redirect.
         * @returns {void}
         */
        saved(detail) {
            if (ready && typeof hooks.doAction === 'function') {
                runSafely(HOOKS.saved, () => hooks.doAction(HOOKS.saved, detail))
            }
        },

        /**
         * Call back when an extension asks for a list reload.
         *
         * @since 1.0.0
         *
         * @param {Function} callback Reloads the list.
         * @returns {Function} Removes the listener.
         */
        onReload(callback) {
            if (!ready || typeof hooks.addAction !== 'function') {
                return () => {}
            }
            hooks.addAction(HOOKS.reload, NAMESPACE, () => callback())
            return () => hooks.removeAction(HOOKS.reload, NAMESPACE)
        },

        /**
         * Call back when an extension adds or removes a hook of this screen.
         *
         * Lets the screen pick up extensions that register after it mounted.
         *
         * @since 1.0.0
         *
         * @param {Function} callback Called with no arguments.
         * @returns {Function} Removes the listeners.
         */
        onChange(callback) {
            if (!ready || typeof hooks.addAction !== 'function') {
                return () => {}
            }
            const listener = (hookName, namespace) => {
                if (typeof hookName === 'string' && hookName.startsWith(HOOK_PREFIX) && namespace !== NAMESPACE) {
                    callback()
                }
            }
            hooks.addAction('hookAdded', NAMESPACE, listener)
            hooks.addAction('hookRemoved', NAMESPACE, listener)
            return () => {
                hooks.removeAction('hookAdded', NAMESPACE)
                hooks.removeAction('hookRemoved', NAMESPACE)
            }
        },
    }
}
