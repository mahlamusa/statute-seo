/**
 * SEO Maestro - Markdown parsing utilities.
 */
import { createBlock } from '@wordpress/blocks';

/**
 * Simple markdown-to-HTML converter for preview.
 *
 * @param {string} text - Markdown text
 * @return {string} HTML string
 */
export function renderMarkdown( text ) {
	if ( ! text ) {
		return '';
	}

	const html = text
		// Escape HTML
		.replace( /&/g, '&amp;' )
		.replace( /</g, '&lt;' )
		.replace( />/g, '&gt;' )
		// Headings
		.replace( /^### (.+)$/gm, '<h3>$1</h3>' )
		.replace( /^## (.+)$/gm, '<h2>$1</h2>' )
		.replace( /^# (.+)$/gm, '<h1>$1</h1>' )
		// Bold and italic
		.replace( /\*\*(.+?)\*\*/g, '<strong>$1</strong>' )
		.replace( /\*(.+?)\*/g, '<em>$1</em>' )
		// Lists
		.replace( /^- (.+)$/gm, '<li>$1</li>' )
		.replace( /(<li>.*<\/li>)/gs, '<ul>$1</ul>' )
		// Paragraphs and line breaks
		.replace( /\n\n/g, '</p><p>' )
		.replace( /\n/g, '<br>' );

	return '<p>' + html + '</p>';
}

/**
 * Convert markdown text to Gutenberg blocks.
 *
 * @param {string} text - Markdown text
 * @return {Array} Array of Gutenberg block objects
 */
export function contentToBlocks( text ) {
	if ( ! text || ! createBlock ) {
		return [];
	}

	const blocks = [];
	const lines = text.split( /\n\n+/ );

	lines.forEach( ( line ) => {
		line = line.trim();
		if ( ! line ) {
			return;
		}

		// Check for headings
		const headingMatch = line.match( /^(#{1,6})\s+(.+)$/ );
		if ( headingMatch ) {
			blocks.push(
				createBlock( 'core/heading', {
					level: headingMatch[ 1 ].length,
					content: headingMatch[ 2 ],
				} )
			);
			return;
		}

		// Check for lists
		const listItems = line.split( '\n' ).filter( ( l ) => /^[-*]\s/.test( l.trim() ) );
		if ( listItems.length > 0 ) {
			const listHtml =
				'<li>' +
				listItems.map( ( item ) => item.replace( /^[-*]\s+/, '' ) ).join( '</li><li>' ) +
				'</li>';
			blocks.push(
				createBlock( 'core/list', {
					values: listHtml,
				} )
			);
			return;
		}

		// Default to paragraph
		blocks.push(
			createBlock( 'core/paragraph', {
				content: line.replace( /\n/g, '<br>' ),
			} )
		);
	} );

	return blocks;
}

/**
 * Strip markdown formatting from text.
 *
 * @param {string} text - Markdown text
 * @return {string} Plain text
 */
export function stripMarkdown( text ) {
	if ( ! text ) {
		return '';
	}

	return text
		// Remove heading markers
		.replace( /^#{1,6}\s+/gm, '' )
		// Remove bold/italic
		.replace( /\*{1,2}(.+?)\*{1,2}/g, '$1' )
		// Remove list markers
		.replace( /^[-*]\s+/gm, '' )
		// Normalize whitespace
		.replace( /\n+/g, ' ' )
		.trim();
}

/**
 * Truncate text at max length with ellipsis.
 *
 * @param {string} text  - Text to truncate
 * @param {number} max   - Maximum length
 * @param {string} ellip - Ellipsis string (default: …)
 * @return {string} Truncated text
 */
export function truncateText( text, max, ellip = '…' ) {
	if ( ! text ) {
		return '';
	}
	if ( text.length <= max ) {
		return text;
	}
	return text.substring( 0, max ) + ellip;
}
