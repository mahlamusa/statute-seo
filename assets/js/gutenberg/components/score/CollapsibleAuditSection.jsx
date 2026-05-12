/**
 * SEO Maestro - Collapsible Audit Section component.
 *
 * Expandable section for displaying audit criteria.
 */
import { useState, useCallback } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * CollapsibleAuditSection component.
 *
 * @param {Object}   props                - Component props
 * @param {string}   props.title          - Section title
 * @param {number}   props.errorCount     - Number of errors/warnings
 * @param {React.ReactNode} props.children - Section content (criteria list)
 * @param {boolean}  [props.defaultOpen]  - Initially expanded
 */
function CollapsibleAuditSection( {
	title,
	errorCount,
	children,
	defaultOpen = false,
} ) {
	const [ isOpen, setIsOpen ] = useState( defaultOpen );

	const toggleOpen = useCallback( () => {
		setIsOpen( ( prev ) => ! prev );
	}, [] );

	const handleKeyDown = useCallback( ( e ) => {
		if ( e.key === 'Enter' || e.key === ' ' ) {
			e.preventDefault();
			toggleOpen();
		}
	}, [ toggleOpen ] );

	// Badge class and text
	const badgeClass = errorCount === 0
		? 'seo-maestro-audit-section-badge seo-maestro-audit-section-badge--success'
		: 'seo-maestro-audit-section-badge seo-maestro-audit-section-badge--error';

	const badgeText = errorCount === 0
		? __( 'All Good', 'seo-maestro' )
		: `${ errorCount } ${ errorCount === 1 ? __( 'Error', 'seo-maestro' ) : __( 'Errors', 'seo-maestro' ) }`;

	return (
		<div className="seo-maestro-audit-section">
			{/* Header */}
			<div
				className="seo-maestro-audit-section-header"
				role="button"
				tabIndex={ 0 }
				aria-expanded={ isOpen }
				onClick={ toggleOpen }
				onKeyDown={ handleKeyDown }
			>
				<span className="seo-maestro-audit-section-title">
					{ title }
				</span>
				<span className={ badgeClass }>
					{ badgeText }
				</span>
				<span
					className="seo-maestro-audit-section-chevron dashicons dashicons-arrow-down-alt2"
					style={ { transform: isOpen ? 'rotate(180deg)' : 'none' } }
				/>
			</div>

			{/* Content */}
			<div
				className={ `seo-maestro-audit-section-content-wrap${ isOpen ? ' is-open' : '' }` }
			>
				<div className="seo-maestro-audit-section-content">
					{ children }
				</div>
			</div>
		</div>
	);
}

export default CollapsibleAuditSection;
