/**
 * SEO Maestro - Gutenberg Plugin Entry Point.
 *
 * Registers the SEO Maestro sidebar panel and header score badge.
 */
import { registerPlugin } from '@wordpress/plugins';
import { PluginSidebar } from '@wordpress/editor';
import { __ } from '@wordpress/i18n';
import { useSelect } from '@wordpress/data';

// Import design system FIRST (defines CSS custom properties)
import '../../css/design-system.css';

// Import styles (will be extracted by Vite)
import '../../css/editor-seo-panel.css';

// Import components
import HeaderScoreBadge from './components/score/HeaderScoreBadge';
import SeoMaestroSidebar from './components/sidebar/SeoMaestroSidebar';

/**
 * Main SEO Maestro Gutenberg Plugin component.
 */
function SeoMaestroPlugin() {
	// Get post type to check if SEO is enabled
	const postType = useSelect( ( select ) => {
		const editor = select( 'core/editor' );
		return editor?.getCurrentPostType?.() || null;
	}, [] );

	// Get allowed post types from config
	const allowedPostTypes = window.seoMaestroEditor?.postTypes || [ 'post', 'page' ];

	// Don't render if not an allowed post type
	if ( ! postType || ( allowedPostTypes.length > 0 && ! allowedPostTypes.includes( postType ) ) ) {
		return null;
	}

	return (
		<>
			<HeaderScoreBadge />
			<PluginSidebar
				name="seo-maestro-panel"
				title={ __( 'SEO Maestro', 'seo-maestro' ) }
				icon="chart-line"
			>
				<SeoMaestroSidebar />
			</PluginSidebar>
		</>
	);
}

// Register the plugin
registerPlugin( 'seo-maestro-panel', {
	render: SeoMaestroPlugin,
} );

// Content Writer integration
import './components/content-writer/BlockToolbarButton';
