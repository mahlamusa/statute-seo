/**
 * SEO Maestro - Main Sidebar component.
 *
 * Tab container for General, Social, Advanced, and Schema tabs.
 */
import { useState } from '@wordpress/element';
import { useSelect } from '@wordpress/data';
import { TabPanel } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { useSeoMeta, useSeoScore, useOptimizeField, useErrorHandler } from '../../hooks';
import GeneralTab from './GeneralTab';
import SocialTab from './SocialTab';
import AdvancedTab from './AdvancedTab';
import SchemaTab from './SchemaTab';
import { SidebarWriteButton } from '../content-writer/SidebarWriteButton';

/**
 * Sidebar tab configuration.
 */
const TABS = [
	{
		name: 'general',
		title: __( 'General', 'seo-maestro' ),
		className: 'seo-maestro-tab--general',
	},
	{
		name: 'social',
		title: __( 'Social', 'seo-maestro' ),
		className: 'seo-maestro-tab--social',
	},
	{
		name: 'advanced',
		title: __( 'Advanced', 'seo-maestro' ),
		className: 'seo-maestro-tab--advanced',
	},
	{
		name: 'schema',
		title: __( 'Schema', 'seo-maestro' ),
		className: 'seo-maestro-tab--schema',
	},
];

/**
 * SeoMaestroSidebar component.
 */
function SeoMaestroSidebar() {
	// Get post data
	const { postId, postType, postTitle, postSlug } = useSelect( ( select ) => {
		const editor = select( 'core/editor' );
		return {
			postId: editor?.getCurrentPostId?.() || null,
			postType: editor?.getCurrentPostType?.() || null,
			postTitle: editor?.getEditedPostAttribute?.( 'title' ) || '',
			postSlug: editor?.getEditedPostAttribute?.( 'slug' ) || '',
		};
	}, [] );

	// Check if post type is allowed
	const allowedPostTypes = window.seoMaestroEditor?.postTypes || [ 'post', 'page' ];
	if ( ! postType || ( allowedPostTypes.length > 0 && ! allowedPostTypes.includes( postType ) ) ) {
		return (
			<div className="seo-maestro-sidebar-disabled">
				<p>{ __( 'SEO is not enabled for this post type.', 'seo-maestro' ) }</p>
			</div>
		);
	}

	// Custom hooks
	const { meta, updateMeta, getMeta, isMetaTrue } = useSeoMeta( postId, postType );
	const { score, criteria, loading: scoreLoading, runAudit, refetch: refetchScore } = useSeoScore( postId );
	const { optimizeField, optimizing, successField, notice, clearNotice } = useOptimizeField( postId, updateMeta );
	const { error, handleError, clearError } = useErrorHandler();

	// Shared props for tabs
	const tabProps = {
		postId,
		postType,
		postTitle,
		postSlug,
		meta,
		updateMeta,
		getMeta,
		isMetaTrue,
		score,
		criteria,
		scoreLoading,
		runAudit,
		refetchScore,
		optimizeField,
		optimizing,
		successField,
		notice,
		clearNotice,
		error,
		handleError,
		clearError,
		homeUrl: window.seoMaestroEditor?.homeUrl || '',
		siteName: window.seoMaestroEditor?.siteName || '',
	};

	return (
		<div className="seo-maestro-sidebar">
			{/* Write with AI button */}
			<SidebarWriteButton />

			{/* Tab Panel */}
			<TabPanel
				className="seo-maestro-sidebar-tabs"
				tabs={ TABS }
				initialTabName="general"
			>
				{ ( tab ) => {
					switch ( tab.name ) {
						case 'general':
							return <GeneralTab { ...tabProps } />;
						case 'social':
							return <SocialTab { ...tabProps } />;
						case 'advanced':
							return <AdvancedTab { ...tabProps } />;
						case 'schema':
							return <SchemaTab { ...tabProps } />;
						default:
							return null;
					}
				} }
			</TabPanel>
		</div>
	);
}

export default SeoMaestroSidebar;
