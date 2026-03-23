/**
 * SEO Maestro Block Editor: dedicated sidebar (Rank Math–style) + SEO score in header.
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

	var REST_BASE = 'seo-maestro/v1';

	function getScoreColor( score ) {
		if ( score >= 70 ) return '#00a32a';
		if ( score >= 40 ) return '#dba617';
		return '#d63638';
	}

	function criterionIcon( status ) {
		var className = 'seo-maestro-criterion-icon ';
		var color = '#757575';
		if ( status === 'pass' ) {
			className += 'dashicons dashicons-yes-alt';
			color = '#00a32a';
		} else if ( status === 'warning' ) {
			className += 'dashicons dashicons-info';
			color = '#dba617';
		} else if ( status === 'info' ) {
			className += 'dashicons dashicons-info';
			color = '#757575';
		} else {
			className += 'dashicons dashicons-no-alt';
			color = '#d63638';
		}
		return el( 'span', { className: className, style: { color: color, fontSize: '18px', width: '20px', height: '20px', display: 'inline-block', marginRight: '6px', verticalAlign: 'middle' } } );
	}

	var DEFAULT_CRITERIA = {
		basic_seo: [
			{ id: 'focus_keyword_in_title', status: 'fail', message: __( 'Add Focus Keyword to the SEO title.', 'seo-maestro' ) },
			{ id: 'focus_keyword_in_meta_description', status: 'fail', message: __( 'Add Focus Keyword to your SEO Meta Description.', 'seo-maestro' ) },
			{ id: 'focus_keyword_in_url', status: 'fail', message: __( 'Use Focus Keyword in the URL.', 'seo-maestro' ) },
			{ id: 'focus_keyword_beginning_content', status: 'fail', message: __( 'Use Focus Keyword at the beginning of your content.', 'seo-maestro' ) },
			{ id: 'focus_keyword_in_content', status: 'fail', message: __( 'Use Focus Keyword in the content.', 'seo-maestro' ) },
			{ id: 'content_min_600_words', status: 'fail', message: __( 'Content should be at least 600 words.', 'seo-maestro' ) },
		],
		additional: [
			{ id: 'focus_keyword_in_subheadings', status: 'fail', message: __( 'Use Focus Keyword in subheading(s) like H2, H3, H4, etc..', 'seo-maestro' ) },
			{ id: 'image_alt_focus_keyword', status: 'fail', message: __( 'Add an image with your Focus Keyword as alt text.', 'seo-maestro' ) },
			{ id: 'keyword_density', status: 'fail', message: __( 'Keyword Density is 0. Aim for around 1% Keyword Density.', 'seo-maestro' ) },
			{ id: 'url_length', status: 'fail', message: __( 'URL length will be checked when you run an audit.', 'seo-maestro' ) },
			{ id: 'external_links', status: 'fail', message: __( 'Link out to external resources.', 'seo-maestro' ) },
			{ id: 'dofollow_external_links', status: 'fail', message: __( 'Add DoFollow links pointing to external resources.', 'seo-maestro' ) },
			{ id: 'internal_links', status: 'fail', message: __( 'Add internal links in your content.', 'seo-maestro' ) },
			{ id: 'focus_keyword_set', status: 'fail', message: __( 'Set a Focus Keyword for this content.', 'seo-maestro' ) },
			{ id: 'content_ai', status: 'info', message: __( 'Use Content AI to optimise.', 'seo-maestro' ) },
		],
		title_readability: [
			{ id: 'focus_keyword_beginning_title', status: 'fail', message: __( 'Use the Focus Keyword near the beginning of SEO title.', 'seo-maestro' ) },
			{ id: 'title_sentiment', status: 'fail', message: __( "Your title doesn't contain a positive or a negative sentiment word.", 'seo-maestro' ) },
			{ id: 'title_power_word', status: 'fail', message: __( "Your title must contain 1 power word(s).", 'seo-maestro' ) },
			{ id: 'title_contains_number', status: 'fail', message: __( "Your SEO title doesn't contain a number.", 'seo-maestro' ) },
		],
		content_readability: [
			{ id: 'table_of_contents', status: 'fail', message: __( "You don't seem to be using a Table of Contents plugin.", 'seo-maestro' ) },
			{ id: 'short_paragraphs', status: 'fail', message: __( 'Content should use short paragraphs.', 'seo-maestro' ) },
			{ id: 'rich_media', status: 'fail', message: __( 'You are not using rich media like images or videos.', 'seo-maestro' ) },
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
				{ key: c.id || i, className: 'seo-maestro-criterion-row' },
				[ criterionIcon( c.status ), el( 'span', { className: 'seo-maestro-criterion-message' }, c.message || c.label ) ]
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
		var errorLabel = errorCount + ' ' + ( errorCount === 1 ? __( 'Error', 'seo-maestro' ) : __( 'Errors', 'seo-maestro' ) );
		return el(
			'div',
			{ className: 'seo-maestro-audit-section' },
			[
				el( 'div', {
					className: 'seo-maestro-audit-section-header',
					role: 'button',
					tabIndex: 0,
					onClick: function () { setOpen( ! isOpen ); },
					onKeyDown: function ( e ) { if ( e.key === 'Enter' || e.key === ' ' ) { e.preventDefault(); setOpen( ! isOpen ); } },
				}, [
					el( 'span', { className: 'seo-maestro-audit-section-title' }, title ),
					el( 'span', { className: 'seo-maestro-audit-section-badge' }, '× ' + errorLabel ),
					el( 'span', { className: 'seo-maestro-audit-section-chevron dashicons dashicons-arrow-down-alt2', style: { transform: isOpen ? 'rotate(180deg)' : 'none' } } ),
				] ),
				isOpen ? el( 'div', { className: 'seo-maestro-audit-section-content' }, children ) : null,
			]
		);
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
		var postTypes = ( window.seoMaestroEditor && window.seoMaestroEditor.postTypes ) || [ 'post', 'page' ];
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
				var existing = root.querySelector( '.seo-maestro-header-score' );
				if ( existing ) {
					existing.textContent = scoreData.loading ? '—' : ( scoreData.score != null ? scoreData.score : 0 ) + '/100';
					if ( ! scoreData.loading ) existing.style.color = getScoreColor( scoreData.score != null ? scoreData.score : 0 );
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
				badge.className = 'seo-maestro-header-score';
				badge.setAttribute( 'aria-label', __( 'SEO Score', 'seo-maestro' ) );
				badge.style.cssText = 'display:inline-flex;align-items:center;margin-left:12px;margin-right:8px;font-size:13px;font-weight:600;';
				if ( scoreData.loading ) {
					badge.textContent = '—';
					badge.style.color = '#757575';
				} else {
					var score = scoreData.score != null ? scoreData.score : 0;
					badge.textContent = score + '/100';
					badge.style.color = getScoreColor( score );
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

	function SeoMaestroSidebarContent() {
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
		var homeUrl = ( window.seoMaestroEditor && window.seoMaestroEditor.homeUrl ) || '';

		var postTypes = ( window.seoMaestroEditor && window.seoMaestroEditor.postTypes ) || [ 'post', 'page' ];
		if ( ! postType ) {
			return el( PanelBody, { title: __( 'SEO Maestro', 'seo-maestro' ) }, el( 'p', null, __( 'No document loaded.', 'seo-maestro' ) ) );
		}
		if ( postTypes.length > 0 && postTypes.indexOf( postType ) === -1 ) {
			return el( PanelBody, { title: __( 'SEO Maestro', 'seo-maestro' ) }, el( 'p', null, __( 'SEO is not enabled for this post type.', 'seo-maestro' ) ) );
		}

		var metaTuple = useEntityProp( 'postType', postType, 'meta' );
		var meta = metaTuple[ 0 ] || {};
		var setMeta = metaTuple[ 1 ];
		var hydratedRef = useRef( false );

		useEffect( function () {
			hydratedRef.current = false;
		}, [ postId ] );

		// Hydrate meta from server when entity has no SEO keys (avoids losing meta on save without editing).
		useEffect( function () {
			if ( ! postId || ! postType || ! setMeta ) return;
			var keys = [ '_seo_maestro_title', '_seo_maestro_meta_description', '_seo_maestro_focus_keywords', '_seo_maestro_h1_tag', '_seo_maestro_geo_target', '_seo_maestro_pillar_content' ];
			var missing = keys.some( function ( k ) { return meta[ k ] === undefined; } );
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
				keys.forEach( function ( k ) {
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

		var title = meta._seo_maestro_title || '';
		var metaDescription = meta._seo_maestro_meta_description || '';
		var focusKeywords = meta._seo_maestro_focus_keywords;
		var focusKeywordsStr = Array.isArray( focusKeywords ) ? focusKeywords.join( ', ' ) : ( focusKeywords || '' );
		var h1Tag = meta._seo_maestro_h1_tag || '';
		var geoTarget = meta._seo_maestro_geo_target || '';
		var pillarContent = meta._seo_maestro_pillar_content === true || meta._seo_maestro_pillar_content === '1';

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
					// Server already queued audit on save (shutdown); just refetch score after delay.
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

		var criteria = scoreData.criteria || {};
		var basicSeo = criteria.basic_seo || [];
		var additional = criteria.additional || [];
		var titleReadability = criteria.title_readability || [];
		var contentReadability = criteria.content_readability || [];

		return el(
			'div',
			{ className: 'seo-maestro-sidebar-panel' },
			[
				el( 'div', { className: 'seo-maestro-preview-block' },
					[
						el( 'div', { className: 'seo-maestro-preview-label' }, __( 'Preview', 'seo-maestro' ) ),
						el( 'div', { className: 'seo-maestro-snippet' },
							[
								snippetUrl ? el( 'div', { className: 'seo-maestro-snippet-url' }, snippetUrl ) : null,
								el( 'div', { className: 'seo-maestro-snippet-title' }, displayTitle || __( '(No title)', 'seo-maestro' ) ),
								el( 'div', { className: 'seo-maestro-snippet-desc' }, metaDescription || __( '(No meta description)', 'seo-maestro' ) ),
							]
						),
						el( Button, {
							variant: 'primary',
							className: 'seo-maestro-edit-snippet',
							onClick: function () {
								setSnippetEditOpen( ! isSnippetEditOpen );
								if ( ! isSnippetEditOpen ) {
									setTimeout( function () {
										var elToFocus = document.querySelector( '.seo-maestro-sidebar-panel .seo-maestro-snippet-edit-fields' );
										if ( elToFocus ) elToFocus.scrollIntoView( { behavior: 'smooth', block: 'start' } );
									}, 50 );
								}
							},
						}, isSnippetEditOpen ? __( 'Close snippet', 'seo-maestro' ) : __( 'Edit Snippet', 'seo-maestro' ) ),
						isSnippetEditOpen ? el( 'div', { className: 'seo-maestro-snippet-edit-fields' }, [
							el( TextControl, {
								label: __( 'SEO Title', 'seo-maestro' ),
								value: title,
								onChange: function ( v ) { updateMeta( '_seo_maestro_title', v ); },
							} ),
							el( TextareaControl, {
								label: __( 'Meta Description', 'seo-maestro' ),
								value: metaDescription,
								onChange: function ( v ) { updateMeta( '_seo_maestro_meta_description', v ); },
								rows: 3,
							} ),
						] ) : null,
					]
				),
				el( 'div', { className: 'seo-maestro-focus-keyword-block' },
					[
						el( 'div', { className: 'seo-maestro-focus-label' },
							el( 'span', null, __( 'Focus Keyword', 'seo-maestro' ) ),
							el( 'span', { className: 'dashicons dashicons-editor-help', style: { marginLeft: '4px', color: '#757575', fontSize: '16px', cursor: 'help' }, title: __( 'Comma-separated, max 5', 'seo-maestro' ) } )
						),
						el( TextControl, {
							value: focusKeywordsStr,
							onChange: function ( v ) {
								var arr = v ? v.split( ',' ).map( function ( s ) { return s.trim(); } ).filter( Boolean ).slice( 0, 5 ) : [];
								updateMeta( '_seo_maestro_focus_keywords', arr );
							},
							placeholder: __( 'Example: Rank Math SEO', 'seo-maestro' ),
							className: 'seo-maestro-focus-input',
						} ),
						el( 'div', { className: 'seo-maestro-pillar-wrap' },
							el( CheckboxControl, {
								label: __( 'This post is Pillar Content', 'seo-maestro' ),
								checked: pillarContent,
								onChange: function ( v ) { updateMeta( '_seo_maestro_pillar_content', v ); },
							} )
						),
					]
				),
				el(
					PanelBody,
					{ title: __( 'SEO Score', 'seo-maestro' ), initialOpen: true },
					[
						scoreData.loading
							? el( 'div', { className: 'seo-maestro-score-loading' }, el( Spinner ) )
							: el( 'div', { className: 'seo-maestro-score-row' },
								el( 'div', {
									className: 'seo-maestro-score-circle',
									style: {
										width: '48px',
										height: '48px',
										borderRadius: '50%',
										backgroundColor: getScoreColor( scoreData.score ),
										color: '#fff',
										display: 'flex',
										alignItems: 'center',
										justifyContent: 'center',
										fontWeight: 'bold',
										fontSize: '16px',
									},
								}, scoreData.score + '/100' ),
								el( 'div', { className: 'seo-maestro-score-actions' },
									el( Button, {
										variant: 'secondary',
										isSmall: true,
										onClick: runAudit,
										disabled: scoreData.loading,
									}, __( 'Run audit', 'seo-maestro' ) ),
									scoreData.lastUpdated ? el( 'span', { className: 'seo-maestro-last-audit' }, ' ' + scoreData.lastUpdated ) : null
								)
							),
					]
				),
				el( CollapsibleAuditSection, {
					title: __( 'Basic SEO', 'seo-maestro' ),
					errorCount: getSectionErrorCount( getCriteriaWithDefaults( 'basic_seo', basicSeo ) ),
					defaultOpen: true,
				}, renderCriteriaList( getCriteriaWithDefaults( 'basic_seo', basicSeo ) ) ),
				el( CollapsibleAuditSection, {
					title: __( 'Additional', 'seo-maestro' ),
					errorCount: getSectionErrorCount( getCriteriaWithDefaults( 'additional', additional ) ),
					defaultOpen: false,
				}, renderCriteriaList( getCriteriaWithDefaults( 'additional', additional ) ) ),
				el( CollapsibleAuditSection, {
					title: __( 'Title Readability', 'seo-maestro' ),
					errorCount: getSectionErrorCount( getCriteriaWithDefaults( 'title_readability', titleReadability ) ),
					defaultOpen: false,
				}, renderCriteriaList( getCriteriaWithDefaults( 'title_readability', titleReadability ) ) ),
				el( CollapsibleAuditSection, {
					title: __( 'Content Readability', 'seo-maestro' ),
					errorCount: getSectionErrorCount( getCriteriaWithDefaults( 'content_readability', contentReadability ) ),
					defaultOpen: false,
				}, renderCriteriaList( getCriteriaWithDefaults( 'content_readability', contentReadability ) ) ),
				el(
					PanelBody,
					{ title: __( 'Advanced', 'seo-maestro' ), initialOpen: false },
					el( 'div', { className: 'seo-maestro-advanced-fields' }, [
						el( TextControl, {
							label: __( 'H1 Tag', 'seo-maestro' ),
							value: h1Tag,
							onChange: function ( v ) { updateMeta( '_seo_maestro_h1_tag', v ); },
						} ),
						el( TextControl, {
							label: __( 'Geo Target', 'seo-maestro' ),
							value: geoTarget,
							onChange: function ( v ) { updateMeta( '_seo_maestro_geo_target', v ); },
						} ),
					] )
				),
			]
		);
	}

	function SeoMaestroPlugin() {
		return [
			el( HeaderScoreBadge ),
			el(
				PluginSidebar,
				{
					name: 'seo-maestro-panel',
					title: __( 'SEO Maestro', 'seo-maestro' ),
					icon: 'chart-line',
				},
				el( SeoMaestroSidebarContent )
			),
		];
	}

	registerPlugin( 'seo-maestro-panel', { render: SeoMaestroPlugin } );
} )();
