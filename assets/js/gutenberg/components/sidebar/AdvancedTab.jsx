/**
 * SEO Maestro - Advanced Tab component.
 *
 * Canonical URL, robots meta, H1 tag, geo target, and pillar content settings.
 */
import { useState, useCallback } from '@wordpress/element';
import {
	TextControl,
	CheckboxControl,
	Notice,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * AdvancedTab component.
 *
 * @param {Object} props - Component props
 */
function AdvancedTab( {
	postId,
	meta,
	updateMeta,
	getMeta,
	isMetaTrue,
	snippetUrl,
} ) {
	// Field values
	const canonicalUrl = getMeta( '_seo_maestro_canonical_url', '' );
	const robotsNoindex = isMetaTrue( '_seo_maestro_robots_noindex' );
	const robotsNofollow = isMetaTrue( '_seo_maestro_robots_nofollow' );
	const h1Tag = getMeta( '_seo_maestro_h1_tag', '' );
	const geoTarget = getMeta( '_seo_maestro_geo_target', '' );
	const pillarContent = isMetaTrue( '_seo_maestro_pillar_content' );

	// Validation state
	const [ canonicalError, setCanonicalError ] = useState( '' );

	/**
	 * Validate canonical URL.
	 *
	 * @param {string} value - URL value
	 */
	const validateCanonicalUrl = useCallback( ( value ) => {
		if ( ! value ) {
			setCanonicalError( '' );
			return;
		}

		try {
			new URL( value );
			setCanonicalError( '' );
		} catch ( e ) {
			setCanonicalError( __( 'Please enter a valid URL.', 'seo-maestro' ) );
		}
	}, [] );

	return (
		<div className="seo-maestro-advanced-tab">
			{/* Canonical URL */}
			<TextControl
				label={ __( 'Canonical URL', 'seo-maestro' ) }
				value={ canonicalUrl }
				onChange={ useCallback(
					( value ) => {
						updateMeta( '_seo_maestro_canonical_url', value );
						validateCanonicalUrl( value );
					},
					[ updateMeta, validateCanonicalUrl ]
				) }
				onBlur={ useCallback(
					() => validateCanonicalUrl( canonicalUrl ),
					[ canonicalUrl, validateCanonicalUrl ]
				) }
				placeholder={ snippetUrl || __( 'Default: post permalink', 'seo-maestro' ) }
				help={ canonicalError || undefined }
				className={ canonicalError ? 'seo-maestro-field-error' : '' }
			/>

			{/* Robots Meta Section */}
			<div className="seo-maestro-robots-section">
				<div className="seo-maestro-robots-heading">
					{ __( 'Robots Meta', 'seo-maestro' ) }
				</div>

				<CheckboxControl
					label={ __( 'noindex - Prevent search engines from indexing this page', 'seo-maestro' ) }
					checked={ robotsNoindex }
					onChange={ useCallback(
						( value ) => updateMeta( '_seo_maestro_robots_noindex', value ),
						[ updateMeta ]
					) }
				/>

				<CheckboxControl
					label={ __( 'nofollow - Prevent search engines from following links on this page', 'seo-maestro' ) }
					checked={ robotsNofollow }
					onChange={ useCallback(
						( value ) => updateMeta( '_seo_maestro_robots_nofollow', value ),
						[ updateMeta ]
					) }
				/>

				{/* Noindex warning */}
				{ robotsNoindex && (
					<Notice
						status="warning"
						isDismissible={ false }
						className="seo-maestro-noindex-warning"
					>
						<span className="dashicons dashicons-warning" />
						<span>
							{ __( 'This page will not appear in search results', 'seo-maestro' ) }
						</span>
					</Notice>
				) }
			</div>

			{/* H1 Tag Override */}
			<TextControl
				label={ __( 'H1 Tag', 'seo-maestro' ) }
				value={ h1Tag }
				onChange={ useCallback(
					( value ) => updateMeta( '_seo_maestro_h1_tag', value ),
					[ updateMeta ]
				) }
				placeholder={ __( 'Override the H1 tag for this page', 'seo-maestro' ) }
				help={ __( 'Leave empty to use the post title.', 'seo-maestro' ) }
			/>

			{/* Geo Target */}
			<TextControl
				label={ __( 'Geo Target', 'seo-maestro' ) }
				value={ geoTarget }
				onChange={ useCallback(
					( value ) => updateMeta( '_seo_maestro_geo_target', value ),
					[ updateMeta ]
				) }
				placeholder={ __( 'e.g., United States, California, New York', 'seo-maestro' ) }
				help={ __( 'Target a specific geographic location for local SEO.', 'seo-maestro' ) }
			/>

			{/* Pillar Content */}
			<CheckboxControl
				label={ __( 'Mark as Pillar Content', 'seo-maestro' ) }
				checked={ pillarContent }
				onChange={ useCallback(
					( value ) => updateMeta( '_seo_maestro_pillar_content', value ),
					[ updateMeta ]
				) }
				help={ __( 'Pillar content is comprehensive content that links to related articles.', 'seo-maestro' ) }
			/>
		</div>
	);
}

export default AdvancedTab;
