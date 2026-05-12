/**
 * SEO Maestro - Error handling composable for Vue.
 *
 * Provides centralized error classification and display with Ant Design Vue.
 */
import { ref, readonly } from 'vue';
import { message as antMessage } from 'ant-design-vue';
import { __ } from './useI18n';

/**
 * Error type constants.
 */
export const ErrorTypes = {
	NETWORK: 'network',
	AUTH: 'auth',
	VALIDATION: 'validation',
	SERVER: 'server',
	UNKNOWN: 'unknown',
};

/**
 * Default error messages by type/status code.
 */
const ErrorMessages = {
	// Network errors
	ERR_NETWORK: __( 'Network error. Please check your connection.', 'seo-maestro' ),
	ECONNABORTED: __( 'Request timed out. Please try again.', 'seo-maestro' ),

	// Auth errors
	401: __( 'You are not authorized. Please log in again.', 'seo-maestro' ),
	403: __( 'You do not have permission to perform this action.', 'seo-maestro' ),

	// Server errors
	500: __( 'Server error. Please try again later.', 'seo-maestro' ),
	502: __( 'Server is temporarily unavailable.', 'seo-maestro' ),
	503: __( 'Service temporarily unavailable. Please try again.', 'seo-maestro' ),

	// Default
	default: __( 'An unexpected error occurred.', 'seo-maestro' ),
};

/**
 * ErrorHandler class for managing error state and display.
 */
class ErrorHandler {
	constructor() {
		this.lastError = ref( null );
		this.errorHistory = ref( [] );
		this.maxHistorySize = 10;
	}

	/**
	 * Classify an error object.
	 *
	 * @param {Error|Object} error - Error to classify
	 * @return {Object} Classified error with type, message, details
	 */
	classifyError( error ) {
		if ( ! error ) {
			return { type: ErrorTypes.UNKNOWN, message: ErrorMessages.default };
		}

		// Axios-style error with response
		if ( error.response ) {
			const status = error.response.status;
			const data = error.response.data;

			if ( status === 401 ) {
				return {
					type: ErrorTypes.AUTH,
					message: ErrorMessages[ 401 ],
					shouldLogout: true,
				};
			}
			if ( status === 403 ) {
				return { type: ErrorTypes.AUTH, message: ErrorMessages[ 403 ] };
			}
			if ( status >= 500 ) {
				return {
					type: ErrorTypes.SERVER,
					message: ErrorMessages[ status ] || ErrorMessages[ 500 ],
				};
			}
			if ( status === 422 || status === 400 ) {
				return {
					type: ErrorTypes.VALIDATION,
					message: data?.message || data?.error || __( 'Validation error.', 'seo-maestro' ),
					details: data?.errors || {},
				};
			}

			return {
				type: ErrorTypes.SERVER,
				message: data?.message || data?.error || ErrorMessages.default,
			};
		}

		// Network error (no response)
		if ( error.request || error.code === 'ERR_NETWORK' ) {
			return { type: ErrorTypes.NETWORK, message: ErrorMessages.ERR_NETWORK };
		}

		// Timeout
		if ( error.code === 'ECONNABORTED' ) {
			return { type: ErrorTypes.NETWORK, message: ErrorMessages.ECONNABORTED };
		}

		// Generic error with message
		if ( error.message ) {
			return { type: ErrorTypes.UNKNOWN, message: error.message };
		}

		return { type: ErrorTypes.UNKNOWN, message: ErrorMessages.default };
	}

	/**
	 * Handle an error with classification and optional display.
	 *
	 * @param {Error|Object} error   - Error to handle
	 * @param {Object}         options - Handling options
	 * @return {Object} Classified error info
	 */
	handle( error, options = {} ) {
		const {
			silent = false,
			duration = 5,
			onAuthError = null,
			onRetry = null,
		} = options;

		const classified = this.classifyError( error );

		// Store error
		this.lastError.value = {
			...classified,
			original: error,
			timestamp: new Date(),
		};

		this.errorHistory.value = [
			...this.errorHistory.value.slice( -( this.maxHistorySize - 1 ) ),
			this.lastError.value,
		];

		// Handle auth errors specially
		if ( classified.shouldLogout ) {
			if ( onAuthError ) {
				onAuthError();
			} else {
				// Redirect to login
				const loginUrl = window.seoMaestroConfig?.loginUrl || '/wp-login.php';
				window.location.href = `${ loginUrl }?redirect_to=${ encodeURIComponent( window.location.href ) }`;
			}
			return classified;
		}

		// Show message unless silent
		if ( ! silent ) {
			if ( onRetry ) {
				antMessage.error( {
					content: classified.message,
					duration,
					action: () => ( {
						text: __( 'Retry', 'seo-maestro' ),
						onClick: onRetry,
					} ),
				} );
			} else {
				antMessage.error( classified.message, duration );
			}
		}

		// Log to console in development
		if ( import.meta.env?.DEV ) {
			console.error( '[SEO Maestro Error]', {
				type: classified.type,
				message: classified.message,
				original: error,
			} );
		}

		return classified;
	}

	/**
	 * Clear the last error.
	 */
	clear() {
		this.lastError.value = null;
	}

	/**
	 * Get recent error history.
	 *
	 * @param {number} count - Number of errors to return
	 * @return {Array} Error history
	 */
	getHistory( count = 5 ) {
		return this.errorHistory.value.slice( -count );
	}
}

// Singleton instance
let instance = null;

/**
 * Get the singleton ErrorHandler instance.
 *
 * @return {ErrorHandler} Error handler instance
 */
function getErrorHandler() {
	if ( ! instance ) {
		instance = new ErrorHandler();
	}
	return instance;
}

/**
 * Vue composable for centralized error handling.
 *
 * @return {Object} Error state and handling functions
 */
export function useErrorHandler() {
	const handler = getErrorHandler();

	return {
		// State
		lastError: readonly( handler.lastError ),
		errorHistory: readonly( handler.errorHistory ),

		// Actions
		handle: handler.handle.bind( handler ),
		clear: handler.clear.bind( handler ),
		classifyError: handler.classifyError.bind( handler ),

		// Constants
		ErrorTypes,
	};
}

export default useErrorHandler;
