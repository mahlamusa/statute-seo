/**
 * SEO Maestro - Field optimization custom hook.
 *
 * Handles AI-powered field optimization with loading states.
 */
import { useState, useCallback, useRef, useEffect } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import { REST_BASE } from '../constants/options';

/**
 * Field to meta key mapping.
 */
const FIELD_META_MAP = {
	title: '_seo_maestro_title',
	meta_description: '_seo_maestro_meta_description',
	focus_keywords: '_seo_maestro_focus_keywords',
};

/**
 * Hook for AI field optimization.
 *
 * @param {number}   postId     - Post ID
 * @param {Function} updateMeta - Meta update function from useSeoMeta
 * @return {Object} Optimization state and functions
 */
export function useOptimizeField( postId, updateMeta ) {
	const [ optimizing, setOptimizing ] = useState( {} );
	const [ successField, setSuccessField ] = useState( '' );
	const [ notice, setNotice ] = useState( null );
	const abortControllerRef = useRef( null );

	// Cleanup on unmount
	useEffect( () => {
		return () => {
			if ( abortControllerRef.current ) {
				abortControllerRef.current.abort();
			}
		};
	}, [] );

	/**
	 * Optimize a single field using AI.
	 *
	 * @param {string} field - Field identifier (title, meta_description, focus_keywords)
	 */
	const optimizeField = useCallback(
		async ( field ) => {
			if ( ! postId || optimizing[ field ] ) {
				return;
			}

			// Cancel any in-flight request
			if ( abortControllerRef.current ) {
				abortControllerRef.current.abort();
			}
			abortControllerRef.current = new AbortController();

			setOptimizing( ( prev ) => ( { ...prev, [ field ]: true } ) );
			setNotice( null );
			setSuccessField( '' );

			try {
				const res = await apiFetch( {
					path: `${ REST_BASE }/posts/${ postId }/optimize-field`,
					method: 'POST',
					data: { field },
					signal: abortControllerRef.current.signal,
				} );

				// Update meta with optimized value
				if ( res.optimized ) {
					const metaKey = FIELD_META_MAP[ field ];
					if ( metaKey ) {
						updateMeta( metaKey, res.optimized );
					}
				}

				// Show success indicator
				setSuccessField( field );
				setTimeout( () => setSuccessField( '' ), 1200 );

				// Show success notice if provided
				if ( res.message ) {
					setNotice( {
						status: 'success',
						message: res.message,
					} );
				}
			} catch ( err ) {
				// Ignore abort errors
				if ( err.name === 'AbortError' ) {
					return;
				}

				setNotice( {
					status: 'error',
					message: err?.message || __( 'Optimization failed.', 'seo-maestro' ),
				} );
			} finally {
				setOptimizing( ( prev ) => ( { ...prev, [ field ]: false } ) );
				abortControllerRef.current = null;
			}
		},
		[ postId, optimizing, updateMeta ]
	);

	/**
	 * Optimize all fields at once.
	 */
	const optimizeAll = useCallback( async () => {
		if ( ! postId ) {
			return;
		}

		setOptimizing( ( prev ) => ( { ...prev, all: true } ) );
		setNotice( null );

		try {
			const res = await apiFetch( {
				path: `${ REST_BASE }/posts/${ postId }/optimize`,
				method: 'POST',
			} );

			// Update all returned fields
			if ( res.after ) {
				const updates = {};
				if ( res.after.title ) {
					updates._seo_maestro_title = res.after.title;
				}
				if ( res.after.meta_description ) {
					updates._seo_maestro_meta_description = res.after.meta_description;
				}
				if ( res.after.focus_keywords ) {
					updates._seo_maestro_focus_keywords = res.after.focus_keywords;
				}

				if ( Object.keys( updates ).length > 0 ) {
					Object.entries( updates ).forEach( ( [ key, value ] ) => {
						updateMeta( key, value );
					} );
				}
			}

			setNotice( {
				status: 'success',
				message: __( 'Content optimized successfully.', 'seo-maestro' ),
			} );
		} catch ( err ) {
			setNotice( {
				status: 'error',
				message: err?.message || __( 'Optimization failed.', 'seo-maestro' ),
			} );
		} finally {
			setOptimizing( ( prev ) => ( { ...prev, all: false } ) );
		}
	}, [ postId, updateMeta ] );

	/**
	 * Cancel any in-progress optimization.
	 */
	const cancelOptimize = useCallback( () => {
		if ( abortControllerRef.current ) {
			abortControllerRef.current.abort();
			abortControllerRef.current = null;
		}
		setOptimizing( {} );
	}, [] );

	/**
	 * Clear the notice.
	 */
	const clearNotice = useCallback( () => {
		setNotice( null );
	}, [] );

	/**
	 * Check if any field is currently optimizing.
	 */
	const isOptimizing = useCallback(
		( field = null ) => {
			if ( field ) {
				return !! optimizing[ field ];
			}
			return Object.values( optimizing ).some( Boolean );
		},
		[ optimizing ]
	);

	return {
		// State
		optimizing,
		successField,
		notice,

		// Actions
		optimizeField,
		optimizeAll,
		cancelOptimize,
		clearNotice,

		// Helpers
		isOptimizing,
		isFieldSuccess: ( field ) => successField === field,
	};
}

export default useOptimizeField;
