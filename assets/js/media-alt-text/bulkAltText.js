/**
 * Statute SEO - Media Library "Generate alt text with AI" bulk action interceptor.
 *
 * Opens the confirm dialog (selected images, most credits the run can cost,
 * the option to fill the alt text in posts) before the bulk action request is
 * sent, or the Connect dialog when the site is not connected to Statute Cloud
 * or its address changed since it connected.
 * On confirm the option is added to the list-table form as a hidden field and
 * the form is submitted, so MediaBulkActions::handle_bulk_action() receives it
 * together with core's bulk-media nonce. A connection, credit or plan error
 * the submit ran into comes back on the next page load and opens the matching
 * dialog.
 *
 * @since 1.0.0
 */
import { ALT_UPDATE_CONTENT_FIELD, BULK_ALT_TEXT_ACTION, openBulkAltText } from './useBulkAltText'
import { useCloudContext } from '@/js/cloud/cloudContext'
import { openConnectWhenNeeded } from '@/js/cloud/cloudDialogs'
import { handleCloudError } from '@/js/cloud/handleCloudError'
import { isFilterSubmit } from '@/js/lib/filterSubmit'

/**
 * Bulk action core will run for a submit.
 *
 * Mirrors WP_List_Table::current_action(): the top select wins unless it is
 * left at -1, then the bottom one is used.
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
 * Open the dialog that comes before a bulk alt text run.
 *
 * @since 1.0.0
 *
 * @param {number}   count     Selected images.
 * @param {Function} onConfirm Confirm callback.
 * @param {Object}   cloud     Cloud context.
 * @returns {boolean} True when the confirm dialog opened.
 */
export function startBulkAltText(count, onConfirm, cloud = useCloudContext()) {
    if (openConnectWhenNeeded(cloud)) return false
    openBulkAltText({ count, onConfirm })
    return true
}

/**
 * Open the dialog for the cloud error the last bulk alt text submit returned.
 *
 * @since 1.0.0
 *
 * @param {Object} config Localized config (`window.statuteSeoConfig`).
 * @returns {boolean} True when a dialog opened.
 */
export function showBulkAltTextError(config) {
    return Boolean(config && config.bulkAltTextError) && handleCloudError(config.bulkAltTextError)
}

/**
 * Install the submit interceptor on the Media Library list.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
export function installBulkAltTextTrigger() {
    showBulkAltTextError(window.statuteSeoConfig)

    const form = document.getElementById('posts-filter')
    if (!form) return

    form.addEventListener('submit', (event) => {
        if (isFilterSubmit(event) || chosenAction(form) !== BULK_ALT_TEXT_ACTION) return

        const count = form.querySelectorAll('input[name="media[]"]:checked').length
        if (!count) return

        event.preventDefault()
        startBulkAltText(count, ({ updateContent }) => {
            form.querySelectorAll(`input[name="${ALT_UPDATE_CONTENT_FIELD}"]`).forEach((input) => input.remove())
            const input = document.createElement('input')
            input.type = 'hidden'
            input.name = ALT_UPDATE_CONTENT_FIELD
            input.value = updateContent ? '1' : '0'
            form.appendChild(input)
            // Native submit() skips this listener, so the request goes out as-is.
            form.submit()
        })
    })
}
