/**
 * SEO Maestro - Block Toolbar Button for Content Writer.
 *
 * Adds "Write with AI" button to Paragraph, Heading, and List blocks.
 */
import { createElement, useState, Fragment } from '@wordpress/element';
import { createHigherOrderComponent } from '@wordpress/compose';
import { addFilter } from '@wordpress/hooks';
import { BlockControls } from '@wordpress/block-editor';
import { ToolbarButton } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import ContentWriterModal from './ContentWriterModal';

/**
 * Supported block types for content writer.
 */
const SUPPORTED_BLOCKS = [ 'core/paragraph', 'core/heading', 'core/list' ];

/**
 * Higher-order component that adds content writer button to supported blocks.
 */
const withContentWriterButton = createHigherOrderComponent( ( BlockEdit ) => {
	return ( props ) => {
		if ( ! SUPPORTED_BLOCKS.includes( props.name ) ) {
			return createElement( BlockEdit, props );
		}

		const [ isModalOpen, setIsModalOpen ] = useState( false );

		return createElement(
			Fragment,
			null,
			createElement(
				BlockControls,
				{ group: 'other' },
				createElement( ToolbarButton, {
					icon: 'edit-large',
					label: __( 'Write with AI', 'seo-maestro' ),
					onClick: () => setIsModalOpen( true ),
				} )
			),
			createElement( BlockEdit, props ),
			createElement( ContentWriterModal, {
				isOpen: isModalOpen,
				onClose: () => setIsModalOpen( false ),
				targetBlockClientId: props.clientId,
			} )
		);
	};
}, 'withContentWriterButton' );

// Register the filter
if ( typeof addFilter === 'function' && typeof createHigherOrderComponent === 'function' ) {
	addFilter(
		'editor.BlockEdit',
		'seo-maestro/content-writer-block-toolbar',
		withContentWriterButton
	);
}

export default withContentWriterButton;
