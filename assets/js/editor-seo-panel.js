/**
 * Statute SEO Block Editor: dedicated sidebar (Rank Math-style) + SEO score in header.
 * Uses: wp.element, wp.plugins, wp.editor, wp.data, wp.coreData, wp.components, wp.i18n.
 */
( function () {
	'use strict';

	if ( ! window.wp || ! window.wp.element || ! window.wp.plugins || ! window.wp.data ) {
		return;
	}

	var el = window.wp.element.createElement;
	var useState = window.wp.element.useState;
	var useEffect = window.wp.element.useEffect;
	var useRef = window.wp.element.useRef;
	var useMemo = window.wp.element.useMemo;
	var Fragment = window.wp.element.Fragment;
	var registerPlugin = window.wp.plugins.registerPlugin;
	var PluginSidebar = ( window.wp.editor && window.wp.editor.PluginSidebar );
	if ( ! PluginSidebar ) {
		return;
	}
	var useSelect = window.wp.data.useSelect;
	var useEntityProp = window.wp.coreData && window.wp.coreData.useEntityProp;
	if ( ! useEntityProp ) {
		return;
	}
	var PanelBody = window.wp.components.PanelBody;
	var Button = window.wp.components.Button;
	var TextControl = window.wp.components.TextControl;
	var TextareaControl = window.wp.components.TextareaControl;
	var CheckboxControl = window.wp.components.CheckboxControl;
	var SelectControl = window.wp.components.SelectControl;
	var TabPanel = window.wp.components.TabPanel;
	var Notice = window.wp.components.Notice;
	var Spinner = window.wp.components.Spinner;
	var __ = window.wp.i18n.__;
	var apiFetch = window.wp.apiFetch;
	if ( ! apiFetch && window.wpApiSettings ) {
		apiFetch = function ( opts ) {
			var url = window.wpApiSettings.root + opts.path;
			return window.fetch( url, {
				credentials: 'include',
				headers: { 'X-WP-Nonce': window.wpApiSettings.nonce },
				method: opts.method || 'GET',
			} ).then( function ( r ) { return r.json(); } );
		};
	}

	var REST_BASE = 'statute-seo/v1';

	function getScoreClass( score ) {
		if ( score >= 90 ) return 'statute-seo-score--excellent';
		if ( score >= 70 ) return 'statute-seo-score--good';
		if ( score >= 50 ) return 'statute-seo-score--average';
		if ( score >= 30 ) return 'statute-seo-score--poor';
		return 'statute-seo-score--critical';
	}

	function criterionIcon( status ) {
		var className = 'statute-seo-criterion-icon ';
		var colorClass = 'statute-seo-criterion-icon--info';
		if ( status === 'pass' ) {
			className += 'dashicons dashicons-yes-alt';
			colorClass = 'statute-seo-criterion-icon--pass';
		} else if ( status === 'warning' ) {
			className += 'dashicons dashicons-info';
			colorClass = 'statute-seo-criterion-icon--warning';
		} else if ( status === 'info' ) {
			className += 'dashicons dashicons-info';
			colorClass = 'statute-seo-criterion-icon--info';
		} else {
			className += 'dashicons dashicons-no-alt';
			colorClass = 'statute-seo-criterion-icon--fail';
		}
		return el( 'span', { className: className + ' ' + colorClass } );
	}

	var DEFAULT_CRITERIA = {
		basic_seo: [
			{ id: 'focus_keyword_in_title', status: 'fail', message: __( 'Add Focus Keyword to the SEO title.', 'statute-seo' ) },
			{ id: 'focus_keyword_in_meta_description', status: 'fail', message: __( 'Add Focus Keyword to your SEO Meta Description.', 'statute-seo' ) },
			{ id: 'focus_keyword_in_url', status: 'fail', message: __( 'Use Focus Keyword in the URL.', 'statute-seo' ) },
			{ id: 'focus_keyword_beginning_content', status: 'fail', message: __( 'Use Focus Keyword at the beginning of your content.', 'statute-seo' ) },
			{ id: 'focus_keyword_in_content', status: 'fail', message: __( 'Use Focus Keyword in the content.', 'statute-seo' ) },
			{ id: 'content_min_600_words', status: 'fail', message: __( 'Content should be at least 600 words.', 'statute-seo' ) },
		],
		additional: [
			{ id: 'focus_keyword_in_subheadings', status: 'fail', message: __( 'Use Focus Keyword in subheading(s) like H2, H3, H4, etc..', 'statute-seo' ) },
			{ id: 'image_alt_focus_keyword', status: 'fail', message: __( 'Add an image with your Focus Keyword as alt text.', 'statute-seo' ) },
			{ id: 'keyword_density', status: 'fail', message: __( 'Keyword Density is 0. Aim for around 1% Keyword Density.', 'statute-seo' ) },
			{ id: 'url_length', status: 'fail', message: __( 'URL length will be checked when you run an audit.', 'statute-seo' ) },
			{ id: 'external_links', status: 'fail', message: __( 'Link out to external resources.', 'statute-seo' ) },
			{ id: 'dofollow_external_links', status: 'fail', message: __( 'Add DoFollow links pointing to external resources.', 'statute-seo' ) },
			{ id: 'internal_links', status: 'fail', message: __( 'Add internal links in your content.', 'statute-seo' ) },
			{ id: 'focus_keyword_set', status: 'fail', message: __( 'Set a Focus Keyword for this content.', 'statute-seo' ) },
			{ id: 'content_ai', status: 'info', message: __( 'Use Content AI to optimise.', 'statute-seo' ) },
		],
		title_readability: [
			{ id: 'focus_keyword_beginning_title', status: 'fail', message: __( 'Use the Focus Keyword near the beginning of SEO title.', 'statute-seo' ) },
			{ id: 'title_sentiment', status: 'fail', message: __( "Your title doesn't contain a positive or a negative sentiment word.", 'statute-seo' ) },
			{ id: 'title_power_word', status: 'fail', message: __( "Your title must contain 1 power word(s).", 'statute-seo' ) },
			{ id: 'title_contains_number', status: 'fail', message: __( "Your SEO title doesn't contain a number.", 'statute-seo' ) },
		],
		content_readability: [
			{ id: 'table_of_contents', status: 'fail', message: __( "You don't seem to be using a Table of Contents plugin.", 'statute-seo' ) },
			{ id: 'short_paragraphs', status: 'fail', message: __( 'Content should use short paragraphs.', 'statute-seo' ) },
			{ id: 'rich_media', status: 'fail', message: __( 'You are not using rich media like images or videos.', 'statute-seo' ) },
		],
	};

	function getCriteriaWithDefaults( sectionKey, criteria ) {
		if ( criteria && criteria.length > 0 ) return criteria;
		return DEFAULT_CRITERIA[ sectionKey ] || [];
	}

	function getSectionErrorCount( criteria ) {
		if ( ! criteria || ! criteria.length ) return 0;
		return criteria.filter( function ( c ) { return c.status === 'fail' || c.status === 'warning'; } ).length;
	}

	function renderCriteriaList( criteria ) {
		if ( ! criteria || criteria.length === 0 ) return null;
		return criteria.map( function ( c, i ) {
			return el(
				'div',
				{ key: c.id || i, className: 'statute-seo-criterion-row' },
				[ criterionIcon( c.status ), el( 'span', { className: 'statute-seo-criterion-message' }, c.message || c.label ) ]
			);
		} );
	}

	function CollapsibleAuditSection( props ) {
		var title = props.title;
		var errorCount = props.errorCount;
		var children = props.children;
		var defaultOpen = props.defaultOpen !== false;
		var openState = useState( defaultOpen );
		var isOpen = openState[ 0 ];
		var setOpen = openState[ 1 ];
		var badgeClass = 'statute-seo-audit-section-badge';
		var badgeText;
		if ( errorCount === 0 ) {
			badgeClass += ' statute-seo-audit-section-badge--success';
			badgeText = __( 'All Good', 'statute-seo' );
		} else {
			badgeClass += ' statute-seo-audit-section-badge--error';
			badgeText = errorCount + ' ' + ( errorCount === 1 ? __( 'Error', 'statute-seo' ) : __( 'Errors', 'statute-seo' ) );
		}
		return el(
			'div',
			{ className: 'statute-seo-audit-section' },
			[
				el( 'div', {
					className: 'statute-seo-audit-section-header',
					role: 'button',
					tabIndex: 0,
					'aria-expanded': isOpen,
					onClick: function () { setOpen( ! isOpen ); },
					onKeyDown: function ( e ) { if ( e.key === 'Enter' || e.key === ' ' ) { e.preventDefault(); setOpen( ! isOpen ); } },
				}, [
					el( 'span', { className: 'statute-seo-audit-section-title' }, title ),
					el( 'span', { className: badgeClass }, badgeText ),
					el( 'span', { className: 'statute-seo-audit-section-chevron dashicons dashicons-arrow-down-alt2', style: { transform: isOpen ? 'rotate(180deg)' : 'none' } } ),
				] ),
				el( 'div', { className: 'statute-seo-audit-section-content-wrap' + ( isOpen ? ' is-open' : '' ) },
					el( 'div', { className: 'statute-seo-audit-section-content' }, children )
				),
			]
		);
	}

	/**
	 * Character count indicator with color coding.
	 * Props: value (string), min (number), max (number), warnMax (number).
	 */
	function CharacterCount( props ) {
		var length = ( props.value || '' ).length;
		var min = props.min || 0;
		var max = props.max || 60;
		var warnMax = props.warnMax || ( max + 10 );
		var colorClass;
		if ( length >= min && length <= max ) {
			colorClass = 'statute-seo-char-count--good';
		} else if ( length > max && length <= warnMax ) {
			colorClass = 'statute-seo-char-count--warn';
		} else {
			colorClass = 'statute-seo-char-count--over';
		}
		return el( 'div', { className: 'statute-seo-char-count ' + colorClass },
			length + '/' + max + ' ' + __( 'characters', 'statute-seo' )
		);
	}

	/**
	 * Sparkle SVG icon for optimize buttons.
	 */
	function SparkleIcon( props ) {
		var size = props && props.size || 18;
		return el( 'svg', {
			xmlns: 'http://www.w3.org/2000/svg',
			viewBox: '0 0 24 24',
			width: size,
			height: size,
			fill: 'currentColor',
			style: { verticalAlign: 'middle' },
		},
			el( 'path', { d: 'M12 2L14.09 8.26L20 9.27L15.55 13.97L16.91 20L12 16.9L7.09 20L8.45 13.97L4 9.27L9.91 8.26L12 2Z' } )
		);
	}

	/**
	 * OptimizeButton component: icon-only or labeled, with spinner during loading.
	 * Props: label (string|null), iconOnly (bool), onClick (fn), disabled (bool), loading (bool).
	 */
	function OptimizeButton( props ) {
		var label = props.label;
		var iconOnly = props.iconOnly;
		var onClick = props.onClick;
		var disabled = props.disabled || false;
		var loading = props.loading || false;

		if ( loading ) {
			return el( 'span', {
				className: 'statute-seo-optimize-btn statute-seo-optimize-btn--loading',
				style: { display: 'inline-flex', alignItems: 'center', gap: '4px' },
			}, el( Spinner ) );
		}

		if ( iconOnly ) {
			return el( Button, {
				type: 'button',
				className: 'statute-seo-optimize-btn statute-seo-optimize-btn--icon',
				onClick: onClick,
				disabled: disabled,
				isSmall: true,
				variant: 'tertiary',
				label: label || __( 'Optimize', 'statute-seo' ),
				showTooltip: true,
				style: { minWidth: 'auto', padding: '0 4px' },
			}, el( SparkleIcon, { size: 16 } ) );
		}

		return el( Button, {
			type: 'button',
			className: 'statute-seo-optimize-btn statute-seo-optimize-btn--labeled',
			onClick: onClick,
			disabled: disabled,
			isSmall: true,
			variant: 'secondary',
		}, [
			el( SparkleIcon, { size: 14 } ),
			el( 'span', { style: { marginLeft: '4px' } }, label || __( 'Optimize', 'statute-seo' ) ),
		] );
	}

	/**
	 * Injects SEO score badge into the editor header, to the right of the Save button.
	 */
	function HeaderScoreBadge() {
		var postId = useSelect( function ( select ) {
			var editor = select( 'core/editor' );
			if ( editor && editor.getCurrentPostId ) return editor.getCurrentPostId();
			if ( editor && editor.getCurrentPost ) {
				var post = editor.getCurrentPost();
				return post && post.id;
			}
			return null;
		}, [] );
		var postType = useSelect( function ( select ) {
			var editor = select( 'core/editor' );
			if ( editor && editor.getCurrentPostType ) return editor.getCurrentPostType();
			if ( editor && editor.getCurrentPost ) {
				var post = editor.getCurrentPost();
				return post && post.type;
			}
			return null;
		}, [] );
		var postTypes = ( window.statuteSeoEditor && window.statuteSeoEditor.postTypes ) || [ 'post', 'page' ];
		if ( ! postType || ( postTypes.length > 0 && postTypes.indexOf( postType ) === -1 ) ) {
			return null;
		}

		var scoreState = useState( { score: null, loading: true } );
		var scoreData = scoreState[ 0 ];
		var setScoreData = scoreState[ 1 ];

		useEffect( function () {
			if ( ! postId ) {
				setScoreData( { score: null, loading: false } );
				return;
			}
			apiFetch( { path: REST_BASE + '/posts/' + postId + '/seo-score' } )
				.then( function ( res ) {
					setScoreData( { score: res.score != null ? res.score : 0, loading: false } );
				} )
				.catch( function () {
					setScoreData( { score: null, loading: false } );
				} );
		}, [ postId ] );

		useEffect( function () {
			if ( scoreData.loading && scoreData.score === null ) return;

			function findAndInject() {
				var root = document.querySelector( '.edit-post-header' ) ||
					document.querySelector( '.interface-header' ) ||
					document.querySelector( '[class*="edit-post"]' );
				if ( ! root ) return false;
				var existing = root.querySelector( '.statute-seo-header-score' );
				if ( existing ) {
					existing.textContent = scoreData.loading ? '\u2014' : ( scoreData.score != null ? scoreData.score : 0 ) + '/100';
					if ( ! scoreData.loading ) {
						existing.className = 'statute-seo-header-score ' + getScoreClass( scoreData.score != null ? scoreData.score : 0 );
					}
					return true;
				}

				var actions = root.querySelector( '.edit-post-header__settings' ) ||
					root.querySelector( '.interface-header__actions' ) ||
					root.querySelector( '[class*="header__settings"]' );
				if ( ! actions ) return false;

				var saveBtn = actions.querySelector( '.editor-post-publish-button' ) ||
					actions.querySelector( '[aria-label="Save"]' ) ||
					actions.querySelector( '[aria-label="Publish"]' ) ||
					actions.querySelector( 'button[class*="publish"]' );
				var insertBefore = saveBtn && saveBtn.nextSibling ? saveBtn.nextSibling : null;

				var badge = document.createElement( 'div' );
				badge.className = 'statute-seo-header-score';
				badge.setAttribute( 'aria-label', __( 'SEO Score', 'statute-seo' ) );
				badge.style.cssText = 'display:inline-flex;align-items:center;margin-left:12px;margin-right:8px;font-size:13px;font-weight:600;';
				if ( scoreData.loading ) {
					badge.textContent = '\u2014';
					badge.className = 'statute-seo-header-score statute-seo-score--critical';
				} else {
					var score = scoreData.score != null ? scoreData.score : 0;
					badge.textContent = score + '/100';
					badge.className = 'statute-seo-header-score ' + getScoreClass( score );
				}
				if ( insertBefore ) {
					actions.insertBefore( badge, insertBefore );
				} else if ( saveBtn ) {
					saveBtn.parentNode.insertBefore( badge, saveBtn.nextSibling );
				} else {
					actions.insertBefore( badge, actions.firstChild );
				}
				return true;
			}

			var done = findAndInject();
			if ( ! done ) {
				var t = 0;
				var id = setInterval( function () {
					t += 200;
					if ( findAndInject() || t > 3000 ) clearInterval( id );
				}, 200 );
				return function () { clearInterval( id ); };
			}
		}, [ scoreData.loading, scoreData.score ] );

		return null;
	}

	/**
	 * Truncates text at maxLen with ellipsis.
	 */
	function truncateText( text, maxLen ) {
		if ( ! text ) return '';
		if ( text.length <= maxLen ) return text;
		return text.substring( 0, maxLen ) + '\u2026';
	}

	/**
	 * Enhanced Google SERP snippet preview.
	 */
	function SerpSnippetPreview( props ) {
		var displayTitle = props.displayTitle;
		var metaDescription = props.metaDescription;
		var snippetUrl = props.snippetUrl;
		var siteName = ( window.statuteSeoEditor && window.statuteSeoEditor.siteName ) || '';
		var mobileState = useState( false );
		var isMobile = mobileState[ 0 ];
		var setMobile = mobileState[ 1 ];

		var truncTitle = truncateText( displayTitle || __( '(No title)', 'statute-seo' ), 60 );
		var truncDesc = truncateText( metaDescription || __( '(No meta description)', 'statute-seo' ), 160 );

		var breadcrumbUrl = '';
		if ( snippetUrl ) {
			try {
				var urlObj = new URL( snippetUrl );
				breadcrumbUrl = urlObj.hostname + ' \u203A ' + urlObj.pathname.replace( /^\/|\/$/g, '' ).split( '/' ).join( ' \u203A ' );
			} catch ( e ) {
				breadcrumbUrl = snippetUrl;
			}
		}

		return el( 'div', { className: 'statute-seo-serp-wrap' }, [
			el( 'div', { className: 'statute-seo-serp-toolbar' }, [
				el( 'span', { className: 'statute-seo-preview-label' }, __( 'Preview', 'statute-seo' ) ),
				el( 'div', { className: 'statute-seo-serp-toggle' }, [
					el( Button, {
						type: 'button',
						variant: isMobile ? 'tertiary' : 'secondary',
						isSmall: true,
						onClick: function () { setMobile( false ); },
						'aria-label': __( 'Desktop preview', 'statute-seo' ),
					}, el( 'span', { className: 'dashicons dashicons-desktop' } ) ),
					el( Button, {
						type: 'button',
						variant: isMobile ? 'secondary' : 'tertiary',
						isSmall: true,
						onClick: function () { setMobile( true ); },
						'aria-label': __( 'Mobile preview', 'statute-seo' ),
					}, el( 'span', { className: 'dashicons dashicons-smartphone' } ) ),
				] ),
			] ),
			el( 'div', { className: 'statute-seo-serp-preview' + ( isMobile ? ' statute-seo-serp-mobile' : '' ) }, [
				el( 'div', { className: 'statute-seo-serp-site-row' }, [
					el( 'span', { className: 'statute-seo-serp-favicon' } ),
					el( 'span', { className: 'statute-seo-serp-site-name' }, siteName || __( 'Your Site', 'statute-seo' ) ),
				] ),
				breadcrumbUrl ? el( 'div', { className: 'statute-seo-serp-breadcrumb' }, breadcrumbUrl ) : null,
				el( 'div', { className: 'statute-seo-serp-title' }, truncTitle ),
				el( 'div', { className: 'statute-seo-serp-desc' }, truncDesc ),
			] ),
		] );
	}

	/**
	 * Social preview tab content.
	 */
	function SocialPreviewTab( props ) {
		var meta = props.meta;
		var updateMeta = props.updateMeta;
		var postTitle = props.postTitle;
		var metaDescription = props.metaDescription;
		var seoTitle = props.seoTitle;

		var fbTitle = meta._statute_seo_facebook_title || '';
		var fbDesc = meta._statute_seo_facebook_description || '';
		var fbImage = meta._statute_seo_facebook_image || '';
		var twTitle = meta._statute_seo_twitter_title || '';
		var twDesc = meta._statute_seo_twitter_description || '';
		var twImage = meta._statute_seo_twitter_image || '';

		var fbDisplayTitle = fbTitle || seoTitle || postTitle || __( '(No title)', 'statute-seo' );
		var fbDisplayDesc = fbDesc || metaDescription || __( '(No description)', 'statute-seo' );
		var twDisplayTitle = twTitle || seoTitle || postTitle || __( '(No title)', 'statute-seo' );
		var twDisplayDesc = twDesc || metaDescription || __( '(No description)', 'statute-seo' );

		return el( 'div', { className: 'statute-seo-social-tab' }, [
			el( 'div', { className: 'statute-seo-social-section' }, [
				el( 'h3', { className: 'statute-seo-social-heading' }, __( 'Facebook Preview', 'statute-seo' ) ),
				el( 'div', { className: 'statute-seo-og-preview-card' }, [
					fbImage
						? el( 'div', { className: 'statute-seo-og-preview-image', style: { backgroundImage: 'url(' + fbImage + ')' } } )
						: el( 'div', { className: 'statute-seo-og-preview-image statute-seo-og-preview-image--empty' },
							el( 'span', { className: 'dashicons dashicons-format-image' } )
						),
					el( 'div', { className: 'statute-seo-og-preview-text' }, [
						el( 'div', { className: 'statute-seo-og-preview-site' }, ( window.statuteSeoEditor && window.statuteSeoEditor.siteName ) || '' ),
						el( 'div', { className: 'statute-seo-og-preview-title' }, truncateText( fbDisplayTitle, 60 ) ),
						el( 'div', { className: 'statute-seo-og-preview-desc' }, truncateText( fbDisplayDesc, 160 ) ),
					] ),
				] ),
				el( TextControl, {
					label: __( 'OG Title', 'statute-seo' ),
					value: fbTitle,
					onChange: function ( v ) { updateMeta( '_statute_seo_facebook_title', v ); },
					placeholder: seoTitle || postTitle,
				} ),
				el( TextareaControl, {
					label: __( 'OG Description', 'statute-seo' ),
					value: fbDesc,
					onChange: function ( v ) { updateMeta( '_statute_seo_facebook_description', v ); },
					rows: 2,
					placeholder: metaDescription,
				} ),
				el( TextControl, {
					label: __( 'OG Image URL', 'statute-seo' ),
					value: fbImage,
					onChange: function ( v ) { updateMeta( '_statute_seo_facebook_image', v ); },
					placeholder: 'https://',
				} ),
			] ),
			el( 'div', { className: 'statute-seo-social-section' }, [
				el( 'h3', { className: 'statute-seo-social-heading' }, __( 'Twitter Preview', 'statute-seo' ) ),
				el( 'div', { className: 'statute-seo-twitter-preview-card' }, [
					twImage
						? el( 'div', { className: 'statute-seo-twitter-preview-image', style: { backgroundImage: 'url(' + twImage + ')' } } )
						: el( 'div', { className: 'statute-seo-twitter-preview-image statute-seo-twitter-preview-image--empty' },
							el( 'span', { className: 'dashicons dashicons-format-image' } )
						),
					el( 'div', { className: 'statute-seo-twitter-preview-text' }, [
						el( 'div', { className: 'statute-seo-twitter-preview-title' }, truncateText( twDisplayTitle, 70 ) ),
						el( 'div', { className: 'statute-seo-twitter-preview-desc' }, truncateText( twDisplayDesc, 160 ) ),
					] ),
				] ),
				el( TextControl, {
					label: __( 'Twitter Title', 'statute-seo' ),
					value: twTitle,
					onChange: function ( v ) { updateMeta( '_statute_seo_twitter_title', v ); },
					placeholder: seoTitle || postTitle,
				} ),
				el( TextareaControl, {
					label: __( 'Twitter Description', 'statute-seo' ),
					value: twDesc,
					onChange: function ( v ) { updateMeta( '_statute_seo_twitter_description', v ); },
					rows: 2,
					placeholder: metaDescription,
				} ),
				el( TextControl, {
					label: __( 'Twitter Image URL', 'statute-seo' ),
					value: twImage,
					onChange: function ( v ) { updateMeta( '_statute_seo_twitter_image', v ); },
					placeholder: 'https://',
				} ),
			] ),
		] );
	}

	/**
	 * Advanced tab content: canonical URL, robots checkboxes, H1, Geo.
	 */
	function AdvancedTab( props ) {
		var meta = props.meta;
		var updateMeta = props.updateMeta;
		var snippetUrl = props.snippetUrl;

		var canonicalUrl = meta._statute_seo_canonical_url || '';
		var robotsNoindex = meta._statute_seo_robots_noindex === true || meta._statute_seo_robots_noindex === '1';
		var robotsNofollow = meta._statute_seo_robots_nofollow === true || meta._statute_seo_robots_nofollow === '1';
		var h1Tag = meta._statute_seo_h1_tag || '';
		var geoTarget = meta._statute_seo_geo_target || '';

		var canonicalErrorState = useState( '' );
		var canonicalError = canonicalErrorState[ 0 ];
		var setCanonicalError = canonicalErrorState[ 1 ];

		function validateCanonicalUrl( value ) {
			if ( ! value ) {
				setCanonicalError( '' );
				return;
			}
			try {
				new URL( value );
				setCanonicalError( '' );
			} catch ( e ) {
				setCanonicalError( __( 'Please enter a valid URL.', 'statute-seo' ) );
			}
		}

		return el( 'div', { className: 'statute-seo-advanced-tab' }, [
			el( TextControl, {
				label: __( 'Canonical URL', 'statute-seo' ),
				value: canonicalUrl,
				onChange: function ( v ) { updateMeta( '_statute_seo_canonical_url', v ); },
				onBlur: function () { validateCanonicalUrl( canonicalUrl ); },
				placeholder: snippetUrl || __( 'Default: post permalink', 'statute-seo' ),
				help: canonicalError || undefined,
				className: canonicalError ? 'statute-seo-field-error' : '',
			} ),
			el( 'div', { className: 'statute-seo-robots-section' }, [
				el( 'div', { className: 'statute-seo-robots-heading' }, __( 'Robots Meta', 'statute-seo' ) ),
				el( CheckboxControl, {
					label: __( 'noindex - Prevent search engines from indexing this page', 'statute-seo' ),
					checked: robotsNoindex,
					onChange: function ( v ) { updateMeta( '_statute_seo_robots_noindex', v ); },
				} ),
				el( CheckboxControl, {
					label: __( 'nofollow - Prevent search engines from following links on this page', 'statute-seo' ),
					checked: robotsNofollow,
					onChange: function ( v ) { updateMeta( '_statute_seo_robots_nofollow', v ); },
				} ),
				robotsNoindex ? el( 'div', { className: 'statute-seo-noindex-warning' }, [
					el( 'span', { className: 'dashicons dashicons-warning' } ),
					el( 'span', null, __( 'This page will not appear in search results', 'statute-seo' ) ),
				] ) : null,
			] ),
			el( TextControl, {
				label: __( 'H1 Tag', 'statute-seo' ),
				value: h1Tag,
				onChange: function ( v ) { updateMeta( '_statute_seo_h1_tag', v ); },
			} ),
			el( TextControl, {
				label: __( 'Geo Target', 'statute-seo' ),
				value: geoTarget,
				onChange: function ( v ) { updateMeta( '_statute_seo_geo_target', v ); },
			} ),
		] );
	}

	var SCHEMA_TYPE_OPTIONS = [
		{ label: __( 'None', 'statute-seo' ), value: '' },
		{ label: 'Article', value: 'Article' },
		{ label: 'NewsArticle', value: 'NewsArticle' },
		{ label: 'BlogPosting', value: 'BlogPosting' },
		{ label: 'Product', value: 'Product' },
		{ label: 'FAQPage', value: 'FAQPage' },
		{ label: 'HowTo', value: 'HowTo' },
		{ label: 'Recipe', value: 'Recipe' },
		{ label: 'Event', value: 'Event' },
		{ label: 'LocalBusiness', value: 'LocalBusiness' },
		{ label: 'Person', value: 'Person' },
		{ label: 'Organization', value: 'Organization' },
		{ label: 'WebPage', value: 'WebPage' },
	];

	/**
	 * Schema tab content: type selector + JSON-LD preview.
	 */
	function SchemaTab( props ) {
		var meta = props.meta;
		var updateMeta = props.updateMeta;
		var postTitle = props.postTitle;
		var metaDescription = props.metaDescription;
		var snippetUrl = props.snippetUrl;

		var schemaType = meta._statute_seo_schema_type || '';

		var jsonLdPreview = useMemo( function () {
			if ( ! schemaType ) return '';
			var obj = {
				'@context': 'https://schema.org',
				'@type': schemaType,
				'name': postTitle || '',
				'description': metaDescription || '',
			};
			if ( snippetUrl ) {
				obj.url = snippetUrl;
			}
			return JSON.stringify( obj, null, 2 );
		}, [ schemaType, postTitle, metaDescription, snippetUrl ] );

		return el( 'div', { className: 'statute-seo-schema-tab' }, [
			el( SelectControl, {
				label: __( 'Schema Type', 'statute-seo' ),
				value: schemaType,
				options: SCHEMA_TYPE_OPTIONS,
				onChange: function ( v ) { updateMeta( '_statute_seo_schema_type', v ); },
			} ),
			schemaType
				? el( 'div', { className: 'statute-seo-schema-preview' }, [
					el( 'div', { className: 'statute-seo-schema-preview-label' }, __( 'JSON-LD Preview', 'statute-seo' ) ),
					el( 'pre', { className: 'statute-seo-schema-preview-code' }, jsonLdPreview ),
				] )
				: el( 'p', { className: 'statute-seo-schema-empty' }, __( 'Select a schema type to see the JSON-LD preview.', 'statute-seo' ) ),
		] );
	}

	// All meta keys to hydrate from server on load.
	var HYDRATION_KEYS = [
		'_statute_seo_title', '_statute_seo_meta_description', '_statute_seo_focus_keywords',
		'_statute_seo_h1_tag', '_statute_seo_geo_target', '_statute_seo_pillar_content',
		'_statute_seo_canonical_url', '_statute_seo_robots_noindex', '_statute_seo_robots_nofollow',
		'_statute_seo_schema_type',
		'_statute_seo_facebook_title', '_statute_seo_facebook_description', '_statute_seo_facebook_image',
		'_statute_seo_twitter_title', '_statute_seo_twitter_description', '_statute_seo_twitter_image',
	];

	var SIDEBAR_TABS = [
		{ name: 'general', title: __( 'General', 'statute-seo' ) },
		{ name: 'social', title: __( 'Social', 'statute-seo' ) },
		{ name: 'advanced', title: __( 'Advanced', 'statute-seo' ) },
		{ name: 'schema', title: __( 'Schema', 'statute-seo' ) },
	];

	function StatuteSeoSidebarContent() {
		var postId = useSelect( function ( select ) {
			var editor = select( 'core/editor' );
			if ( editor && editor.getCurrentPostId ) return editor.getCurrentPostId();
			if ( editor && editor.getCurrentPost ) {
				var post = editor.getCurrentPost();
				return post && post.id;
			}
			return null;
		}, [] );
		var postType = useSelect( function ( select ) {
			var editor = select( 'core/editor' );
			if ( editor && editor.getCurrentPostType ) return editor.getCurrentPostType();
			if ( editor && editor.getCurrentPost ) {
				var post = editor.getCurrentPost();
				return post && post.type;
			}
			return null;
		}, [] );
		var postSlug = useSelect( function ( select ) {
			var editor = select( 'core/editor' );
			if ( ! editor || ! editor.getEditedPostAttribute ) return '';
			return editor.getEditedPostAttribute( 'slug' ) || '';
		}, [] );
		var postTitle = useSelect( function ( select ) {
			var editor = select( 'core/editor' );
			if ( ! editor || ! editor.getEditedPostAttribute ) return '';
			return editor.getEditedPostAttribute( 'title' ) || '';
		}, [] );
		var homeUrl = ( window.statuteSeoEditor && window.statuteSeoEditor.homeUrl ) || '';

		var postTypes = ( window.statuteSeoEditor && window.statuteSeoEditor.postTypes ) || [ 'post', 'page' ];
		if ( ! postType ) {
			return el( PanelBody, { title: __( 'Statute SEO', 'statute-seo' ) }, el( 'p', null, __( 'No document loaded.', 'statute-seo' ) ) );
		}
		if ( postTypes.length > 0 && postTypes.indexOf( postType ) === -1 ) {
			return el( PanelBody, { title: __( 'Statute SEO', 'statute-seo' ) }, el( 'p', null, __( 'SEO is not enabled for this post type.', 'statute-seo' ) ) );
		}

		var metaTuple = useEntityProp( 'postType', postType, 'meta' );
		var meta = metaTuple[ 0 ] || {};
		var setMeta = metaTuple[ 1 ];
		var hydratedRef = useRef( false );

		useEffect( function () {
			hydratedRef.current = false;
		}, [ postId ] );

		// Hydrate meta from server when entity has no SEO keys.
		useEffect( function () {
			if ( ! postId || ! postType || ! setMeta ) return;
			var missing = HYDRATION_KEYS.some( function ( k ) { return meta[ k ] === undefined; } );
			if ( ! missing || hydratedRef.current ) return;
			var restBase = ( postType === 'page' ? 'pages' : 'posts' );
			try {
				var pt = window.wp.data.select( 'core' ) && window.wp.data.select( 'core' ).getPostType && window.wp.data.select( 'core' ).getPostType( postType );
				if ( pt && pt.rest_base ) restBase = pt.rest_base;
			} catch ( e ) {}
			var path = '/wp/v2/' + restBase + '/' + postId + '?context=edit';
			apiFetch( { path: path } ).then( function ( res ) {
				var serverMeta = res.meta || {};
				var merged = Object.assign( {}, meta );
				HYDRATION_KEYS.forEach( function ( k ) {
					if ( merged[ k ] === undefined && serverMeta[ k ] !== undefined ) {
						merged[ k ] = serverMeta[ k ];
					}
				} );
				if ( JSON.stringify( merged ) !== JSON.stringify( meta ) ) {
					setMeta( merged );
				}
				hydratedRef.current = true;
			} ).catch( function () {
				hydratedRef.current = true;
			} );
		}, [ postId, postType ] );

		var title = meta._statute_seo_title || '';
		var metaDescription = meta._statute_seo_meta_description || '';
		var focusKeywords = meta._statute_seo_focus_keywords;
		var focusKeywordsStr = Array.isArray( focusKeywords ) ? focusKeywords.join( ', ' ) : ( focusKeywords || '' );
		var pillarContent = meta._statute_seo_pillar_content === true || meta._statute_seo_pillar_content === '1';

		var displayTitle = title || postTitle;
		var snippetUrl = homeUrl && postSlug ? homeUrl.replace( /\/?$/, '/' ) + postSlug + '/' : '';

		var scoreState = useState( { score: 0, lastUpdated: '', criteria: {}, loading: true } );
		var scoreData = scoreState[ 0 ];
		var setScoreData = scoreState[ 1 ];
		var snippetEditOpenState = useState( false );
		var isSnippetEditOpen = snippetEditOpenState[ 0 ];
		var setSnippetEditOpen = snippetEditOpenState[ 1 ];

		function fetchScore() {
			if ( ! postId ) return;
			setScoreData( function ( prev ) { return Object.assign( {}, prev, { loading: true } ); } );
			apiFetch( { path: REST_BASE + '/posts/' + postId + '/seo-score' } )
				.then( function ( res ) {
					setScoreData( {
						score: res.score || 0,
						lastUpdated: res.lastUpdated || '',
						criteria: res.criteria || {},
						loading: false,
					} );
				} )
				.catch( function () {
					setScoreData( function ( prev ) { return Object.assign( {}, prev, { loading: false } ); } );
				} );
		}

		useEffect( function () {
			if ( postId ) fetchScore();
		}, [ postId ] );

		useEffect( function () {
			if ( ! postId ) return;
			var store = window.wp.data;
			var wasSaving = false;
			var unsub = store.subscribe( function () {
				var editor = store.select( 'core/editor' );
				if ( ! editor || ! editor.isSavingPost ) return;
				var isSaving = editor.isSavingPost();
				var isAutosaving = editor.isAutosavingPost && editor.isAutosavingPost();
				if ( wasSaving && ! isSaving && ! isAutosaving ) {
					setScoreData( function ( prev ) { return Object.assign( {}, prev, { loading: true } ); } );
					setTimeout( function () { fetchScore(); }, 2500 );
					setTimeout( function () { fetchScore(); }, 5000 );
				}
				wasSaving = !! isSaving;
			} );
			return unsub;
		}, [ postId ] );

		function runAudit() {
			if ( ! postId ) return;
			setScoreData( function ( prev ) { return Object.assign( {}, prev, { loading: true } ); } );
			apiFetch( {
				path: REST_BASE + '/posts/' + postId + '/audit',
				method: 'POST',
			} ).then( function () {
				fetchScore();
			} ).catch( function () {
				setScoreData( function ( prev ) { return Object.assign( {}, prev, { loading: false } ); } );
			} );
		}

		function updateMeta( key, value ) {
			setMeta( Object.assign( {}, meta, { [ key ]: value } ) );
		}

		// Optimize button states.
		var optimizeTitleState = useState( false );
		var optimizingTitle = optimizeTitleState[ 0 ];
		var setOptimizingTitle = optimizeTitleState[ 1 ];

		var optimizeDescState = useState( false );
		var optimizingDesc = optimizeDescState[ 0 ];
		var setOptimizingDesc = optimizeDescState[ 1 ];

		var optimizeContentState = useState( false );
		var optimizingContent = optimizeContentState[ 0 ];
		var setOptimizingContent = optimizeContentState[ 1 ];

		var optimizeNoticeState = useState( null );
		var optimizeNotice = optimizeNoticeState[ 0 ];
		var setOptimizeNotice = optimizeNoticeState[ 1 ];

		var successFieldState = useState( '' );
		var successField = successFieldState[ 0 ];
		var setSuccessField = successFieldState[ 1 ];

		function optimizeField( field, setLoading ) {
			if ( ! postId ) return;
			setLoading( true );
			setOptimizeNotice( null );
			apiFetch( {
				path: REST_BASE + '/posts/' + postId + '/optimize-field',
				method: 'POST',
				data: { field: field },
			} ).then( function ( res ) {
				if ( res.optimized ) {
					if ( field === 'title' ) {
						updateMeta( '_statute_seo_title', res.optimized );
					} else if ( field === 'meta_description' ) {
						updateMeta( '_statute_seo_meta_description', res.optimized );
					}
				}
				setLoading( false );
				setSuccessField( field );
				setTimeout( function () { setSuccessField( '' ); }, 1200 );
			} ).catch( function ( err ) {
				setOptimizeNotice( { status: 'error', message: ( err && err.message ) || __( 'Optimization failed.', 'statute-seo' ) } );
				setLoading( false );
			} );
		}

		function optimizeContent() {
			if ( ! postId ) return;
			setOptimizingContent( true );
			setOptimizeNotice( null );
			apiFetch( {
				path: REST_BASE + '/posts/' + postId + '/optimize',
				method: 'POST',
			} ).then( function ( res ) {
				if ( res.after ) {
					var newMeta = {};
					if ( res.after.title ) newMeta._statute_seo_title = res.after.title;
					if ( res.after.meta_description ) newMeta._statute_seo_meta_description = res.after.meta_description;
					if ( res.after.focus_keywords ) newMeta._statute_seo_focus_keywords = res.after.focus_keywords;
					setMeta( Object.assign( {}, meta, newMeta ) );
				}
				setOptimizingContent( false );
				setOptimizeNotice( { status: 'success', message: __( 'Content optimized successfully.', 'statute-seo' ) } );
				fetchScore();
			} ).catch( function ( err ) {
				setOptimizeNotice( { status: 'error', message: ( err && err.message ) || __( 'Optimization failed.', 'statute-seo' ) } );
				setOptimizingContent( false );
			} );
		}

		var criteria = scoreData.criteria || {};
		var basicSeo = criteria.basic_seo || [];
		var additional = criteria.additional || [];
		var titleReadability = criteria.title_readability || [];
		var contentReadability = criteria.content_readability || [];

		function renderGeneralTab() {
			return el( 'div', { className: 'statute-seo-general-tab' }, [
				el( SerpSnippetPreview, {
					displayTitle: displayTitle,
					metaDescription: metaDescription,
					snippetUrl: snippetUrl,
				} ),
				el( 'div', { className: 'statute-seo-snippet-edit-wrap' }, [
					el( Button, {
						type: 'button',
						variant: 'primary',
						className: 'statute-seo-edit-snippet',
						onClick: function () {
							setSnippetEditOpen( ! isSnippetEditOpen );
							if ( ! isSnippetEditOpen ) {
								setTimeout( function () {
									var elToFocus = document.querySelector( '.statute-seo-sidebar-panel .statute-seo-snippet-edit-fields' );
									if ( elToFocus ) elToFocus.scrollIntoView( { behavior: 'smooth', block: 'start' } );
								}, 50 );
							}
						},
					}, isSnippetEditOpen ? __( 'Close snippet', 'statute-seo' ) : __( 'Edit Snippet', 'statute-seo' ) ),
					isSnippetEditOpen ? el( 'div', { className: 'statute-seo-snippet-edit-fields' }, [
						el( 'div', { className: 'statute-seo-field-with-optimize', style: { display: 'flex', alignItems: 'flex-start', gap: '4px' } }, [
							el( 'div', { style: { flex: 1 }, className: ( optimizingTitle ? 'statute-seo-field-optimizing' : '' ) + ( successField === 'title' ? ' statute-seo-field-success statute-seo-field-flash' : '' ) },
								el( TextControl, {
									label: __( 'SEO Title', 'statute-seo' ),
									value: title,
									onChange: function ( v ) { updateMeta( '_statute_seo_title', v ); },
								} )
							),
							el( 'div', { style: { paddingTop: '24px' } },
								el( OptimizeButton, {
									iconOnly: true,
									label: __( 'Optimize Title', 'statute-seo' ),
									loading: optimizingTitle,
									onClick: function () { optimizeField( 'title', setOptimizingTitle ); },
								} )
							),
						] ),
						el( CharacterCount, { value: title, min: 30, max: 60 } ),
						el( 'div', { className: 'statute-seo-field-with-optimize', style: { display: 'flex', alignItems: 'flex-start', gap: '4px' } }, [
							el( 'div', { style: { flex: 1 }, className: ( optimizingDesc ? 'statute-seo-field-optimizing' : '' ) + ( successField === 'meta_description' ? ' statute-seo-field-success statute-seo-field-flash' : '' ) },
								el( TextareaControl, {
									label: __( 'Meta Description', 'statute-seo' ),
									value: metaDescription,
									onChange: function ( v ) { updateMeta( '_statute_seo_meta_description', v ); },
									rows: 3,
								} )
							),
							el( 'div', { style: { paddingTop: '24px' } },
								el( OptimizeButton, {
									iconOnly: true,
									label: __( 'Optimize Meta Description', 'statute-seo' ),
									loading: optimizingDesc,
									onClick: function () { optimizeField( 'meta_description', setOptimizingDesc ); },
								} )
							),
						] ),
						el( CharacterCount, { value: metaDescription, min: 120, max: 160, warnMax: 180 } ),
					] ) : null,
				] ),
				el( 'div', { className: 'statute-seo-focus-keyword-block' }, [
					el( 'div', { className: 'statute-seo-focus-label' },
						el( 'span', null, __( 'Focus Keyword', 'statute-seo' ) ),
						el( 'span', { className: 'dashicons dashicons-editor-help', className: 'statute-seo-criterion-icon--info', style: { marginLeft: '4px', fontSize: '16px', cursor: 'help' }, title: __( 'Comma-separated, max 5', 'statute-seo' ) } )
					),
					el( TextControl, {
						value: focusKeywordsStr,
						onChange: function ( v ) {
							var arr = v ? v.split( ',' ).map( function ( s ) { return s.trim(); } ).filter( Boolean ).slice( 0, 5 ) : [];
							updateMeta( '_statute_seo_focus_keywords', arr );
						},
						placeholder: __( 'Example: Rank Math SEO', 'statute-seo' ),
						className: 'statute-seo-focus-input',
					} ),
					el( 'div', { className: 'statute-seo-pillar-wrap' },
						el( CheckboxControl, {
							label: __( 'This post is Pillar Content', 'statute-seo' ),
							checked: pillarContent,
							onChange: function ( v ) { updateMeta( '_statute_seo_pillar_content', v ); },
						} )
					),
				] ),
				el( 'div', { 'aria-live': 'polite' },
				optimizeNotice ? el( Notice, {
					status: optimizeNotice.status,
					isDismissible: true,
					onRemove: function () { setOptimizeNotice( null ); },
					className: 'statute-seo-optimize-notice',
				}, optimizeNotice.message ) : null
			),
				el(
					PanelBody,
					{ title: __( 'SEO Score', 'statute-seo' ), initialOpen: true },
					[
						scoreData.loading
							? el( 'div', { className: 'statute-seo-score-loading' }, el( Spinner ) )
							: el( 'div', { className: 'statute-seo-score-row' },
								( function () {
									var s = scoreData.score || 0;
									var circumference = 2 * Math.PI * 22;
									var filled = ( s / 100 ) * circumference;
									var scoreClass = getScoreClass( s );
									return el( 'div', { className: 'statute-seo-score-circle', 'aria-label': __( 'SEO score:', 'statute-seo' ) + ' ' + s + ' ' + __( 'out of 100', 'statute-seo' ) },
										el( 'svg', { viewBox: '0 0 56 56' },
											el( 'circle', { className: 'statute-seo-score-circle-bg', cx: '28', cy: '28', r: '22' } ),
											el( 'circle', { className: 'statute-seo-score-circle-fill ' + scoreClass, cx: '28', cy: '28', r: '22', style: { strokeDasharray: filled + ' ' + circumference } } )
										),
										el( 'span', { className: 'statute-seo-score-circle-text ' + scoreClass }, s )
									);
								} )(),
								el( 'div', { className: 'statute-seo-score-actions' },
									el( Button, {
										type: 'button',
										variant: 'secondary',
										isSmall: true,
										onClick: runAudit,
										disabled: scoreData.loading,
									}, __( 'Run audit', 'statute-seo' ) ),
									scoreData.lastUpdated ? el( 'span', { className: 'statute-seo-last-audit' }, ' ' + scoreData.lastUpdated ) : null
								)
							),
						el( 'div', { className: 'statute-seo-optimize-content-wrap', style: { marginTop: '12px' } },
							el( OptimizeButton, {
								label: __( 'Optimize Content', 'statute-seo' ),
								loading: optimizingContent,
								onClick: optimizeContent,
								disabled: optimizingContent,
							} )
						),
					]
				),
				el( CollapsibleAuditSection, {
					title: __( 'Basic SEO', 'statute-seo' ),
					errorCount: getSectionErrorCount( getCriteriaWithDefaults( 'basic_seo', basicSeo ) ),
					defaultOpen: true,
				}, renderCriteriaList( getCriteriaWithDefaults( 'basic_seo', basicSeo ) ) ),
				el( CollapsibleAuditSection, {
					title: __( 'Additional', 'statute-seo' ),
					errorCount: getSectionErrorCount( getCriteriaWithDefaults( 'additional', additional ) ),
					defaultOpen: false,
				}, renderCriteriaList( getCriteriaWithDefaults( 'additional', additional ) ) ),
				el( CollapsibleAuditSection, {
					title: __( 'Title Readability', 'statute-seo' ),
					errorCount: getSectionErrorCount( getCriteriaWithDefaults( 'title_readability', titleReadability ) ),
					defaultOpen: false,
				}, renderCriteriaList( getCriteriaWithDefaults( 'title_readability', titleReadability ) ) ),
				el( CollapsibleAuditSection, {
					title: __( 'Content Readability', 'statute-seo' ),
					errorCount: getSectionErrorCount( getCriteriaWithDefaults( 'content_readability', contentReadability ) ),
					defaultOpen: false,
				}, renderCriteriaList( getCriteriaWithDefaults( 'content_readability', contentReadability ) ) ),
			] );
		}

		return el(
			'div',
			{ className: 'statute-seo-sidebar-panel' },
			el( TabPanel, {
				className: 'statute-seo-tab-panel',
				tabs: SIDEBAR_TABS,
			}, function ( tab ) {
				if ( tab.name === 'general' ) {
					return renderGeneralTab();
				}
				if ( tab.name === 'social' ) {
					return el( SocialPreviewTab, {
						meta: meta,
						updateMeta: updateMeta,
						postTitle: postTitle,
						metaDescription: metaDescription,
						seoTitle: title,
					} );
				}
				if ( tab.name === 'advanced' ) {
					return el( AdvancedTab, {
						meta: meta,
						updateMeta: updateMeta,
						snippetUrl: snippetUrl,
					} );
				}
				if ( tab.name === 'schema' ) {
					return el( SchemaTab, {
						meta: meta,
						updateMeta: updateMeta,
						postTitle: displayTitle,
						metaDescription: metaDescription,
						snippetUrl: snippetUrl,
					} );
				}
				return null;
			} )
		);
	}

	function StatuteSeoPlugin() {
		return [
			el( HeaderScoreBadge ),
			el(
				PluginSidebar,
				{
					name: 'statute-seo-panel',
					title: __( 'Statute SEO', 'statute-seo' ),
					icon: 'chart-line',
				},
				el( StatuteSeoSidebarContent )
			),
		];
	}

	registerPlugin( 'statute-seo-panel', { render: StatuteSeoPlugin } );
} )();
