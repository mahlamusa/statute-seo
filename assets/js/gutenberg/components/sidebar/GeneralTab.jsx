/**
 * SEO Maestro - General Tab component.
 *
 * Main SEO settings tab with title, description, keywords, and audit criteria.
 */
import { useState, useCallback } from '@wordpress/element';
import {
	PanelBody,
	TextControl,
	TextareaControl,
	Button,
	Notice,
	Spinner,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { useSeoMeta, useSeoScore, useOptimizeField } from '../../hooks';
import { getCriteriaWithDefaults } from '../../constants/criteria';
import { getSectionErrorCount, getScoreClass } from '../../utils/score';
import SerpSnippetPreview from '../common/SerpSnippetPreview';
import CharacterCount from '../common/CharacterCount';
import OptimizeButton from '../common/OptimizeButton';
import CollapsibleAuditSection from '../score/CollapsibleAuditSection';

/**
 * GeneralTab component.
 *
 * @param {Object} props - Component props
 */
function GeneralTab( {
	postId,
	postTitle,
	postSlug,
	meta,
	updateMeta,
	getMeta,
	score,
	criteria,
	scoreLoading,
	runAudit,
	optimizeField,
	optimizing,
	successField,
	notice,
	clearNotice,
	homeUrl,
	siteName,
} ) {
	// Field values
	const title = getMeta( '_seo_maestro_title', '' );
	const metaDescription = getMeta( '_seo_maestro_meta_description', '' );
	const focusKeywords = getMeta( '_seo_maestro_focus_keywords', '' );
	const keywordsStr = Array.isArray( focusKeywords )
		? focusKeywords.join( ', ' )
		: focusKeywords || '';

	// Display values
	const displayTitle = title || postTitle;
	const snippetUrl = homeUrl && postSlug
		? `${ homeUrl.replace( /\/?$/, '/' ) }${ postSlug }/`
		: '';

	// Handlers
	const handleTitleChange = useCallback(
		( value ) => updateMeta( '_seo_maestro_title', value ),
		[ updateMeta ]
	);

	const handleDescriptionChange = useCallback(
		( value ) => updateMeta( '_seo_maestro_meta_description', value ),
		[ updateMeta ]
	);

	const handleKeywordsChange = useCallback(
		( value ) => updateMeta( '_seo_maestro_focus_keywords', value ),
		[ updateMeta ]
	);

	// Get criteria sections
	const basicSeo = getCriteriaWithDefaults( 'basic_seo', criteria?.basic_seo );
	const additional = getCriteriaWithDefaults( 'additional', criteria?.additional );
	const titleReadability = getCriteriaWithDefaults( 'title_readability', criteria?.title_readability );
	const contentReadability = getCriteriaWithDefaults( 'content_readability', criteria?.content_readability );

	return (
		<div className="seo-maestro-general-tab">
			{/* SERP Preview */}
			<SerpSnippetPreview
				displayTitle={ displayTitle }
				metaDescription={ metaDescription }
				snippetUrl={ snippetUrl }
				siteName={ siteName }
			/>

			{/* SEO Title */}
			<div className="seo-maestro-field-row">
				<TextControl
					label={ __( 'SEO Title', 'seo-maestro' ) }
					value={ title }
					onChange={ handleTitleChange }
					placeholder={ postTitle || __( 'Enter SEO title...', 'seo-maestro' ) }
					help={ __( 'Title displayed in search results.', 'seo-maestro' ) }
				/>
				<div className="seo-maestro-field-row__actions">
					<CharacterCount value={ title } max={ 60 } />
					<OptimizeButton
						iconOnly
						label={ __( 'Optimize Title', 'seo-maestro' ) }
						onClick={ () => optimizeField( 'title' ) }
						loading={ optimizing.title }
						success={ successField === 'title' }
					/>
				</div>
			</div>

			{/* Meta Description */}
			<div className="seo-maestro-field-row">
				<TextareaControl
					label={ __( 'Meta Description', 'seo-maestro' ) }
					value={ metaDescription }
					onChange={ handleDescriptionChange }
					placeholder={ __( 'Enter meta description...', 'seo-maestro' ) }
					help={ __( 'Description displayed in search results.', 'seo-maestro' ) }
					rows={ 3 }
				/>
				<div className="seo-maestro-field-row__actions">
					<CharacterCount value={ metaDescription } max={ 160 } />
					<OptimizeButton
						iconOnly
						label={ __( 'Optimize Description', 'seo-maestro' ) }
						onClick={ () => optimizeField( 'meta_description' ) }
						loading={ optimizing.meta_description }
						success={ successField === 'meta_description' }
					/>
				</div>
			</div>

			{/* Focus Keywords */}
			<div className="seo-maestro-field-row">
				<TextControl
					label={ __( 'Focus Keywords', 'seo-maestro' ) }
					value={ keywordsStr }
					onChange={ handleKeywordsChange }
					placeholder={ __( 'keyword1, keyword2, keyword3', 'seo-maestro' ) }
					help={ __( 'Separate multiple keywords with commas.', 'seo-maestro' ) }
				/>
				<div className="seo-maestro-field-row__actions">
					<OptimizeButton
						iconOnly
						label={ __( 'Suggest Keywords', 'seo-maestro' ) }
						onClick={ () => optimizeField( 'focus_keywords' ) }
						loading={ optimizing.focus_keywords }
						success={ successField === 'focus_keywords' }
					/>
				</div>
			</div>

			{/* Optimize Notice */}
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ clearNotice }
					isDismissible
				>
					{ notice.message }
				</Notice>
			) }

			{/* Score Section */}
			<div className="seo-maestro-score-section">
				<div className="seo-maestro-score-header">
					<span className="seo-maestro-score-label">
						{ __( 'SEO Score', 'seo-maestro' ) }
					</span>
					{ scoreLoading ? (
						<Spinner />
					) : (
						<span className={ `seo-maestro-score-badge ${ getScoreClass( score ) }` }>
							{ score }/100
						</span>
					) }
				</div>
				<Button
					variant="secondary"
					onClick={ runAudit }
					disabled={ scoreLoading }
					isSmall
				>
					{ __( 'Run Audit', 'seo-maestro' ) }
				</Button>
			</div>

			{/* Audit Criteria Sections */}
			<CollapsibleAuditSection
				title={ __( 'Basic SEO', 'seo-maestro' ) }
				errorCount={ getSectionErrorCount( basicSeo ) }
				defaultOpen={ true }
			>
				{ renderCriteriaList( basicSeo ) }
			</CollapsibleAuditSection>

			<CollapsibleAuditSection
				title={ __( 'Additional', 'seo-maestro' ) }
				errorCount={ getSectionErrorCount( additional ) }
			>
				{ renderCriteriaList( additional ) }
			</CollapsibleAuditSection>

			<CollapsibleAuditSection
				title={ __( 'Title Readability', 'seo-maestro' ) }
				errorCount={ getSectionErrorCount( titleReadability ) }
			>
				{ renderCriteriaList( titleReadability ) }
			</CollapsibleAuditSection>

			<CollapsibleAuditSection
				title={ __( 'Content Readability', 'seo-maestro' ) }
				errorCount={ getSectionErrorCount( contentReadability ) }
			>
				{ renderCriteriaList( contentReadability ) }
			</CollapsibleAuditSection>
		</div>
	);
}

