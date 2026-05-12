/**
 * SEO Maestro - SEO Score custom hook.
 *
 * Fetches and caches SEO score, subscribes to post save events.
 */
import { useState, useEffect, useCallback, useRef } from '@wordpress/element';
import { subscribe, select } from '@wordpress/data';
import apiFetch from '@wordpress/api-fetch';
import { REST_BASE } from '../constants/options';
import { DEFAULT_CRITERIA, getCriteriaWithDefaults } from '../constants/criteria';

/**
 * Hook for managing SEO score and audit criteria.
 *
 * @param {number} postId - Post ID
 * @return {Object} Score state and control functions
 */
export function useSeoScore( postId ) {
	const [ scoreData, setScoreData ] = useState( {
		score: 0,
		lastUpdated: '',
		criteria: {},
		loading: true,
		error: null,
	} );

	const fetchInProgressRef = useRef( false );

	/**
	 * Fetch SEO score from API.
	 */
	const fetchScore = useCallback( async () => {
		if ( ! postId || fetchInProgressRef.current ) {
			return;
		}

		fetchInProgressRef.current = true;
		setScoreData( ( prev ) => ( { ...prev, loading: true, error: null } ) );

		try {
			const res = await apiFetch( {
				path: `${ REST_BASE }/posts/${ postId }/seo-score`,
			} );

			setScoreData( {
				score: res.score ?? 0,
				lastUpdated: res.lastUpdated || '',
				criteria: res.criteria || {},
				loading: false,
				error: null,
			} );
		} catch ( err ) {
			setScoreData( ( prev ) => ( {
				...prev,
				loading: false,
				error: err?.message || 'Failed to fetch score',
			} ) );
		} finally {
			fetchInProgressRef.current = false;
		}
	}, [ postId ] );

	/**
	 * Run audit and refetch score.
	 */
	const runAudit = useCallback( async () => {
		if ( ! postId ) {
			return;
		}

		setScoreData( ( prev ) => ( { ...prev, loading: true, error: null } ) );

		try {
			await apiFetch( {
				path: `${ REST_BASE }/posts/${ postId }/audit`,
				method: 'POST',
			} );

			// Fetch updated score after audit
			await fetchScore();
		} catch ( err ) {
			setScoreData( ( prev ) => ( {
				...prev,
				loading: false,
				error: err?.message || 'Audit failed',
			} ) );
		}
	}, [ postId, fetchScore ] );

	// Initial fetch when post ID changes
	useEffect( () => {
		if ( postId ) {
			fetchScore();
		}
	}, [ postId, fetchScore ] );

	// Subscribe to post save events for automatic score refresh
	useEffect( () => {
		if ( ! postId ) {
			return;
		}

		let wasSaving = false;
		const unsubscribe = subscribe( () => {
			const editor = select( 'core/editor' );
			if ( ! editor?.isSavingPost ) {
				return;
			}

			const isSaving = editor.isSavingPost();
			const isAutosaving = editor.isAutosavingPost?.() ?? false;

			// When save completes (was saving, now not saving, not autosave)
			if ( wasSaving && ! isSaving && ! isAutosaving ) {
				// Delay fetches to allow server processing
				setTimeout( () => fetchScore(), 2500 );
				setTimeout( () => fetchScore(), 5000 );
			}

			wasSaving = !! isSaving;
		} );

		return unsubscribe;
	}, [ postId, fetchScore ] );

	/**
	 * Get criteria for a specific section with defaults.
	 */
	const getSectionCriteria = useCallback(
		( sectionKey ) => {
			return getCriteriaWithDefaults( sectionKey, scoreData.criteria[ sectionKey ] );
		},
		[ scoreData.criteria ]
	);

	/**
	 * Get all flattened criteria as array.
	 */
	const getAllCriteria = useCallback( () => {
		const all = [];
		Object.keys( scoreData.criteria ).forEach( ( key ) => {
			const section = scoreData.criteria[ key ];
			if ( Array.isArray( section ) ) {
				section.forEach( ( item ) => {
					all.push( { ...item, section: key } );
				} );
			}
		} );
		return all;
	}, [ scoreData.criteria ] );

	/**
	 * Count errors across all or specific sections.
	 */
	const getErrorCount = useCallback(
		( sectionKey = null ) => {
			if ( sectionKey ) {
				const criteria = getSectionCriteria( sectionKey );
				return criteria.filter(
					( c ) => c.status === 'fail' || c.status === 'warning'
				).length;
			}

			// Count across all sections
			let count = 0;
			Object.keys( scoreData.criteria ).forEach( ( key ) => {
				const section = scoreData.criteria[ key ];
				if ( Array.isArray( section ) ) {
					count += section.filter(
						( c ) => c.status === 'fail' || c.status === 'warning'
					).length;
				}
			} );
			return count;
		},
		[ scoreData.criteria, getSectionCriteria ]
	);

	return {
		// State
		score: scoreData.score,
		criteria: scoreData.criteria,
		lastUpdated: scoreData.lastUpdated,
		loading: scoreData.loading,
		error: scoreData.error,

		// Actions
		fetchScore,
		runAudit,
		refresh: fetchScore,

		// Helpers
		getSectionCriteria,
		getAllCriteria,
		getErrorCount,
	};
}

export default useSeoScore;
