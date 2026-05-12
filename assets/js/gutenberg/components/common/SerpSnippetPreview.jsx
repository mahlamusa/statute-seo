/**
 * SEO Maestro - SERP Snippet Preview component.
 *
 * Google-style search result preview with desktop/mobile toggle.
 */
import { useState } from '@wordpress/element';
import { Button } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { truncateText } from '../../utils/markdown';

/**
 * SerpSnippetPreview component.
 *
 * @param {Object} props                  - Component props
 * @param {string} props.displayTitle     - Title to display
 * @param {string} props.metaDescription  - Meta description
 * @param {string} props.snippetUrl       - Full URL for preview
 * @param {string} [props.siteName]       - Site name for breadcrumb
 */
function SerpSnippetPreview( {
	displayTitle,
	metaDescription,
	snippetUrl,
	siteName,
} ) {
	const [ isMobile, setIsMobile ] = useState( false );

	// Truncate title and description
	const truncTitle = truncateText( displayTitle || __( '(No title)', 'seo-maestro' ), 60 );
	const truncDesc = truncateText( metaDescription || __( '(No meta description)', 'seo-maestro' ), 160 );

	// Build breadcrumb URL
	let breadcrumbUrl = '';
	if ( snippetUrl ) {
		try {
			const urlObj = new URL( snippetUrl );
			breadcrumbUrl = urlObj.hostname + ' › ' +
				urlObj.pathname.replace( /^\/|\/$/g, '' ).split( '/' ).join( ' › ' );
		} catch ( e ) {
			breadcrumbUrl = snippetUrl;
		}
	}

	return (
		<div className="seo-maestro-serp-wrap">
			{/* Toolbar */}
			<div className="seo-maestro-serp-toolbar">
				<span className="seo-maestro-preview-label">
					{ __( 'Preview', 'seo-maestro' ) }
				</span>
				<div className="seo-maestro-serp-toggle">
					<Button
						type="button"
						variant={ isMobile ? 'tertiary' : 'secondary' }
						isSmall
						onClick={ () => setIsMobile( false ) }
						aria-label={ __( 'Desktop preview', 'seo-maestro' ) }
					>
						<span className="dashicons dashicons-desktop" />
					</Button>
					<Button
						type="button"
						variant={ isMobile ? 'secondary' : 'tertiary' }
						isSmall
						onClick={ () => setIsMobile( true ) }
						aria-label={ __( 'Mobile preview', 'seo-maestro' ) }
					>
						<span className="dashicons dashicons-smartphone" />
					</Button>
				</div>
			</div>

			{/* Preview */}
			<div
				className={ `seo-maestro-serp-preview${ isMobile ? ' seo-maestro-serp-mobile' : '' }` }
			>
				{/* Site row */}
				<div className="seo-maestro-serp-site-row">
					<span className="seo-maestro-serp-favicon" />
					<span className="seo-maestro-serp-site-name">
						{ siteName || __( 'Your Site', 'seo-maestro' ) }
					</span>
				</div>

				{/* Breadcrumb */}
				{ breadcrumbUrl && (
					<div className="seo-maestro-serp-breadcrumb">
						{ breadcrumbUrl }
					</div>
				) }

				{/* Title */}
				<div className="seo-maestro-serp-title">
					{ truncTitle }
				</div>

				{/* Description */}
				<div className="seo-maestro-serp-desc">
					{ truncDesc }
				</div>
			</div>
		</div>
	);
}

export default SerpSnippetPreview;