/**
 * Render criteria list.
 *
 * @param {Array} criteria - Criteria array
 * @return {JSX.Element[]} Rendered criteria
 */
function renderCriteriaList( criteria ) {
	if ( ! criteria || criteria.length === 0 ) {
		return null;
	}

	return criteria.map( ( c, i ) => (
		<div key={ c.id || i } className="seo-maestro-criterion-row">
			{ renderCriterionIcon( c.status ) }
			<span className="seo-maestro-criterion-message">
				{ c.message || c.label }
			</span>
		</div>
	) );
}

/**
 * Render criterion status icon.
 *
 * @param {string} status - Criterion status
 * @return {JSX.Element} Icon element
 */
function renderCriterionIcon( status ) {
	let className = 'seo-maestro-criterion-icon dashicons ';
	let colorClass = '';

	switch ( status ) {
		case 'pass':
			className += 'dashicons-yes-alt';
			colorClass = 'seo-maestro-criterion-icon--pass';
			break;
		case 'warning':
			className += 'dashicons-info';
			colorClass = 'seo-maestro-criterion-icon--warning';
			break;
		case 'info':
			className += 'dashicons-info';
			colorClass = 'seo-maestro-criterion-icon--info';
			break;
		default:
			className += 'dashicons-no-alt';
			colorClass = 'seo-maestro-criterion-icon--fail';
	}

	return <span className={ `${ className } ${ colorClass }` } />;
}

export default GeneralTab;
