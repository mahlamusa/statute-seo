<?php
/**
 * Saves a generated social image into the Media Library.
 *
 * @package StatuteSeo\Cloud\OgImage
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\OgImage;

use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Downloads a rendered social image from Statute Cloud into the Media Library.
 *
 * The attachment is attached to the post, titled after it and carries the
 * post title as alt text. The cloud URL is kept on the attachment so a render
 * the cloud served from its cache (same URL) reuses that attachment instead
 * of adding a copy.
 *
 * Only https URLs are downloaded, through `download_url()` and so
 * `wp_safe_remote_get()`, which refuses local and private addresses. The
 * downloaded file must be a PNG, JPEG or WebP image by its content.
 *
 * @since 1.0.0
 */
class OgImageMediaImporter {

    /**
     * Attachment meta holding the Statute Cloud URL the image came from.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SOURCE_META = '_statute_seo_og_image_source';

    /**
     * Download timeout in seconds.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const DOWNLOAD_TIMEOUT = 30;

    /**
     * File extension of each image type accepted from Statute Cloud.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    private const EXTENSIONS = array(
        'image/png'  => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    );

    /**
     * Import the image, or reuse the attachment already imported from the same URL.
     *
     * @since 1.0.0
     *
     * @param string  $url  Image URL Statute Cloud returned; must be https.
     * @param WP_Post $post Post the image is for.
     *
     * @return array{attachment_id: int, url: string, width: int, height: int}|WP_Error The attachment, or an error.
     */
    public function import( string $url, WP_Post $post ): array|WP_Error {
        if ( 1 !== preg_match( '#^https://#i', $url ) ) {
            return new WP_Error( 'og_image_invalid_url', __( 'Statute Cloud did not return an image.', 'statute-seo' ) );
        }

        $attachment_id = $this->find_existing( $url );
        if ( 0 === $attachment_id ) {
            $attachment_id = $this->sideload( $url, $post );
            if ( is_wp_error( $attachment_id ) ) {
                return $attachment_id;
            }
        }

        $meta = wp_get_attachment_metadata( $attachment_id );

        return array(
            'attachment_id' => $attachment_id,
            'url'           => (string) wp_get_attachment_url( $attachment_id ),
            'width'         => is_array( $meta ) && isset( $meta['width'] ) ? (int) $meta['width'] : 0,
            'height'        => is_array( $meta ) && isset( $meta['height'] ) ? (int) $meta['height'] : 0,
        );
    }

    /**
     * ID of the attachment already imported from a URL.
     *
     * @since 1.0.0
     *
     * @param string $url Statute Cloud image URL.
     *
     * @return int Attachment ID, or 0.
     */
    protected function find_existing( string $url ): int {
        $ids = get_posts(
            array(
                'post_type'      => 'attachment',
                'post_status'    => 'inherit',
                'posts_per_page' => 1,
                'fields'         => 'ids',
                'no_found_rows'  => true,
                'meta_key'       => self::SOURCE_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One lookup when an image is generated.
                'meta_value'     => $url, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- One lookup when an image is generated.
            )
        );

        return ! empty( $ids ) ? (int) $ids[0] : 0;
    }

    /**
     * Download the image and add it to the Media Library.
     *
     * @since 1.0.0
     *
     * @param string  $url  Statute Cloud image URL.
     * @param WP_Post $post Post the image is attached to.
     *
     * @return int|WP_Error Attachment ID, or an error.
     */
    protected function sideload( string $url, WP_Post $post ): int|WP_Error {
        if ( ! function_exists( 'media_handle_sideload' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }

        $tmp = download_url( $url, self::DOWNLOAD_TIMEOUT );
        if ( is_wp_error( $tmp ) ) {
            return new WP_Error( 'og_image_download_failed', __( 'The image was generated but could not be downloaded into the Media Library. Try again.', 'statute-seo' ) );
        }

        $extension = self::EXTENSIONS[ (string) wp_get_image_mime( $tmp ) ] ?? '';
        if ( '' === $extension ) {
            wp_delete_file( $tmp );
            return new WP_Error( 'og_image_not_an_image', __( 'Statute Cloud did not return an image.', 'statute-seo' ) );
        }

        $title = html_entity_decode( wp_strip_all_tags( (string) $post->post_title ), ENT_QUOTES, 'UTF-8' );
        $file  = array(
            'name'     => sanitize_file_name( 'social-image-' . $post->ID . '-' . substr( md5( $url ), 0, 8 ) . '.' . $extension ),
            'tmp_name' => $tmp,
        );

        /* translators: %s: post title */
        $attachment_id = media_handle_sideload( $file, $post->ID, sprintf( __( 'Social image: %s', 'statute-seo' ), $title ) );
        if ( is_wp_error( $attachment_id ) ) {
            wp_delete_file( $tmp );
            return $attachment_id;
        }

        update_post_meta( $attachment_id, self::SOURCE_META, $url );
        update_post_meta( $attachment_id, '_wp_attachment_image_alt', wp_slash( $title ) );

        return (int) $attachment_id;
    }
}
