<?php
/**
 * HTML of the Text Editor widgets of a page built with Elementor.
 *
 * @package StatuteSeo\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the HTML of the Text Editor widgets from a page's Elementor data.
 *
 * Elementor keeps a page's widgets in the `_elementor_data` meta and writes
 * only a plain copy of them, without classes, into the post content. The FAQ
 * section the FAQ generator and the article wizard put into a Text Editor is
 * found by its class, so the FAQPage schema reads the widgets' own HTML.
 * Reading the meta needs neither Elementor's classes nor a render of the page.
 *
 * @since 1.0.0
 */
final class ElementorTextHtml {

    /**
     * The Text Editor widgets' HTML of a post, joined.
     *
     * @since 1.0.0
     *
     * @param int    $post_id Post ID.
     * @param string $needle  Text the HTML must hold to be worth reading, such as a class name;
     *                        a page without it is not decoded, since its data can be large.
     *
     * @return string HTML, or an empty string when the post is not built with Elementor or lacks the needle.
     */
    public static function for_post( int $post_id, string $needle ): string {
        if ( 'builder' !== get_post_meta( $post_id, '_elementor_edit_mode', true ) ) {
            return '';
        }

        $data = get_post_meta( $post_id, '_elementor_data', true );
        if ( is_string( $data ) && false === strpos( $data, $needle ) ) {
            return '';
        }
        // Elementor stores the data as JSON; older saves may hold the decoded array.
        $elements = is_string( $data ) ? json_decode( $data, true ) : $data;

        return is_array( $elements ) ? implode( "\n", self::collect( $elements ) ) : '';
    }

    /**
     * The Text Editor HTML of elements and their children, in page order.
     *
     * @since 1.0.0
     *
     * @param array<int, mixed> $elements Elements.
     *
     * @return string[] HTML of each Text Editor widget.
     */
    private static function collect( array $elements ): array {
        $html = array();
        foreach ( $elements as $element ) {
            if ( ! is_array( $element ) ) {
                continue;
            }
            if ( 'text-editor' === ( $element['widgetType'] ?? '' ) && is_string( $element['settings']['editor'] ?? null ) ) {
                $html[] = $element['settings']['editor'];
            }
            if ( isset( $element['elements'] ) && is_array( $element['elements'] ) ) {
                $html = array_merge( $html, self::collect( $element['elements'] ) );
            }
        }

        return $html;
    }
}
