/**
 * SEO Maestro - SEO Meta custom hook.
 *
 * Manages post meta fields for SEO data with server hydration.
 */
import { useEntityProp } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { useState, useEffect, useRef, useCallback } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { REST_BASE } from '../constants/options';

/**
 * Meta keys managed by SEO Maestro.
 */
const SEO_META_KEYS = [
	'_seo_maestro_title',
	'_seo_maestro_meta_description',
	'_seo_maestro_focus_keywords',
	'_seo_maestro_h1_tag',
	'_seo_maestro_geo_target',
	'_seo_maestro_pillar_content',
	'_seo_maestro_canonical_url',
	'_seo_maestro_robots_noindex',
	'_seo_maestro_robots_nofollow',
	'_seo_maestro_schema_type',
	'_seo_maestro_facebook_title',
	'_seo_maestro_facebook_description',
	'_seo_maestro_facebook_image',
	'_seo_maestro_twitter_title',
	'_seo_maestro_twitter_description',
	'_seo_maestro_twitter_image',
];

/**
 * Hook for managing SEO meta fields.
 *
 * @param {number} postId   - Post ID
 * @param {string} postType - Post type
 * @return {Object} Meta state and update functions
 */
export function useSeoMeta( postId, postType ) {
	const [ meta, setMeta ] = useEntityProp( 'postType', postType, 'meta' );
	const hydratedRef = useRef( false );
	const [ isHydrating, setIsHydrating ] = useState( false );

	// Reset hydration flag when post changes
	useEffect( () => {
		hydratedRef.current = false;
	}, [ postId ] );

	// Hydrate meta from server when entity has missing SEO keys
	useEffect( () => {
		if ( ! postId || ! postType || ! setMeta ) {
			return;
		}

		const currentMeta = meta || {};
		const missingKeys = SEO_META_KEYS.some( ( key ) => currentMeta[ key ] === undefined );

		if ( ! missingKeys || hydratedRef.current ) {
			return;
		}

		setIsHydrating( true );

		// Get REST base for the post type
		let restBase = postType === 'page' ? 'pages' : 'posts';
		try {
			const pt = wp.data.select( 'core' )?.getPostType?.( postType );
			if ( pt?.rest_base ) {
				restBase = pt.rest_base;
			}
		} catch ( e ) {
			// Use default
		}

		const path = `/wp/v2/${ restBase }/${ postId }?context=edit`;

		apiFetch( { path } )
			.then( ( res ) => {
				const serverMeta = res.meta || {};
				const merged = { ...currentMeta };

				SEO_META_KEYS.forEach( ( key ) => {
					if ( merged[ key ] === undefined && serverMeta[ key ] !== undefined ) {
						merged[ key ] = serverMeta[ key ];
					}
				} );

				if ( JSON.stringify( merged ) !== JSON.stringify( currentMeta ) ) {
					setMeta( merged );
				}
				hydratedRef.current = true;
			} )
			.catch( () => {
				hydratedRef.current = true;
			} )
			.finally( () => {
				setIsHydrating( false );
			} );
	}, [ postId, postType, meta, setMeta ] );

	/**
	 * Update a single meta field.
	 *
	 * @param {string} key   - Meta key
	 * @param {*}      value - New value
	 */
	const updateMeta = useCallback(
		( key, value ) => {
			setMeta( ( prev ) => ( { ...prev, [ key ]: value } ) );
		},
		[ setMeta ]
	);

	/**
	 * Update multiple meta fields at once.
	 *
	 * @param {Object} updates - Key-value pairs to update
	 */
	const updateMetaMultiple = useCallback(
		( updates ) => {
			setMeta( ( prev ) => ( { ...prev, ...updates } ) );
		},
		[ setMeta ]
	);

	/**
	 * Get a meta field value with fallback.
	 *
	 * @param {string} key      - Meta key
	 * @param {*}      fallback - Default value if not set
	 * @return {*} Field value
	 */
	const getMeta = useCallback(
		( key, fallback = '' ) => {
			return ( meta || {} )[ key ] ?? fallback;
		},
		[ meta ]
	);

	/**
	 * Check if a boolean meta field is truthy.
	 *
	 * @param {string} key - Meta key
	 * @return {boolean} True if truthy
	 */
	const isMetaTrue = useCallback(
		( key ) => {
			const value = ( meta || {} )[ key ];
			return value === true || value === '1' || value === 1;
		},
		[ meta ]
	);

	return {
		meta: meta || {},
		setMeta,
		updateMeta,
		updateMetaMultiple,
		getMeta,
		isMetaTrue,
		isHydrating,
		seoMetaKeys: SEO_META_KEYS,
	};
}

export default useSeoMeta;
