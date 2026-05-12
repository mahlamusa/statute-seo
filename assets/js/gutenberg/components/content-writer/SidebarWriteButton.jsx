/**
 * SEO Maestro - Sidebar Write Button component.
 *
 * "Write with AI" button for the SEO Maestro sidebar.
 */
import { useState, useCallback } from '@wordpress/element';
import { useSelect } from '@wordpress/data';
import { Button } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import ContentWriterModal from './ContentWriterModal';

/**
 * SidebarWriteButton component.
 */
function SidebarWriteButton() {
	const [ isModalOpen, setIsModalOpen ] = useState( false );

	// Get post type
	const postType = useSelect( ( select ) => {
		const editor = select( 'core/editor' );
		return editor?.getCurrentPostType?.() || null;
	}, [] );

	// Check if post type is allowed
	const allowedPostTypes = window.seoMaestroEditor?.postTypes || [ 'post', 'page' ];
	if ( ! postType || ( allowedPostTypes.length > 0 && ! allowedPostTypes.includes( postType ) ) ) {
		return null;
	}

	return (
		<>
			<div className="seo-maestro-sidebar-write-btn-wrap">
				<Button
					variant="secondary"
					className="seo-maestro-sidebar-write-btn"
					onClick={ useCallback( () => setIsModalOpen( true ), [] ) }
					icon="edit-large"
				>
					{ __( 'Write with AI', 'seo-maestro' ) }
				</Button>
			</div>

			<ContentWriterModal
				isOpen={ isModalOpen }
				onClose={ useCallback( () => setIsModalOpen( false ), [] ) }
			/>
		</>
	);
}

export default SidebarWriteButton;
export { SidebarWriteButton };
