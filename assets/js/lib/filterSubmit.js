/**
 * Statute SEO - Filter button check for the list-table form submit.
 *
 * The Posts and Media lists submit the same form for the bulk action Apply
 * button and the Filter button. Core runs no bulk action when the Filter
 * button (`filter_action`) sent the form, so the bulk AI triggers must let
 * that submit through instead of opening their dialogs.
 *
 * @since 1.0.0
 */

/**
 * Whether the list-table Filter button submitted the form.
 *
 * @since 1.0.0
 *
 * @param {SubmitEvent} event Form submit event.
 * @returns {boolean} True when the submitter is the Filter button.
 */
export function isFilterSubmit(event) {
    return Boolean(event.submitter && event.submitter.name === 'filter_action')
}
