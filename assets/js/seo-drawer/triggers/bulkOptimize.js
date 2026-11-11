/**
 * Statute SEO - Posts-list "Optimize SEO" bulk action interceptor.
 *
 * Opens the optimize scope modal before the bulk action request is sent, or
 * the Connect dialog when the site is not connected to Statute Cloud or its
 * address changed since it connected. On
 * confirm the posts the modal did not preview are unchecked, the chosen
 * groups are added to the list-table form as hidden fields and the form is
 * submitted, so BulkActions::handle_optimize() receives them
 * together with core's bulk-posts nonce. A connection, credit or plan error
 * the submit ran into comes back on the next page load and opens the matching
 * dialog.
 *
 * @since 1.0.0
 */
import { BULK_OPTIMIZE_ACTION, OPTIMIZE_FEATURED_IMAGE_FIELD, OPTIMIZE_GROUPS_FIELD, OPTIMIZE_NOT_AUDITED_FIELD } from '../constants'
import { openOptimizeScope } from '../optimize/useOptimizeScope'
import { useCloudContext } from '@/js/cloud/cloudContext'
import { openConnectWhenNeeded } from '@/js/cloud/cloudDialogs'
import { handleCloudError } from '@/js/cloud/handleCloudError'
import { isFilterSubmit } from '@/js/lib/filterSubmit'

/**
 * Bulk action core will run for a submit.
 *
 * Mirrors WP_List_Table::current_action(): the top select wins unless it is
 * left at -1, then the bottom one is used. Also used by the bulk titles and
 * descriptions trigger.
 *
 * @since 1.0.0
 *
 * @param {HTMLFormElement} form List-table form.
 * @returns {string} Action value.
 */
export function chosenAction(form) {
    const top = form.querySelector('select[name="action"]')
    if (top && top.value !== '-1') return top.value
    const bottom = form.querySelector('select[name="action2"]')
    return bottom ? bottom.value : ''
}

/**
 * Open the dialog that comes before a bulk optimize.
 *
 * The scope modal when the site can use Statute Cloud, else the Connect
 * dialog, so the request never goes out without a usable connection.
 *
 * @since 1.0.0
 *
 * @param {number[]|string[]} postIds   Selected posts.
 * @param {Function}          onConfirm Scope modal confirm callback.
 * @param {Object}            cloud     Cloud context.
 * @returns {boolean} True when the scope modal opened.
 */
export function openBulkOptimize(postIds, onConfirm, cloud = useCloudContext()) {
    if (openConnectWhenNeeded(cloud)) return false
    openOptimizeScope({ postIds, onConfirm, bulk: true })
    return true
}

/**
 * Open the dialog for the cloud error the last bulk optimize submit returned.
 *
 * BulkActions hands the mapped error to the drawer config after the
 * post-action redirect.
 *
 * @since 1.0.0
 *
 * @param {Object} config Drawer config (`window.statuteSeoDrawer`).
 * @returns {boolean} True when a dialog opened.
 */
export function showBulkOptimizeError(config) {
    return Boolean(config && config.bulkOptimizeError) && handleCloudError(config.bulkOptimizeError)
}

/**
 * Set the list-table form up for the bulk optimize the scope modal confirmed.
 *
 * Unchecks every selected post the modal did not preview, so only the posts
 * its cost covers are sent and charged, and adds the chosen groups, the
 * featured image option and how many posts were left out for lack of an
 * audit (so the notice still reports them) as hidden fields, replacing any
 * left by an earlier confirm.
 *
 * @since 1.0.0
 *
 * @param {HTMLFormElement} form    List-table form.
 * @param {string[]}        groups  Chosen scope groups.
 * @param {{featuredImage: boolean, postIds: number[], notAudited: number}} options Scope modal options.
 * @returns {void}
 */
export function prepareBulkOptimizeForm(form, groups, options) {
    const previewed = options.postIds.map(String)
    form.querySelectorAll('input[name="post[]"]:checked').forEach((input) => {
        if (!previewed.includes(String(input.value))) input.checked = false
    })
    form.querySelectorAll(`input[name="${OPTIMIZE_GROUPS_FIELD}[]"], input[name="${OPTIMIZE_FEATURED_IMAGE_FIELD}"], input[name="${OPTIMIZE_NOT_AUDITED_FIELD}"]`).forEach((input) => input.remove())
    const addField = (name, value) => {
        const input = form.ownerDocument.createElement('input')
        input.type = 'hidden'
        input.name = name
        input.value = value
        form.appendChild(input)
    }
    groups.forEach((group) => addField(`${OPTIMIZE_GROUPS_FIELD}[]`, group))
    if (options.featuredImage) {
        addField(OPTIMIZE_FEATURED_IMAGE_FIELD, '1')
    }
    if (options.notAudited > 0) {
        addField(OPTIMIZE_NOT_AUDITED_FIELD, String(options.notAudited))
    }
}

/**
 * Install the submit interceptor on the Posts list.
 *
 * A pending bulk optimize error opens its dialog on any drawer screen, since
 * the notice is shown on whichever admin page loads next.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
export function installBulkOptimizeTrigger() {
    showBulkOptimizeError(window.statuteSeoDrawer)

    const form = document.getElementById('posts-filter')
    if (!form) return

    form.addEventListener('submit', (event) => {
        if (isFilterSubmit(event) || chosenAction(form) !== BULK_OPTIMIZE_ACTION) return

        const postIds = Array.from(form.querySelectorAll('input[name="post[]"]:checked')).map((input) => input.value)
        if (!postIds.length) return

        event.preventDefault()
        openBulkOptimize(postIds, (groups, options) => {
            prepareBulkOptimizeForm(form, groups, options)
            // Native submit() skips this listener, so the request goes out as-is.
            form.submit()
            return new Promise(() => {})
        })
    })
}
