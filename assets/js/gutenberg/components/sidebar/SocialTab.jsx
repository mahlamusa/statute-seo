/**
 * SEO Maestro - Social Tab component.
 *
 * Facebook and Twitter Open Graph preview and settings.
 */
import { useCallback } from '@wordpress/element';
import { TextControl, TextareaControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { truncateText } from '../../utils/markdown';

/**
 * SocialTab component.
 *
 * @param {Object} props - Component props
 */
function SocialTab( {
	postTitle,
	meta,
	updateMeta,
	getMeta,
	metaDescription,
	title: seoTitle,
} ) {
	// Facebook fields
	const fbTitle = getMeta( '_seo_maestro_facebook_title', '' );
	const fbDesc = getMeta( '_seo_maestro_facebook_description', '' );
	const fbImage = getMeta( '_seo_maestro_facebook_image', '' );

	// Twitter fields
	const twTitle = getMeta( '_seo_maestro_twitter_title', '' );
	const twDesc = getMeta( '_seo_maestro_twitter_description', '' );
	const twImage = getMeta( '_seo_maestro_twitter_image', '' );

	// Display values (fallback to SEO fields)
	const fbDisplayTitle = fbTitle || seoTitle || postTitle || __( '(No title)', 'seo-maestro' );
	const fbDisplayDesc = fbDesc || metaDescription || __( '(No description)', 'seo-maestro' );
	const twDisplayTitle = twTitle || seoTitle || postTitle || __( '(No title)', 'seo-maestro' );
	const twDisplayDesc = twDesc || metaDescription || __( '(No description)', 'seo-maestro' );

	const siteName = window.seoMaestroEditor?.siteName || '';

	return (
		<div className="seo-maestro-social-tab">
			{/* Facebook Section */}
			<div className="seo-maestro-social-section">
				<h3 className="seo-maestro-social-heading">
					{ __( 'Facebook Preview', 'seo-maestro' ) }
				</h3>

				{/* Facebook Preview Card */}
				<div className="seo-maestro-og-preview-card">
					{ fbImage ? (
						<div
							className="seo-maestro-og-preview-image"
							style={ { backgroundImage: `url(${ fbImage })` } }
						/>
					) : (
						<div className="seo-maestro-og-preview-image seo-maestro-og-preview-image--empty">
							<span className="dashicons dashicons-format-image" />
						</div>
					) }
					<div className="seo-maestro-og-preview-text">
						<div className="seo-maestro-og-preview-site">
							{ siteName }
						</div>
						<div className="seo-maestro-og-preview-title">
							{ truncateText( fbDisplayTitle, 60 ) }
						</div>
						<div className="seo-maestro-og-preview-desc">
							{ truncateText( fbDisplayDesc, 160 ) }
						</div>
					</div>
				</div>

				{/* Facebook Fields */}
				<TextControl
					label={ __( 'OG Title', 'seo-maestro' ) }
					value={ fbTitle }
					onChange={ useCallback(
						( value ) => updateMeta( '_seo_maestro_facebook_title', value ),
						[ updateMeta ]
					) }
					placeholder={ seoTitle || postTitle }
				/>
				<TextareaControl
					label={ __( 'OG Description', 'seo-maestro' ) }
					value={ fbDesc }
					onChange={ useCallback(
						( value ) => updateMeta( '_seo_maestro_facebook_description', value ),
						[ updateMeta ]
					) }
					rows={ 2 }
					placeholder={ metaDescription }
				/>
				<TextControl
					label={ __( 'OG Image URL', 'seo-maestro' ) }
					value={ fbImage }
					onChange={ useCallback(
						( value ) => updateMeta( '_seo_maestro_facebook_image', value ),
						[ updateMeta ]
					) }
					placeholder="https://"
				/>
			</div>

			{/* Twitter Section */}
			<div className="seo-maestro-social-section">
				<h3 className="seo-maestro-social-heading">
					{ __( 'Twitter Preview', 'seo-maestro' ) }
				</h3>

				{/* Twitter Preview Card */}
				<div className="seo-maestro-twitter-preview-card">
					{ twImage ? (
						<div
							className="seo-maestro-twitter-preview-image"
							style={ { backgroundImage: `url(${ twImage })` } }
						/>
					) : (
						<div className="seo-maestro-twitter-preview-image seo-maestro-twitter-preview-image--empty">
							<span className="dashicons dashicons-format-image" />
						</div>
					) }
					<div className="seo-maestro-twitter-preview-text">
						<div className="seo-maestro-twitter-preview-title">
							{ truncateText( twDisplayTitle, 70 ) }
						</div>
						<div className="seo-maestro-twitter-preview-desc">
							{ truncateText( twDisplayDesc, 160 ) }
						</div>
					</div>
				</div>

				{/* Twitter Fields */}
				<TextControl
					label={ __( 'Twitter Title', 'seo-maestro' ) }
					value={ twTitle }
					onChange={ useCallback(
						( value ) => updateMeta( '_seo_maestro_twitter_title', value ),
						[ updateMeta ]
					) }
					placeholder={ seoTitle || postTitle }
				/>
				<TextareaControl
					label={ __( 'Twitter Description', 'seo-maestro' ) }
					value={ twDesc }
					onChange={ useCallback(
						( value ) => updateMeta( '_seo_maestro_twitter_description', value ),
						[ updateMeta ]
					) }
					rows={ 2 }
					placeholder={ metaDescription }
				/>
				<TextControl
					label={ __( 'Twitter Image URL', 'seo-maestro' ) }
					value={ twImage }
					onChange={ useCallback(
						( value ) => updateMeta( '_seo_maestro_twitter_image', value ),
						[ updateMeta ]
					) }
					placeholder="https://"
				/>
			</div>
		</div>
	);
}

export default SocialTab;
