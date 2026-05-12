/**
 * SEO Maestro - Sparkle Icon component.
 *
 * SVG star/sparkle icon used for AI optimization buttons.
 */
import { createElement } from '@wordpress/element';

/**
 * SparkleIcon component.
 *
 * @param {Object} props           - Component props
 * @param {number} [props.size=18] - Icon size in pixels
 */
function SparkleIcon( { size = 18, ...props } ) {
	return (
		<svg
			xmlns="http://www.w3.org/2000/svg"
			viewBox="0 0 24 24"
			width={ size }
			height={ size }
			fill="currentColor"
			style={ { verticalAlign: 'middle' } }
			aria-hidden="true"
			{ ...props }
		>
			<path d="M12 2L14.09 8.26L20 9.27L15.55 13.97L16.91 20L12 16.9L7.09 20L8.45 13.97L4 9.27L9.91 8.26L12 2Z" />
		</svg>
	);
}

export default SparkleIcon;
