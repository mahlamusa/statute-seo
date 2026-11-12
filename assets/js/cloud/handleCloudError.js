/**
 * Statute SEO - Route a Statute Cloud error to the right dialog.
 *
 * Reads the body PHP builds with CloudErrorMapper::to_rest_response():
 * `{ code, message, cta, credit_balance, current_plan, required_plan }`,
 * plus `support_email` for a locked organization.
 * Used by the Content AI page, the editor drawer AI tab, the Posts list bulk
 * actions and every AI tool.
 *
 * @since 1.0.0
 */
import { applyCloudError } from './cloudContext'
import { openConnectDialog, openCreditsDialog } from './cloudDialogs'

const DIALOG_BY_CODE = {
    not_connected: 'connect',
    site_locked: 'connect',
    site_moved: 'connect',
    insufficient_credits: 'credits',
    plan_required: 'credits',
    organization_locked: 'credits',
}

/**
 * Pull the mapped cloud error out of whatever a request threw or returned.
 *
 * Accepts the response body itself, an axios error (`response.data`) or an
 * Error carrying the body as `payload` (as `cloudRequest()` throws).
 *
 * @since 1.0.0
 *
 * @param {*} error Error or response body.
 * @returns {Object|null} Mapped cloud error, or null when it is not one the dialogs handle.
 */
export function normalizeCloudError(error) {
    if (!error || typeof error !== 'object') return null
    const body = (error.response && error.response.data) || error.payload || error
    if (!body || typeof body !== 'object' || !DIALOG_BY_CODE[body.code]) return null
    return {
        code: body.code,
        message: typeof body.message === 'string' ? body.message : '',
        cta: body.cta || '',
        credit_balance: typeof body.credit_balance === 'number' ? body.credit_balance : null,
        current_plan: body.current_plan || null,
        required_plan: body.required_plan || null,
        support_email: typeof body.support_email === 'string' ? body.support_email : '',
    }
}

/**
 * Open the Connect or credits dialog for a cloud error.
 *
 * A locked organization opens the credits dialog too, which then explains
 * the lock instead of offering credits. A credits or plan error first
 * updates the shared cloud context with the plan and balance it reports, so
 * the dialog opens on what the server says rather than on a cached context.
 *
 * @since 1.0.0
 *
 * @param {*} error Error or response body.
 * @returns {boolean} True when a dialog was opened; false means the caller shows the error itself.
 */
export function handleCloudError(error) {
    const mapped = normalizeCloudError(error)
    if (!mapped) return false
    if (DIALOG_BY_CODE[mapped.code] === 'connect') {
        openConnectDialog(mapped)
    } else {
        applyCloudError(mapped)
        openCreditsDialog(mapped)
    }
    return true
}
