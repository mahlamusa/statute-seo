/**
 * Statute SEO AI Content Writer Modal for Block Editor.
 * Uses: wp.element, wp.components, wp.data, wp.blocks, wp.hooks, wp.i18n.
 */
( function () {
	'use strict';

	if ( ! window.wp || ! window.wp.element || ! window.wp.data || ! window.wp.components ) {
		return;
	}

	var el = window.wp.element.createElement;
	var useState = window.wp.element.useState;
	var useEffect = window.wp.element.useEffect;
	var useCallback = window.wp.element.useCallback;
	var useRef = window.wp.element.useRef;
	var Fragment = window.wp.element.Fragment;
	var createHigherOrderComponent = window.wp.compose && window.wp.compose.createHigherOrderComponent;
	var addFilter = window.wp.hooks && window.wp.hooks.addFilter;
	var useSelect = window.wp.data.useSelect;
	var useDispatch = window.wp.data.useDispatch;
	var createBlock = window.wp.blocks && window.wp.blocks.createBlock;
	var Modal = window.wp.components.Modal;
	var Button = window.wp.components.Button;
	var TextareaControl = window.wp.components.TextareaControl;
	var TextControl = window.wp.components.TextControl;
	var RangeControl = window.wp.components.RangeControl;
	var SelectControl = window.wp.components.SelectControl;
	var Spinner = window.wp.components.Spinner;
	var ToolbarGroup = window.wp.blockEditor && window.wp.blockEditor.BlockControls
		? null : null;
	var BlockControls = window.wp.blockEditor && window.wp.blockEditor.BlockControls;
	var ToolbarButton = window.wp.components.ToolbarButton;
	var __ = window.wp.i18n.__;
	var apiFetch = window.wp.apiFetch;
	if ( ! apiFetch && window.wpApiSettings ) {
		apiFetch = function ( opts ) {
			var url = window.wpApiSettings.root + opts.path;
			var fetchOpts = {
				credentials: 'include',
				headers: {
					'X-WP-Nonce': window.wpApiSettings.nonce,
					'Content-Type': 'application/json',
				},
				method: opts.method || 'GET',
			};
			if ( opts.data ) {
				fetchOpts.body = JSON.stringify( opts.data );
			}
			return window.fetch( url, fetchOpts ).then( function ( r ) { return r.json(); } );
		};
	}

	var REST_BASE = 'statute-seo/v1';

	var MODEL_OPTIONS = [
		{ label: 'GPT-4o', value: 'gpt-4o' },
		{ label: 'GPT-4o Mini', value: 'gpt-4o-mini' },
		{ label: 'GPT-4 Turbo', value: 'gpt-4-turbo' },
		{ label: 'GPT-3.5 Turbo', value: 'gpt-3.5-turbo' },
	];

	var TONE_OPTIONS = [
		{ label: __( 'Professional', 'statute-seo' ), value: 'professional' },
		{ label: __( 'Casual', 'statute-seo' ), value: 'casual' },
		{ label: __( 'Friendly', 'statute-seo' ), value: 'friendly' },
		{ label: __( 'Formal', 'statute-seo' ), value: 'formal' },
		{ label: __( 'Persuasive', 'statute-seo' ), value: 'persuasive' },
		{ label: __( 'Informative', 'statute-seo' ), value: 'informative' },
		{ label: __( 'Humorous', 'statute-seo' ), value: 'humorous' },
		{ label: __( 'Academic', 'statute-seo' ), value: 'academic' },
	];

	var CONTENT_TYPE_OPTIONS = [
		{ label: __( 'Blog Post', 'statute-seo' ), value: 'blog_post' },
		{ label: __( 'Product Description', 'statute-seo' ), value: 'product_description' },
		{ label: __( 'Landing Page', 'statute-seo' ), value: 'landing_page' },
		{ label: __( 'Email', 'statute-seo' ), value: 'email' },
		{ label: __( 'Social Post', 'statute-seo' ), value: 'social_post' },
		{ label: __( 'Technical Documentation', 'statute-seo' ), value: 'technical_documentation' },
		{ label: __( 'How-To Guide', 'statute-seo' ), value: 'how_to_guide' },
		{ label: __( 'Listicle', 'statute-seo' ), value: 'listicle' },
		{ label: __( 'Review', 'statute-seo' ), value: 'review' },
	];

	var LANGUAGE_OPTIONS = [
		{ label: __( 'English', 'statute-seo' ), value: 'en' },
		{ label: __( 'Spanish', 'statute-seo' ), value: 'es' },
		{ label: __( 'French', 'statute-seo' ), value: 'fr' },
		{ label: __( 'German', 'statute-seo' ), value: 'de' },
		{ label: __( 'Italian', 'statute-seo' ), value: 'it' },
		{ label: __( 'Portuguese', 'statute-seo' ), value: 'pt' },
		{ label: __( 'Dutch', 'statute-seo' ), value: 'nl' },
		{ label: __( 'Russian', 'statute-seo' ), value: 'ru' },
		{ label: __( 'Japanese', 'statute-seo' ), value: 'ja' },
		{ label: __( 'Chinese', 'statute-seo' ), value: 'zh' },
		{ label: __( 'Korean', 'statute-seo' ), value: 'ko' },
		{ label: __( 'Arabic', 'statute-seo' ), value: 'ar' },
		{ label: __( 'Hindi', 'statute-seo' ), value: 'hi' },
	];

	function getDefaultLanguage() {
		var locale = ( window.statuteSeoContentWriter && window.statuteSeoContentWriter.locale ) || 'en_US';
		var lang = locale.split( '_' )[ 0 ] || 'en';
		var found = LANGUAGE_OPTIONS.some( function ( opt ) { return opt.value === lang; } );
		return found ? lang : 'en';
	}

	function getDefaultModel() {
		return ( window.statuteSeoContentWriter && window.statuteSeoContentWriter.defaultModel ) || 'gpt-4o';
	}

	function getTemperatureLabel( value ) {
		if ( value <= 0.3 ) return __( 'Precise', 'statute-seo' );
		if ( value <= 0.7 ) return __( 'Balanced', 'statute-seo' );
		if ( value <= 1.3 ) return __( 'Creative', 'statute-seo' );
		return __( 'Very Creative', 'statute-seo' );
	}

	/**
	 * Simple markdown-to-HTML converter for preview.
	 */
	function renderMarkdown( text ) {
		if ( ! text ) return '';
		var html = text
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /^### (.+)$/gm, '<h3>$1</h3>' )
			.replace( /^## (.+)$/gm, '<h2>$1</h2>' )
			.replace( /^# (.+)$/gm, '<h1>$1</h1>' )
			.replace( /\*\*(.+?)\*\*/g, '<strong>$1</strong>' )
			.replace( /\*(.+?)\*/g, '<em>$1</em>' )
			.replace( /^- (.+)$/gm, '<li>$1</li>' )
			.replace( /(<li>.*<\/li>)/gs, '<ul>$1</ul>' )
			.replace( /\n\n/g, '</p><p>' )
			.replace( /\n/g, '<br>' );
		return '<p>' + html + '</p>';
	}

	/**
	 * Convert markdown text to Gutenberg blocks.
	 */
	function contentToBlocks( text ) {
		if ( ! text || ! createBlock ) return [];
		var blocks = [];
		var lines = text.split( /\n\n+/ );
		lines.forEach( function ( line ) {
			line = line.trim();
			if ( ! line ) return;

			var headingMatch = line.match( /^(#{1,6})\s+(.+)$/ );
			if ( headingMatch ) {
				blocks.push( createBlock( 'core/heading', {
					level: headingMatch[ 1 ].length,
					content: headingMatch[ 2 ],
				} ) );
				return;
			}

			var listItems = line.split( '\n' ).filter( function ( l ) {
				return /^[-*]\s/.test( l.trim() );
			} );
			if ( listItems.length > 0 ) {
				var listHtml = '<li>' + listItems.map( function ( item ) {
					return item.replace( /^[-*]\s+/, '' );
				} ).join( '</li><li>' ) + '</li>';
				blocks.push( createBlock( 'core/list', {
					values: listHtml,
				} ) );
				return;
			}

			blocks.push( createBlock( 'core/paragraph', {
				content: line.replace( /\n/g, '<br>' ),
			} ) );
		} );
		return blocks;
	}

	/**
	 * The main Content Writer Modal component.
	 */
	function ContentWriterModal( props ) {
		var isOpen = props.isOpen;
		var onClose = props.onClose;
		var targetBlockClientId = props.targetBlockClientId || null;

		var postTitle = useSelect( function ( select ) {
			var editor = select( 'core/editor' );
			if ( ! editor || ! editor.getEditedPostAttribute ) return '';
			return editor.getEditedPostAttribute( 'title' ) || '';
		}, [] );

		var insertBlocks = useDispatch( 'core/block-editor' ).insertBlocks;
		var replaceBlock = useDispatch( 'core/block-editor' ).replaceBlock;

		var defaultPrompt = postTitle
			? __( 'Write content about: ', 'statute-seo' ) + postTitle
			: '';

		var promptState = useState( defaultPrompt );
		var prompt = promptState[ 0 ];
		var setPrompt = promptState[ 1 ];

		var modelState = useState( getDefaultModel() );
		var model = modelState[ 0 ];
		var setModel = modelState[ 1 ];

		var temperatureState = useState( 0.7 );
		var temperature = temperatureState[ 0 ];
		var setTemperature = temperatureState[ 1 ];

		var maxTokensState = useState( 2000 );
		var maxTokens = maxTokensState[ 0 ];
		var setMaxTokens = maxTokensState[ 1 ];

		var topPState = useState( 1.0 );
		var topP = topPState[ 0 ];
		var setTopP = topPState[ 1 ];

		var freqPenaltyState = useState( 0 );
		var freqPenalty = freqPenaltyState[ 0 ];
		var setFreqPenalty = freqPenaltyState[ 1 ];

		var presPenaltyState = useState( 0 );
		var presPenalty = presPenaltyState[ 0 ];
		var setPresPenalty = presPenaltyState[ 1 ];

		var toneState = useState( 'professional' );
		var tone = toneState[ 0 ];
		var setTone = toneState[ 1 ];

		var contentTypeState = useState( 'blog_post' );
		var contentType = contentTypeState[ 0 ];
		var setContentType = contentTypeState[ 1 ];

		var languageState = useState( getDefaultLanguage() );
		var language = languageState[ 0 ];
		var setLanguage = languageState[ 1 ];

		var contentState = useState( '' );
		var generatedContent = contentState[ 0 ];
		var setGeneratedContent = contentState[ 1 ];

		var loadingState = useState( false );
		var isLoading = loadingState[ 0 ];
		var setIsLoading = loadingState[ 1 ];

		var errorState = useState( '' );
		var error = errorState[ 0 ];
		var setError = errorState[ 1 ];

		var tokensState = useState( null );
		var tokensUsed = tokensState[ 0 ];
		var setTokensUsed = tokensState[ 1 ];

		var copyState = useState( false );
		var copied = copyState[ 0 ];
		var setCopied = copyState[ 1 ];

		var advancedOpenState = useState( false );
		var isAdvancedOpen = advancedOpenState[ 0 ];
		var setIsAdvancedOpen = advancedOpenState[ 1 ];

		var promptRef = useRef( null );

		useEffect( function () {
			if ( isOpen && promptRef.current ) {
				setTimeout( function () {
					if ( promptRef.current ) promptRef.current.focus();
				}, 100 );
			}
		}, [ isOpen ] );

		// Reset prompt to include post title when modal opens.
		useEffect( function () {
			if ( isOpen && ! generatedContent ) {
				var newPrompt = postTitle
					? __( 'Write content about: ', 'statute-seo' ) + postTitle
					: '';
				setPrompt( newPrompt );
			}
		}, [ isOpen, postTitle ] );

		var handleGenerate = useCallback( function () {
			if ( ! prompt.trim() ) {
				setError( __( 'Please enter a prompt.', 'statute-seo' ) );
				return;
			}
			setIsLoading( true );
			setError( '' );
			setGeneratedContent( '' );
			setTokensUsed( null );

			apiFetch( {
				path: REST_BASE + '/ai/generate-content',
				method: 'POST',
				data: {
					prompt: prompt,
					model: model,
					temperature: temperature,
					max_tokens: maxTokens,
					top_p: topP,
					frequency_penalty: freqPenalty,
					presence_penalty: presPenalty,
					tone: tone,
					content_type: contentType,
					language: language,
					context: postTitle,
				},
			} ).then( function ( res ) {
				if ( res.content ) {
					setGeneratedContent( res.content );
					setTokensUsed( res.tokens_used || null );
				} else if ( res.message ) {
					setError( res.message );
				} else if ( res.code ) {
					setError( res.message || __( 'An error occurred.', 'statute-seo' ) );
				} else {
					setError( __( 'No content was generated. Please try again.', 'statute-seo' ) );
				}
				setIsLoading( false );
			} ).catch( function ( err ) {
				var message = ( err && err.message ) || __( 'An error occurred.', 'statute-seo' );
				setError( message );
				setIsLoading( false );
			} );
		}, [ prompt, model, temperature, maxTokens, topP, freqPenalty, presPenalty, tone, contentType, language, postTitle ] );

		var handleInsert = useCallback( function () {
			if ( ! generatedContent ) return;
			var blocks = contentToBlocks( generatedContent );
			if ( blocks.length === 0 ) return;

			if ( targetBlockClientId ) {
				replaceBlock( targetBlockClientId, blocks );
			} else {
				insertBlocks( blocks );
			}
			onClose();
		}, [ generatedContent, targetBlockClientId, insertBlocks, replaceBlock, onClose ] );

		var handleCopy = useCallback( function () {
			if ( ! generatedContent ) return;
			if ( navigator.clipboard && navigator.clipboard.writeText ) {
				navigator.clipboard.writeText( generatedContent ).then( function () {
					setCopied( true );
					setTimeout( function () { setCopied( false ); }, 2000 );
				} );
			}
		}, [ generatedContent ] );

		if ( ! isOpen ) return null;

		var promptSection = el( 'div', { className: 'statute-seo-cw-prompt-section' }, [
			el( TextareaControl, {
				label: __( 'What would you like to write?', 'statute-seo' ),
				value: prompt,
				onChange: setPrompt,
				rows: 4,
				placeholder: __( 'Describe what you want to write...', 'statute-seo' ),
				className: 'statute-seo-cw-prompt-textarea',
				ref: promptRef,
				'aria-label': __( 'Content prompt', 'statute-seo' ),
			} ),
		] );

		var mainParams = el( 'div', { className: 'statute-seo-cw-params-main' }, [
			el( 'div', { className: 'statute-seo-cw-params-row' }, [
				el( SelectControl, {
					label: __( 'Tone', 'statute-seo' ),
					value: tone,
					options: TONE_OPTIONS,
					onChange: setTone,
					className: 'statute-seo-cw-param-field',
				} ),
				el( SelectControl, {
					label: __( 'Content Type', 'statute-seo' ),
					value: contentType,
					options: CONTENT_TYPE_OPTIONS,
					onChange: setContentType,
					className: 'statute-seo-cw-param-field',
				} ),
				el( SelectControl, {
					label: __( 'Language', 'statute-seo' ),
					value: language,
					options: LANGUAGE_OPTIONS,
					onChange: setLanguage,
					className: 'statute-seo-cw-param-field',
				} ),
			] ),
		] );

		var advancedToggle = el( Button, {
			variant: 'tertiary',
			className: 'statute-seo-cw-advanced-toggle',
			onClick: function () { setIsAdvancedOpen( ! isAdvancedOpen ); },
			'aria-expanded': isAdvancedOpen,
		}, [
			el( 'span', { className: 'dashicons dashicons-admin-generic', style: { marginRight: '4px' } } ),
			isAdvancedOpen
				? __( 'Hide Advanced Settings', 'statute-seo' )
				: __( 'Show Advanced Settings', 'statute-seo' ),
		] );

		var advancedParams = isAdvancedOpen ? el( 'div', { className: 'statute-seo-cw-params-advanced' }, [
			el( 'div', { className: 'statute-seo-cw-params-row' }, [
				el( SelectControl, {
					label: __( 'Model', 'statute-seo' ),
					value: model,
					options: MODEL_OPTIONS,
					onChange: setModel,
					className: 'statute-seo-cw-param-field',
				} ),
				el( 'div', { className: 'statute-seo-cw-param-field statute-seo-cw-max-tokens-field' }, [
					el( TextControl, {
						label: __( 'Max Tokens', 'statute-seo' ),
						type: 'number',
						value: String( maxTokens ),
						onChange: function ( v ) {
							var num = parseInt( v, 10 );
							if ( ! isNaN( num ) ) {
								setMaxTokens( Math.min( 4000, Math.max( 100, num ) ) );
							}
						},
						min: 100,
						max: 4000,
					} ),
				] ),
			] ),
			el( RangeControl, {
				label: __( 'Temperature', 'statute-seo' ) + ' (' + getTemperatureLabel( temperature ) + ')',
				value: temperature,
				onChange: setTemperature,
				min: 0,
				max: 2,
				step: 0.1,
				className: 'statute-seo-cw-slider',
				marks: [
					{ value: 0, label: __( 'Precise', 'statute-seo' ) },
					{ value: 2, label: __( 'Creative', 'statute-seo' ) },
				],
				'aria-label': __( 'Temperature', 'statute-seo' ),
				'aria-valuemin': 0,
				'aria-valuemax': 2,
				'aria-valuenow': temperature,
			} ),
			el( RangeControl, {
				label: __( 'Top P', 'statute-seo' ),
				value: topP,
				onChange: setTopP,
				min: 0,
				max: 1,
				step: 0.1,
				className: 'statute-seo-cw-slider',
				'aria-label': __( 'Top P', 'statute-seo' ),
				'aria-valuemin': 0,
				'aria-valuemax': 1,
				'aria-valuenow': topP,
			} ),
			el( RangeControl, {
				label: __( 'Frequency Penalty', 'statute-seo' ),
				value: freqPenalty,
				onChange: setFreqPenalty,
				min: 0,
				max: 2,
				step: 0.1,
				className: 'statute-seo-cw-slider',
				'aria-label': __( 'Frequency Penalty', 'statute-seo' ),
				'aria-valuemin': 0,
				'aria-valuemax': 2,
				'aria-valuenow': freqPenalty,
			} ),
			el( RangeControl, {
				label: __( 'Presence Penalty', 'statute-seo' ),
				value: presPenalty,
				onChange: setPresPenalty,
				min: 0,
				max: 2,
				step: 0.1,
				className: 'statute-seo-cw-slider',
				'aria-label': __( 'Presence Penalty', 'statute-seo' ),
				'aria-valuemin': 0,
				'aria-valuemax': 2,
				'aria-valuenow': presPenalty,
			} ),
		] ) : null;

		var previewSection = null;
		if ( generatedContent ) {
			previewSection = el( 'div', { className: 'statute-seo-cw-preview-section' }, [
				el( 'div', { className: 'statute-seo-cw-preview-header' }, [
					el( 'h3', { className: 'statute-seo-cw-preview-title' }, __( 'Generated Content', 'statute-seo' ) ),
					tokensUsed ? el( 'span', { className: 'statute-seo-cw-tokens-badge' },
						__( 'Tokens used: ', 'statute-seo' ) + tokensUsed
					) : null,
				] ),
				el( 'div', {
					className: 'statute-seo-cw-preview-content',
					dangerouslySetInnerHTML: { __html: renderMarkdown( generatedContent ) },
					role: 'region',
					'aria-label': __( 'Generated content preview', 'statute-seo' ),
					tabIndex: 0,
				} ),
			] );
		}

		var errorNotice = error ? el( 'div', {
			className: 'statute-seo-cw-error',
			role: 'alert',
		}, [
			el( 'span', { className: 'dashicons dashicons-warning' } ),
			el( 'span', null, error ),
		] ) : null;

		var generateButtonLabel = generatedContent
			? __( 'Regenerate', 'statute-seo' )
			: __( 'Generate', 'statute-seo' );

		var actions = el( 'div', { className: 'statute-seo-cw-actions' }, [
			el( Button, {
				variant: 'primary',
				onClick: handleGenerate,
				disabled: isLoading || ! prompt.trim(),
				className: 'statute-seo-cw-generate-btn',
				'aria-busy': isLoading,
			}, isLoading
				? el( Fragment, null, [ el( Spinner ), __( 'Generating...', 'statute-seo' ) ] )
				: el( Fragment, null, [
					el( 'span', { className: 'dashicons dashicons-admin-customizer', style: { marginRight: '4px' } } ),
					generateButtonLabel,
				] )
			),
			generatedContent ? el( Fragment, null, [
				el( Button, {
					variant: 'secondary',
					onClick: handleInsert,
					className: 'statute-seo-cw-insert-btn',
				}, [
					el( 'span', { className: 'dashicons dashicons-editor-paste-text', style: { marginRight: '4px' } } ),
					targetBlockClientId
						? __( 'Replace Block', 'statute-seo' )
						: __( 'Insert into Editor', 'statute-seo' ),
				] ),
				el( Button, {
					variant: 'tertiary',
					onClick: handleCopy,
					className: 'statute-seo-cw-copy-btn',
				}, copied
					? __( 'Copied!', 'statute-seo' )
					: __( 'Copy', 'statute-seo' )
				),
			] ) : null,
		] );

		return el( Modal, {
			title: __( 'Write with AI', 'statute-seo' ),
			onRequestClose: onClose,
			className: 'statute-seo-cw-modal',
			shouldCloseOnClickOutside: false,
			'aria-label': __( 'AI Content Writer', 'statute-seo' ),
		}, [
			promptSection,
			mainParams,
			advancedToggle,
			advancedParams,
			errorNotice,
			previewSection,
			actions,
		] );
	}

	/**
	 * "Write with AI" button for the Statute SEO sidebar.
	 */
	function SidebarWriteButton() {
		var modalState = useState( false );
		var isModalOpen = modalState[ 0 ];
		var setIsModalOpen = modalState[ 1 ];

		var postType = useSelect( function ( select ) {
			var editor = select( 'core/editor' );
			if ( editor && editor.getCurrentPostType ) return editor.getCurrentPostType();
			return null;
		}, [] );

		var postTypes = ( window.statuteSeoEditor && window.statuteSeoEditor.postTypes ) || [ 'post', 'page' ];
		if ( ! postType || ( postTypes.length > 0 && postTypes.indexOf( postType ) === -1 ) ) {
			return null;
		}

		return el( Fragment, null, [
			el( 'div', { className: 'statute-seo-cw-sidebar-btn-wrap' },
				el( Button, {
					variant: 'secondary',
					className: 'statute-seo-cw-sidebar-btn',
					onClick: function () { setIsModalOpen( true ); },
				}, [
					el( 'span', { className: 'dashicons dashicons-edit-large', style: { marginRight: '6px' } } ),
					__( 'Write with AI', 'statute-seo' ),
				] )
			),
			el( ContentWriterModal, {
				isOpen: isModalOpen,
				onClose: function () { setIsModalOpen( false ); },
			} ),
		] );
	}

	// Expose the sidebar button for use in editor-seo-panel.js.
	window.StatuteSeoContentWriter = {
		SidebarWriteButton: SidebarWriteButton,
		ContentWriterModal: ContentWriterModal,
	};

	/**
	 * Block toolbar "Write with AI" button for Paragraph, Heading, and List blocks.
	 * Registered via editor.BlockEdit filter.
	 */
	if ( addFilter && BlockControls ) {
		var SUPPORTED_BLOCKS = [ 'core/paragraph', 'core/heading', 'core/list' ];

		var withContentWriterButton = createHigherOrderComponent
			? createHigherOrderComponent( function ( BlockEdit ) {
				return function ( props ) {
					if ( SUPPORTED_BLOCKS.indexOf( props.name ) === -1 ) {
						return el( BlockEdit, props );
					}

					var modalState = useState( false );
					var isModalOpen = modalState[ 0 ];
					var setIsModalOpen = modalState[ 1 ];

					return el( Fragment, null, [
						el( BlockControls, { group: 'other' },
							el( ToolbarButton, {
								icon: 'edit-large',
								label: __( 'Write with AI', 'statute-seo' ),
								onClick: function () { setIsModalOpen( true ); },
							} )
						),
						el( BlockEdit, props ),
						el( ContentWriterModal, {
							isOpen: isModalOpen,
							onClose: function () { setIsModalOpen( false ); },
							targetBlockClientId: props.clientId,
						} ),
					] );
				};
			}, 'withContentWriterButton' )
			: null;

		if ( withContentWriterButton ) {
			addFilter(
				'editor.BlockEdit',
				'statute-seo/content-writer-block-toolbar',
				withContentWriterButton
			);
		}
	}
} )();
