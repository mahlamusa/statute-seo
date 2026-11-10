<?php
/**
 * Featured image fallback for optimize.
 *
 * @package StatuteSeo\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize;

use DOMElement;
use StatuteSeo\Optimize\Blocks\HtmlFragment;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Gives a post without a featured image the first media-library image in its content.
 *
 * Fixes `featured_image_set` without the AI and, through the shared social
 * image source, `og_image_present` and `twitter_card_present` too. Runs only
 * when the user opted in, after an optimize result was applied.
 *
 * @since 1.0.0
 */
class FeaturedImageFallback {

    /**
     * Set the featured image from the content when none is set.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post Post being optimized.
     *
     * @return bool True when a featured image was set.
     */
    public function apply( WP_Post $post ): bool {
        if ( has_post_thumbnail( $post ) || ! post_type_supports( (string) $post->post_type, 'thumbnail' ) ) {
            return false;
        }

        $attachment_id = $this->first_attachment_id( (string) $post->post_content );
        return $attachment_id > 0 && false !== set_post_thumbnail( $post, $attachment_id );
    }

    /**
     * First image in content that is a media-library image attachment.
     *
     * Reads the attachment ID from the `wp-image-{id}` class the editors add,
     * else looks the source URL up (also without a `-{w}x{h}` size suffix).
     *
     * @since 1.0.0
     *
     * @param string $content Post content.
     *
     * @return int Attachment ID, or 0 when no content image is an attachment.
     */
    public function first_attachment_id( string $content ): int {
        if ( '' === trim( $content ) ) {
            return 0;
        }

        foreach ( HtmlFragment::load( $content )->getElementsByTagName( 'img' ) as $img ) {
            $attachment_id = $this->attachment_id( $img );
            if ( $attachment_id > 0 && wp_attachment_is_image( $attachment_id ) ) {
                return $attachment_id;
            }
        }
        return 0;
    }

    /**
     * Attachment ID an img element points at.
     *
     * @since 1.0.0
     *
     * @param DOMElement $img Image element.
     *
     * @return int Attachment ID, or 0.
     */
    private function attachment_id( DOMElement $img ): int {
        if ( preg_match( '/\bwp-image-(\d+)\b/', $img->getAttribute( 'class' ), $match ) ) {
            return (int) $match[1];
        }

        $src = $img->getAttribute( 'src' );
        if ( '' === $src ) {
            return 0;
        }

        $attachment_id = attachment_url_to_postid( $src );
        if ( 0 === $attachment_id ) {
            $original = (string) preg_replace( '/-\d+x\d+(?=\.[a-z0-9]+(?:\?.*)?$)/i', '', $src );
            if ( $original !== $src ) {
                $attachment_id = attachment_url_to_postid( $original );
            }
        }
        return $attachment_id;
    }
}
