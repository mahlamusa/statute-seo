/**
 * SEO Maestro - Content Writer Modal component.
 *
 * AI-powered content generation modal for Gutenberg.
 */
import { useState, useEffect, useCallback, useRef, useMemo } from '@wordpress/element';
import {
	Modal,
	Button,
	TextareaControl,
	TextControl,
	RangeControl,
	SelectControl,
	Spinner,
} from '@wordpress/components';
import { useSelect, useDispatch } from '@wordpress/data';
import { createBlock } from '@wordpress/blocks';
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import {
	MODEL_OPTIONS,
	TONE_OPTIONS,
	CONTENT_TYPE_OPTIONS,
	LANGUAGE_OPTIONS,
	getDefaultLanguage,
	getDefaultModel,
	getTemperatureLabel,
	REST_BASE,
} from '../../constants/options';
import { renderMarkdown, contentToBlocks } from '../../utils/markdown';

/**
 * ContentWriterModal component.
 *
 * @param {Object}   props                   - Component props
 * @param {boolean}  props.isOpen            - Whether modal is open
 * @param {Function} props.onClose           - Close callback
 * @param {string}   [props.targetBlockClientId] - Block client ID to replace
 */
function ContentWriterModal( { isOpen, onClose, targetBlockClientId = null } ) {
	// Get post title
	const postTitle = useSelect( ( select ) => {
		const editor = select( 'core/editor' );
		if ( ! editor?.getEditedPostAttribute ) {
			return '';
		}
		return editor.getEditedPostAttribute( 'title' ) || '';
	}, [] );

	// Block editor actions
	const { insertBlocks, replaceBlock } = useDispatch( 'core/block-editor' );

	// Default prompt based on post title
	const defaultPrompt = postTitle
		? `${ __( 'Write content about:', 'seo-maestro' ) } ${ postTitle }`
		: '';

	// State
	const [ prompt, setPrompt ] = useState( defaultPrompt );
	const [ model, setModel ] = useState( getDefaultModel );
	const [ temperature, setTemperature ] = useState( 0.7 );
	const [ maxTokens, setMaxTokens ] = useState( 2000 );
	const [ topP, setTopP ] = useState( 1.0 );
	const [ freqPenalty, setFreqPenalty ] = useState( 0 );
	const [ presPenalty, setPresPenalty ] = useState( 0 );
	const [ tone, setTone ] = useState( 'professional' );
	const [ contentType, setContentType ] = useState( 'blog_post' );
	const [ language, setLanguage ] = useState( getDefaultLanguage );
	const [ generatedContent, setGeneratedContent ] = useState( '' );
	const [ isLoading, setIsLoading ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ tokensUsed, setTokensUsed ] = useState( null );
	const [ copied, setCopied ] = useState( false );
	const [ isAdvancedOpen, setIsAdvancedOpen ] = useState( false );

	const promptRef = useRef( null );

	// Focus prompt on open
	useEffect( () => {
		if ( isOpen && promptRef.current ) {
			setTimeout( () => {
				promptRef.current?.focus();
			}, 100 );
		}
	}, [ isOpen ] );

	// Reset prompt when modal opens
	useEffect( () => {
		if ( isOpen && ! generatedContent ) {
			setPrompt(
				postTitle
					? `${ __( 'Write content about:', 'seo-maestro' ) } ${ postTitle }`
					: ''
			);
		}
	}, [ isOpen, postTitle, generatedContent ] );

	// Generate content
	const handleGenerate = useCallback( async () => {
		// Prevent concurrent generation
		if ( isLoading ) {
			return;
		}

		// Validate prompt
		const trimmedPrompt = prompt.trim();
		if ( ! trimmedPrompt ) {
			setError( __( 'Please enter a prompt.', 'seo-maestro' ) );
			return;
		}

		// Validate prompt length (max 10,000 characters)
		if ( trimmedPrompt.length > 10000 ) {
			setError( __( 'Prompt is too long. Please keep it under 10,000 characters.', 'seo-maestro' ) );
			return;
		}

		setIsLoading( true );
		setError( '' );
		setGeneratedContent( '' );
		setTokensUsed( null );

		try {
			const res = await apiFetch( {
				path: `${ REST_BASE }/ai/generate-content`,
				method: 'POST',
				data: {
					prompt: trimmedPrompt,
					model,
					temperature,
					max_tokens: maxTokens,
					top_p: topP,
					frequency_penalty: freqPenalty,
					presence_penalty: presPenalty,
					tone,
					content_type: contentType,
					language,
					context: postTitle,
				},
				// Add timeout for long-running requests
				signal: AbortSignal.timeout?.( 60000 ), // 60 second timeout
			} );

			if ( res.content ) {
				// Validate content length
				if ( res.content.length > 100000 ) {
					setError( __( 'Generated content is too large. Please try a shorter prompt.', 'seo-maestro' ) );
				} else {
					setGeneratedContent( res.content );
					setTokensUsed( res.tokens_used || null );
				}
			} else if ( res.message ) {
				setError( res.message );
			} else {
				setError( __( 'No content was generated. Please try again.', 'seo-maestro' ) );
			}
		} catch ( err ) {
			// Handle specific error types
			if ( err.name === 'AbortError' || err.name === 'TimeoutError' ) {
				setError( __( 'Request timed out. Please try again.', 'seo-maestro' ) );
			} else if ( err.code === 'ERR_NETWORK' || err.code === 'NETWORK_ERROR' ) {
				setError( __( 'Network error. Please check your connection.', 'seo-maestro' ) );
			} else {
				setError( err?.message || __( 'An error occurred.', 'seo-maestro' ) );
			}
		} finally {
			setIsLoading( false );
		}
	}, [ prompt, model, temperature, maxTokens, topP, freqPenalty, presPenalty, tone, contentType, language, postTitle, isLoading ] );

	// Insert content as blocks
	const handleInsert = useCallback( () => {
		if ( ! generatedContent ) {
			return;
		}

		const blocks = contentToBlocks( generatedContent );
		if ( blocks.length === 0 ) {
			return;
		}

		if ( targetBlockClientId ) {
			replaceBlock( targetBlockClientId, blocks );
		} else {
			insertBlocks( blocks );
		}
		onClose();
	}, [ generatedContent, targetBlockClientId, insertBlocks, replaceBlock, onClose ] );

	// Copy to clipboard
	const handleCopy = useCallback( () => {
		if ( ! generatedContent ) {
			return;
		}

		if ( navigator.clipboard?.writeText ) {
			navigator.clipboard.writeText( generatedContent ).then( () => {
				setCopied( true );
				setTimeout( () => setCopied( false ), 2000 );
			} );
		}
	}, [ generatedContent ] );

	if ( ! isOpen ) {
		return null;
	}

	// Rendered markdown HTML
	const previewHtml = useMemo( () => {
		return renderMarkdown( generatedContent );
	}, [ generatedContent ] );

	return (
		<Modal
			title={ __( 'Write with AI', 'seo-maestro' ) }
			onRequestClose={ onClose }
			className="seo-maestro-cw-modal"
			shouldCloseOnClickOutside={ false }
		>
			{/* Prompt Section */}
			<TextareaControl
				label={ __( 'What would you like to write?', 'seo-maestro' ) }
				value={ prompt }
				onChange={ setPrompt }
				rows={ 4 }
				placeholder={ __( 'Describe what you want to write...', 'seo-maestro' ) }
				ref={ promptRef }
			/>

			{/* Main Parameters */}
			<div className="seo-maestro-cw-params-row">
				<SelectControl
					label={ __( 'Tone', 'seo-maestro' ) }
					value={ tone }
					options={ TONE_OPTIONS }
					onChange={ setTone }
				/>
				<SelectControl
					label={ __( 'Content Type', 'seo-maestro' ) }
					value={ contentType }
					options={ CONTENT_TYPE_OPTIONS }
					onChange={ setContentType }
				/>
				<SelectControl
					label={ __( 'Language', 'seo-maestro' ) }
					value={ language }
					options={ LANGUAGE_OPTIONS }
					onChange={ setLanguage }
				/>
			</div>

			{/* Advanced Toggle */}
			<Button
				variant="tertiary"
				onClick={ () => setIsAdvancedOpen( ! isAdvancedOpen ) }
				aria-expanded={ isAdvancedOpen }
			>
				<span className="dashicons dashicons-admin-generic" style={ { marginRight: '4px' } } />
				{ isAdvancedOpen
					? __( 'Hide Advanced Settings', 'seo-maestro' )
					: __( 'Show Advanced Settings', 'seo-maestro' ) }
			</Button>

			{/* Advanced Parameters */}
			{ isAdvancedOpen && (
				<div className="seo-maestro-cw-params-advanced">
					<div className="seo-maestro-cw-params-row">
						<SelectControl
							label={ __( 'Model', 'seo-maestro' ) }
							value={ model }
							options={ MODEL_OPTIONS }
							onChange={ setModel }
						/>
						<TextControl
							label={ __( 'Max Tokens', 'seo-maestro' ) }
							type="number"
							value={ String( maxTokens ) }
							onChange={ ( v ) => {
								const num = parseInt( v, 10 );
								if ( ! isNaN( num ) ) {
									setMaxTokens( Math.min( 4000, Math.max( 100, num ) ) );
								}
							} }
							min={ 100 }
							max={ 4000 }
						/>
					</div>
					<RangeControl
						label={ `${ __( 'Temperature', 'seo-maestro' ) } (${ getTemperatureLabel( temperature ) })` }
						value={ temperature }
						onChange={ setTemperature }
						min={ 0 }
						max={ 2 }
						step={ 0.1 }
					/>
				</div>
			) }

			{/* Error Display */}
			{ error && (
				<div className="seo-maestro-cw-error" role="alert">
					<span className="dashicons dashicons-warning" />
					<span>{ error }</span>
				</div>
			) }

			{/* Preview */}
			{ generatedContent && (
				<div className="seo-maestro-cw-preview-section">
					<div className="seo-maestro-cw-preview-header">
						<h3>{ __( 'Generated Content', 'seo-maestro' ) }</h3>
						{ tokensUsed && (
							<span className="seo-maestro-cw-tokens-badge">
								{ `${ __( 'Tokens used:', 'seo-maestro' ) } ${ tokensUsed }` }
							</span>
						) }
					</div>
					<div
						className="seo-maestro-cw-preview-content"
						dangerouslySetInnerHTML={ { __html: previewHtml } }
					/>
				</div>
			) }

			{/* Actions */}
			<div className="seo-maestro-cw-actions">
				<Button
					variant="primary"
					onClick={ handleGenerate }
					disabled={ isLoading || ! prompt.trim() }
				>
					{ isLoading ? (
						<>
							<Spinner />
							{ __( 'Generating...', 'seo-maestro' ) }
						</>
					) : (
						<>
							<span className="dashicons dashicons-admin-customizer" style={ { marginRight: '4px' } } />
							{ generatedContent
								? __( 'Regenerate', 'seo-maestro' )
								: __( 'Generate', 'seo-maestro' ) }
						</>
					) }
				</Button>

				{ generatedContent && (
					<>
						<Button
							variant="secondary"
							onClick={ handleInsert }
						>
							<span className="dashicons dashicons-editor-paste-text" style={ { marginRight: '4px' } } />
							{ targetBlockClientId
								? __( 'Replace Block', 'seo-maestro' )
								: __( 'Insert into Editor', 'seo-maestro' ) }
						</Button>
						<Button
							variant="tertiary"
							onClick={ handleCopy }
						>
							{ copied ? __( 'Copied!', 'seo-maestro' ) : __( 'Copy', 'seo-maestro' ) }
						</Button>
					</>
				) }
			</div>
		</Modal>
	);
}

export default ContentWriterModal;
