/**
 * SEO Maestro - Error handling custom hook for Gutenberg.
 *
 * Provides centralized error classification and display.
 */
import { useState, useCallback } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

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
 * Default error messages by type/status.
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
 * Classify an error object.
 *
 * @param {Error|Object} error - Error to classify
 * @return {Object} Classified error with type, message, details
 */
export function classifyError( error ) {
	if ( ! error ) {
		return { type: ErrorTypes.UNKNOWN, message: ErrorMessages.default };
	}

	// Axios-style error with response
	if ( error.response ) {
		const status = error.response.status;
		const data = error.response.data;

		// Auth errors
		if ( status === 401 ) {
			return {
				type: ErrorTypes.AUTH,
				message: ErrorMessages[ 401 ],
				shouldLogout: true,
			};
		}
		if ( status === 403 ) {
			return {
				type: ErrorTypes.AUTH,
				message: ErrorMessages[ 403 ],
			};
		}

		// Server errors
		if ( status >= 500 ) {
			return {
				type: ErrorTypes.SERVER,
				message: ErrorMessages[ status ] || ErrorMessages[ 500 ],
			};
		}

		// Validation errors
		if ( status === 422 || status === 400 ) {
			return {
				type: ErrorTypes.VALIDATION,
				message: data?.message || data?.error || __( 'Validation error.', 'seo-maestro' ),
				details: data?.errors || {},
			};
		}

		// Other API errors
		return {
			type: ErrorTypes.SERVER,
			message: data?.message || data?.error || ErrorMessages.default,
		};
	}

	// Network error (request made, no response)
	if ( error.request || error.code === 'ERR_NETWORK' ) {
		return {
			type: ErrorTypes.NETWORK,
			message: ErrorMessages.ERR_NETWORK,
		};
	}

	// Timeout
	if ( error.code === 'ECONNABORTED' ) {
		return {
			type: ErrorTypes.NETWORK,
			message: ErrorMessages.ECONNABORTED,
		};
	}

	// WordPress apiFetch error format
	if ( error.code && error.message ) {
		return {
			type: ErrorTypes.SERVER,
			message: error.message,
			code: error.code,
		};
	}

	// Generic error with message
	if ( error.message ) {
		return {
			type: ErrorTypes.UNKNOWN,
			message: error.message,
		};
	}

	return { type: ErrorTypes.UNKNOWN, message: ErrorMessages.default };
}

/**
 * Hook for centralized error handling in Gutenberg components.
 *
 * @return {Object} Error state and handling functions
 */
export function useErrorHandler() {
	const [ error, setError ] = useState( null );

	/**
	 * Handle an error with classification and optional actions.
	 *
	 * @param {Error|Object} err     - Error to handle
	 * @param {Object}       options - Handling options
	 * @return {Object} Classified error info
	 */
	const handleError = useCallback( ( err, options = {} ) => {
		const { silent = false, onRetry = null, onAuthError = null } = options;
		const classified = classifyError( err );

		// Set error state
		setError( {
			...classified,
			original: err,
			timestamp: new Date(),
			onRetry,
		} );

		// Handle auth errors specially
		if ( classified.shouldLogout ) {
			if ( onAuthError ) {
				onAuthError();
			} else {
				// Redirect to login
				const loginUrl = window.seoMaestroEditor?.loginUrl || '/wp-login.php';
				window.location.href = `${ loginUrl }?redirect_to=${ encodeURIComponent(
					window.location.href
				) }`;
			}
			return classified;
		}

		// Log in development
		if ( process.env.NODE_ENV === 'development' ) {
			console.error( '[SEO Maestro Error]', {
				type: classified.type,
				message: classified.message,
				original: err,
			} );
		}

		return classified;
	}, [] );

	/**
	 * Clear the current error.
	 */
	const clearError = useCallback( () => {
		setError( null );
	}, [] );

	/**
	 * Create a wrapped API function with error handling.
	 *
	 * @param {Function} apiFn - API function to wrap
	 * @param {Object}   opts  - Error handling options
	 * @return {Function} Wrapped function
	 */
	const withErrorHandling = useCallback(
		( apiFn, opts = {} ) => {
			return async ( ...args ) => {
				try {
					return await apiFn( ...args );
				} catch ( err ) {
					handleError( err, opts );
					throw err;
				}
			};
		},
		[ handleError ]
	);

	return {
		// State
		error,
		hasError: !! error,

		// Actions
		handleError,
		clearError,
		withErrorHandling,

		// Helpers
		classifyError,
		ErrorTypes,
	};
}

export default useErrorHandler;
