/**
 * Statute SEO - Posts-list "Optimize SEO" bulk action interceptor.
 *
 * Opens the optimize scope modal before the bulk action request is sent. On
 * confirm the chosen groups are added to the list-table form as hidden fields
 * and the form is submitted, so BulkActions::handle_optimize() receives them
 * together with core's bulk-posts nonce.
 *
 * @since 1.0.0
 */
import { BULK_OPTIMIZE_ACTION, OPTIMIZE_GROUPS_FIELD } from '../constants'
import { openOptimizeScope } from '../optimize/useOptimizeScope'

/**
 * Bulk action core will run for a submit.
 *
 * Mirrors WP_List_Table::current_action(): the top select wins unless it is
 * left at -1, then the bottom one is used.
 *
 * @param {HTMLFormElement} form List-table form.
 * @returns {string} Action value.
 */
function chosenAction(form) {
    const top = form.querySelector('select[name="action"]')
    if (top && top.value !== '-1') return top.value
    const bottom = form.querySelector('select[name="action2"]')
    return bottom ? bottom.value : ''
}

/**
 * Install the submit interceptor on the Posts list.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
export function installBulkOptimizeTrigger() {
    const form = document.getElementById('posts-filter')
    if (!form) return

    form.addEventListener('submit', (event) => {
        if (chosenAction(form) !== BULK_OPTIMIZE_ACTION) return

        const postIds = Array.from(form.querySelectorAll('input[name="post[]"]:checked')).map((input) => input.value)
        if (!postIds.length) return

        event.preventDefault()
        openOptimizeScope({
            postIds,
            onConfirm: (groups) => {
                form.querySelectorAll(`input[name="${OPTIMIZE_GROUPS_FIELD}[]"]`).forEach((input) => input.remove())
                groups.forEach((group) => {
                    const input = document.createElement('input')
                    input.type = 'hidden'
                    input.name = `${OPTIMIZE_GROUPS_FIELD}[]`
                    input.value = group
                    form.appendChild(input)
                })
                // Native submit() skips this listener, so the request goes out as-is.
                form.submit()
                return new Promise(() => {})
            },
        })
    })
}
