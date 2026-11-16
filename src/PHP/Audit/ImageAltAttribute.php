<?php
namespace StatuteSeo\Audit;

defined( 'ABSPATH' ) || exit;

/**
 * Decides whether an img tag lacks alt text or is explicitly marked decorative.
 *
 * The block editor saves image blocks with an empty alt attribute when no alt
 * text was written, so an empty alt alone does not show that the author meant
 * the image to be decorative. An image counts as decorative only when it has
 * an empty alt together with role="presentation", role="none" or
 * aria-hidden="true". Used by the per-post audit check, the site-wide audit
 * and the tool that fills in alt text.
 *
 * @since 1.0.0
 */
class ImageAltAttribute {

    /**
     * Whether an img tag is missing alt text.
     *
     * @since 1.0.0
     *
     * @param string $img_tag Opening img tag.
     *
     * @return bool True when the alt attribute is absent, or empty on an image not marked decorative.
     */
    public static function is_missing( string $img_tag ): bool {
        $attributes = self::attributes( $img_tag );
        if ( ! isset( $attributes['alt'] ) ) {
            return true;
        }

        return '' === trim( $attributes['alt'] ) && ! self::is_decorative( $img_tag );
    }

    /**
     * Whether an img tag is explicitly marked decorative.
     *
     * @since 1.0.0
     *
     * @param string $img_tag Opening img tag.
     *
     * @return bool True when the alt is empty and the tag has role="presentation", role="none" or aria-hidden="true".
     */
    public static function is_decorative( string $img_tag ): bool {
        $attributes = self::attributes( $img_tag );
        if ( ! isset( $attributes['alt'] ) || '' !== trim( $attributes['alt'] ) ) {
            return false;
        }

        // A role attribute may list fallbacks; the first one is the role that applies.
        $roles = preg_split( '/\s+/', strtolower( trim( $attributes['role'] ?? '' ) ) );
        if ( in_array( $roles[0] ?? '', array( 'presentation', 'none' ), true ) ) {
            return true;
        }

        return 'true' === strtolower( trim( $attributes['aria-hidden'] ?? '' ) );
    }

    /**
     * Attributes of an opening tag.
     *
     * Quoted values are consumed whole, so text such as alt= inside another
     * attribute's value is not read as an attribute.
     *
     * @since 1.0.0
     *
     * @param string $tag Opening tag.
     *
     * @return array<string, string> Lower-case attribute names mapped to their decoded values; an empty string for a bare attribute.
     */
    private static function attributes( string $tag ): array {
        $body = (string) preg_replace( '/^<[a-z0-9]+/i', '', $tag );
        preg_match_all( '/\s([^\s"\'=\/>]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?/', $body, $matches, PREG_SET_ORDER );

        $attributes = array();
        foreach ( $matches as $match ) {
            $name = strtolower( $match[1] );
            if ( ! isset( $attributes[ $name ] ) ) {
                $value               = ( $match[2] ?? '' ) . ( $match[3] ?? '' ) . ( $match[4] ?? '' );
                $attributes[ $name ] = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
            }
        }

        return $attributes;
    }
}
