<?php
/**
 * AI image sideloader.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\ApiUrl;
use StatuteSeo\Utils\TimeLimit;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Downloads the one generated image the user chose into the Media Library.
 *
 * Only a signed image download URL on the Statute Cloud API host (same
 * scheme, host and port, the `/v1/images/…` path and its `expires` and
 * `signature` parameters) is downloaded, without following redirects, so the
 * site never fetches anything else. The file must be a JPEG, PNG or WebP image by its content,
 * not by what the server or the browser says, and at most 10 MB. The
 * attachment gets the alt text, a title, the post as parent when given, and
 * the meta `_statute_seo_ai_generated` (1) and `_statute_seo_ai_prompt`.
 *
 * Statute Cloud answers 403 once the signed URL has expired (15 minutes) and
 * 404 when it no longer has the image (24 hours); both ask the user to
 * generate again.
 *
 * @since 1.0.0
 */
class ImageSideloader {

    /**
     * Attachment meta that marks an AI generated image.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const META_GENERATED = '_statute_seo_ai_generated';

    /**
     * Attachment meta that keeps the prompt the image was made from.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const META_PROMPT = '_statute_seo_ai_prompt';

    /**
     * Largest image, in bytes.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_BYTES = 10485760;

    /**
     * File extension of each accepted image type, by sniffed MIME type.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    public const EXTENSIONS = array(
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    );

    /**
     * Download timeout in seconds.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const TIMEOUT = 30;

    /**
     * Statute Cloud API client, for the API base URL.
     *
     * @since 1.0.0
     *
     * @var ApiClient
     */
    private ApiClient $api;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param ApiClient $api Statute Cloud API client.
     */
    public function __construct( ApiClient $api ) {
        $this->api = $api;
    }

    /**
     * Add the chosen image to the Media Library.
     *
     * @since 1.0.0
     *
     * @param array{url: string, alt: string, title: string, prompt: string, post_id: int} $image Clean request from {@see ImageSideloadRequest::clean()}.
     *
     * @return int|WP_Error Attachment ID, or `image_host_rejected` (400), `image_expired` (410), `image_not_found` (404), `image_download_failed` (502), `image_too_large` (413), `image_type_rejected` (415) or the Media Library error.
     */
    public function sideload( array $image ): int|WP_Error {
        if ( ! ApiUrl::is_image_download( $image['url'], $this->api->get_base_url() ) ) {
            return new WP_Error( 'image_host_rejected', __( 'This image does not come from Statute Cloud, so it was not added.', 'statute-seo' ), array( 'status' => 400 ) );
        }

        $this->load_media_functions();
        $file = wp_tempnam( 'statute-seo-ai-image' );
        if ( ! $file ) {
            return new WP_Error( 'image_download_failed', __( 'The image could not be saved on this site. Try again.', 'statute-seo' ), array( 'status' => 500 ) );
        }

        $checked = $this->download( $image['url'], $file );
        if ( is_wp_error( $checked ) ) {
            wp_delete_file( $file );
            return $checked;
        }

        $attachment_id = media_handle_sideload(
            array(
                'name'     => $this->file_name( $image['title'], $checked ),
                'tmp_name' => $file,
            ),
            $image['post_id'],
            null,
            array( 'post_title' => $image['title'] )
        );
        if ( is_wp_error( $attachment_id ) ) {
            wp_delete_file( $file );
            return $attachment_id;
        }

        update_post_meta( $attachment_id, '_wp_attachment_image_alt', wp_slash( $image['alt'] ) );
        update_post_meta( $attachment_id, self::META_GENERATED, 1 );
        update_post_meta( $attachment_id, self::META_PROMPT, wp_slash( $image['prompt'] ) );

        return (int) $attachment_id;
    }

    /**
     * Download the image to a file and check it.
     *
     * Raises the PHP time limit first, so a host that stops requests after
     * 30 seconds leaves time for the download and the resized copies.
     *
     * @since 1.0.0
     *
     * @param string $url  Signed image URL on the API host.
     * @param string $file Temporary file to write to.
     *
     * @return string|WP_Error The file extension for the sniffed type, or the error.
     */
    private function download( string $url, string $file ): string|WP_Error {
        TimeLimit::allow_wait( self::TIMEOUT );
        $response = wp_remote_get(
            $url,
            array(
                'timeout'             => self::TIMEOUT,
                'redirection'         => 0,
                'stream'              => true,
                'filename'            => $file,
                // One byte over the limit tells a file of exactly the limit from a larger one, which is cut here.
                'limit_response_size' => self::MAX_BYTES + 1,
                'sslverify'           => apply_filters( 'statute_seo_sslverify', true ),
            )
        );
        if ( is_wp_error( $response ) ) {
            return new WP_Error( 'image_download_failed', __( 'The image could not be downloaded from Statute Cloud. Try again.', 'statute-seo' ), array( 'status' => 502 ) );
        }

        $status = (int) wp_remote_retrieve_response_code( $response );
        if ( 403 === $status ) {
            return new WP_Error( 'image_expired', __( 'This image has expired. Generate the images again.', 'statute-seo' ), array( 'status' => 410 ) );
        }
        if ( 404 === $status ) {
            return new WP_Error( 'image_not_found', __( 'Statute Cloud no longer has this image. Generate the images again.', 'statute-seo' ), array( 'status' => 404 ) );
        }
        if ( 200 !== $status ) {
            return new WP_Error( 'image_download_failed', __( 'The image could not be downloaded from Statute Cloud. Try again.', 'statute-seo' ), array( 'status' => 502 ) );
        }

        clearstatcache( true, $file );
        $size = (int) filesize( $file );
        if ( $size > self::MAX_BYTES ) {
            return new WP_Error( 'image_too_large', __( 'The image is larger than 10 MB, so it was not added.', 'statute-seo' ), array( 'status' => 413 ) );
        }

        $mime = $size > 0 ? wp_get_image_mime( $file ) : false;
        if ( ! is_string( $mime ) || ! isset( self::EXTENSIONS[ $mime ] ) ) {
            return new WP_Error( 'image_type_rejected', __( 'The file is not a JPEG, PNG or WebP image, so it was not added.', 'statute-seo' ), array( 'status' => 415 ) );
        }

        return self::EXTENSIONS[ $mime ];
    }

    /**
     * The file name of the attachment, from its title and the sniffed type.
     *
     * @since 1.0.0
     *
     * @param string $title     Attachment title.
     * @param string $extension File extension.
     *
     * @return string File name.
     */
    private function file_name( string $title, string $extension ): string {
        $slug = sanitize_title( $title );
        // A title in a non-Latin script becomes percent-encoded bytes, which make a meaningless file name.
        if ( false !== strpos( $slug, '%' ) ) {
            $slug = '';
        }

        return ( '' !== $slug ? substr( $slug, 0, 60 ) : 'ai-image' ) . '.' . $extension;
    }

    /**
     * Load the admin media functions, which REST requests do not load.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function load_media_functions(): void {
        if ( function_exists( 'media_handle_sideload' ) ) {
            return;
        }
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
    }
}
