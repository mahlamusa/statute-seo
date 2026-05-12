/**
 * SEO Maestro - Header Score Badge component.
 *
 * Injects SEO score badge into the editor header, next to save/publish button.
 */
import { useSelect } from '@wordpress/data';
import { useState, useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { REST_BASE } from '../../constants/options';
import { getScoreClass } from '../../utils/score';

/**
 * HeaderScoreBadge component.
 */
function HeaderScoreBadge() {
	const postId = useSelect( ( select ) => {
		const editor = select( 'core/editor' );
		if ( editor?.getCurrentPostId ) {
			return editor.getCurrentPostId();
		}
		if ( editor?.getCurrentPost ) {
			return editor.getCurrentPost()?.id;
		}
		return null;
	}, [] );

	const postType = useSelect( ( select ) => {
		const editor = select( 'core/editor' );
		if ( editor?.getCurrentPostType ) {
			return editor.getCurrentPostType();
		}
		if ( editor?.getCurrentPost ) {
			return editor.getCurrentPost()?.type;
		}
		return null;
	}, [] );

	const allowedPostTypes = window.seoMaestroEditor?.postTypes || [ 'post', 'page' ];

	// Don't render for disallowed post types
	if ( ! postType || ( allowedPostTypes.length > 0 && ! allowedPostTypes.includes( postType ) ) ) {
		return null;
	}

	const [ scoreData, setScoreData ] = useState( { score: null, loading: true } );

	// Fetch score on mount and when post changes
	useEffect( () => {
		if ( ! postId ) {
			setScoreData( { score: null, loading: false } );
			return;
		}

		setScoreData( { score: null, loading: true } );

		apiFetch( { path: `${ REST_BASE }/posts/${ postId }/seo-score` } )
			.then( ( res ) => {
				setScoreData( {
					score: res.score != null ? res.score : 0,
					loading: false,
				} );
			} )
			.catch( () => {
				setScoreData( { score: null, loading: false } );
			} );
	}, [ postId ] );

	// Inject badge into header
	useEffect( () => {
		if ( scoreData.loading && scoreData.score === null ) {
			return;
		}

		const findAndInject = () => {
			const root =
				document.querySelector( '.edit-post-header' ) ||
				document.querySelector( '.interface-header' ) ||
				document.querySelector( '[class*="edit-post"]' );

			if ( ! root ) {
				return false;
			}

			// Check for existing badge
			const existing = root.querySelector( '.seo-maestro-header-score' );
			if ( existing ) {
				existing.textContent = scoreData.loading
					? '—'
					: `${ scoreData.score ?? 0 }/100`;

				if ( ! scoreData.loading ) {
					existing.className = `seo-maestro-header-score ${ getScoreClass( scoreData.score ?? 0 ) }`;
				}
				return true;
			}

			// Find the settings/actions area
			const actions =
				root.querySelector( '.edit-post-header__settings' ) ||
				root.querySelector( '.interface-header__actions' ) ||
				root.querySelector( '[class*="header__settings"]' );

			if ( ! actions ) {
				return false;
			}

			// Find insert point (after save/publish button)
			const saveBtn =
				actions.querySelector( '.editor-post-publish-button' ) ||
				actions.querySelector( '[aria-label="Save"]' ) ||
				actions.querySelector( '[aria-label="Publish"]' ) ||
				actions.querySelector( 'button[class*="publish"]' );

			const insertBefore = saveBtn?.nextSibling || null;

			// Create badge element
			const badge = document.createElement( 'div' );
			badge.className = 'seo-maestro-header-score';
			badge.setAttribute( 'aria-label', __( 'SEO Score', 'seo-maestro' ) );
			badge.style.cssText = 'display:inline-flex;align-items:center;margin-left:12px;margin-right:8px;font-size:13px;font-weight:600;';

			if ( scoreData.loading ) {
				badge.textContent = '—';
				badge.className = `seo-maestro-header-score seo-maestro-score--critical`;
			} else {
				const score = scoreData.score ?? 0;
				badge.textContent = `${ score }/100`;
				badge.className = `seo-maestro-header-score ${ getScoreClass( score ) }`;
			}

			// Insert into DOM
			if ( insertBefore ) {
				actions.insertBefore( badge, insertBefore );
			} else if ( saveBtn ) {
				saveBtn.parentNode.insertBefore( badge, saveBtn.nextSibling );
			} else {
				actions.insertBefore( badge, actions.firstChild );
			}

			return true;
		};

		const done = findAndInject();
		if ( ! done ) {
			let elapsed = 0;
			const intervalId = setInterval( () => {
				elapsed += 200;
				if ( findAndInject() || elapsed > 3000 ) {
					clearInterval( intervalId );
				}
			}, 200 );

			return () => clearInterval( intervalId );
		}
	}, [ scoreData.loading, scoreData.score ] );

	// This component doesn't render anything directly
	return null;
}

export default HeaderScoreBadge;
