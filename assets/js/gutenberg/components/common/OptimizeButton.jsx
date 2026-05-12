/**
 * SEO Maestro - Optimize Button component.
 *
 * Icon-only or labeled button with loading spinner for AI optimization actions.
 */
import { Button, Spinner } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import SparkleIcon from './SparkleIcon';

/**
 * OptimizeButton component.
 *
 * @param {Object}   props              - Component props
 * @param {string}   [props.label]      - Button label (optional for icon-only)
 * @param {boolean}  [props.iconOnly]   - Show icon only with tooltip
 * @param {Function} props.onClick      - Click handler
 * @param {boolean}  [props.disabled]   - Disabled state
 * @param {boolean}  [props.loading]    - Loading state
 * @param {boolean}  [props.success]    - Success state (shows checkmark briefly)
 * @param {string}   [props.className]  - Additional CSS classes
 */
function OptimizeButton( {
	label,
	iconOnly = false,
	onClick,
	disabled = false,
	loading = false,
	success = false,
	className = '',
} ) {
	const baseClass = 'seo-maestro-optimize-btn';

	// Loading state - show spinner
	if ( loading ) {
		return (
			<span
				className={ `${ baseClass } ${ baseClass }--loading ${ className }` }
				style={ { display: 'inline-flex', alignItems: 'center', gap: '4px' } }
			>
				<Spinner />
			</span>
		);
	}

	// Success state - brief visual feedback
	if ( success ) {
		return (
			<span
				className={ `${ baseClass } ${ baseClass }--success ${ className }` }
				style={ { display: 'inline-flex', alignItems: 'center', gap: '4px', color: 'var(--seo-success, #52c41a)' } }
			>
				<span className="dashicons dashicons-yes-alt" style={ { fontSize: '16px' } } />
			</span>
		);
	}

	// Icon-only button with tooltip
	if ( iconOnly ) {
		return (
			<Button
				type="button"
				className={ `${ baseClass } ${ baseClass }--icon ${ className }` }
				onClick={ onClick }
				disabled={ disabled }
				isSmall
				variant="tertiary"
				label={ label || __( 'Optimize', 'seo-maestro' ) }
				showTooltip
				style={ { minWidth: 'auto', padding: '0 4px' } }
			>
				<SparkleIcon size={ 16 } />
			</Button>
		);
	}

	// Labeled button
	return (
		<Button
			type="button"
			className={ `${ baseClass } ${ baseClass }--labeled ${ className }` }
			onClick={ onClick }
			disabled={ disabled }
			isSmall
			variant="secondary"
		>
			<SparkleIcon size={ 14 } />
			<span style={ { marginLeft: '4px' } }>
				{ label || __( 'Optimize', 'seo-maestro' ) }
			</span>
		</Button>
	);
}

export default OptimizeButton;
