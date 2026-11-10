<?php
/**
 * Social image generation.
 *
 * @package StatuteSeo\Cloud\OgImage
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\OgImage;

use StatuteSeo\Cloud\ApiClient;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Generates a branded social image for a post and saves it into the Media Library.
 *
 * Statute Cloud renders the image synchronously. When the render runs long
 * it answers `status: rendering` and keeps working in the background; the
 * caller sends the same request again after `retry_after` seconds and gets
 * the finished image. The image is not set on the post here: the user picks
 * whether it becomes the Facebook or the Twitter image.
 *
 * @since 1.0.0
 */
class OgImageService {

    /**
     * Status: the image is in the Media Library.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const READY = 'ready';

    /**
     * Status: Statute Cloud is still rendering; ask again later.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const RENDERING = 'rendering';

    /**
     * Seconds to wait before asking again for a render still running.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const RETRY_AFTER = 10;

    /**
     * Statute Cloud API client.
     *
     * @since 1.0.0
     *
     * @var ApiClient
     */
    private ApiClient $api;

    /**
     * Request builder.
     *
     * @since 1.0.0
     *
     * @var OgImageRequestBuilder
     */
    private OgImageRequestBuilder $builder;

    /**
     * Site defaults.
     *
     * @since 1.0.0
     *
     * @var OgImageDefaults
     */
    private OgImageDefaults $defaults;

    /**
     * Media Library importer.
     *
     * @since 1.0.0
     *
     * @var OgImageMediaImporter
     */
    private OgImageMediaImporter $importer;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param ApiClient             $api      Statute Cloud API client.
     * @param OgImageRequestBuilder $builder  Request builder.
     * @param OgImageDefaults       $defaults Site defaults.
     * @param OgImageMediaImporter  $importer Media Library importer.
     */
    public function __construct( ApiClient $api, OgImageRequestBuilder $builder, OgImageDefaults $defaults, OgImageMediaImporter $importer ) {
        $this->api      = $api;
        $this->builder  = $builder;
        $this->defaults = $defaults;
        $this->importer = $importer;
    }

    /**
     * Generate the social image of a post.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array{status: string, retry_after?: int, attachment_id?: int, url?: string, width?: int, height?: int}|WP_Error
     *         `ready` with the attachment, `rendering` with `retry_after`, or an error (cloud errors keep their status for CloudErrorMapper).
     */
    public function generate( int $post_id ): array|WP_Error {
        $post = get_post( $post_id );
        if ( ! $post ) {
            return new WP_Error( 'og_image_no_post', __( 'Post not found.', 'statute-seo' ), array( 'status' => 404 ) );
        }

        $body = $this->builder->build( $post, $this->defaults->get() );
        if ( '' === $body['title'] ) {
            return new WP_Error( 'og_image_no_title', __( 'Give the post a title and save it before generating a social image.', 'statute-seo' ), array( 'status' => 422 ) );
        }

        $result = $this->api->og_image_generate( $body );
        if ( is_wp_error( $result ) ) {
            return $this->explain( $result );
        }

        if ( self::RENDERING === ( $result['status'] ?? '' ) ) {
            return array(
                'status'      => self::RENDERING,
                'retry_after' => self::RETRY_AFTER,
            );
        }

        $imported = $this->importer->import( isset( $result['url'] ) ? (string) $result['url'] : '', $post );
        if ( is_wp_error( $imported ) ) {
            return $imported;
        }

        return array_merge( array( 'status' => self::READY ), $imported );
    }

    /**
     * Replace the cloud message of a missing endpoint, an image fetch failure or a render failure with one that says what to do.
     *
     * A cloud without the social image endpoint answers 404: the tool is not
     * available yet. Statute Cloud fetches the featured image and the logo
     * itself and refuses addresses it cannot reach, for example a local or
     * private site (400 `unsafe_image_url`, 502 `image_fetch_failed`). A
     * failed render answers 502 `render_failed`, or `og_image_failed` for any
     * other failure. ApiClient returns a coded 5xx with the cloud code as the
     * error code, so the cloud code is read from the error data.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error from ApiClient.
     *
     * @return WP_Error `not_available` for a missing endpoint, the same error, or one with a clearer message and the same code and data.
     */
    private function explain( WP_Error $error ): WP_Error {
        $data = $error->get_error_data();
        if ( 'api_error' === $error->get_error_code() && is_array( $data ) && 404 === (int) ( $data['status'] ?? 0 ) ) {
            return new WP_Error( 'not_available', __( 'Social image generation is not available on Statute Cloud yet.', 'statute-seo' ), array( 'status' => 501 ) );
        }

        $code = is_array( $data ) && isset( $data['code'] ) ? (string) $data['code'] : '';
        if ( in_array( $code, array( 'unsafe_image_url', 'image_fetch_failed' ), true ) ) {
            $message = __( 'Statute Cloud could not fetch the featured image or logo. They must be publicly reachable from the internet, which a local or private site is not.', 'statute-seo' );
        } elseif ( in_array( $code, array( 'render_failed', 'og_image_failed' ), true ) ) {
            $message = __( 'Statute Cloud could not render the social image. Try again in a moment.', 'statute-seo' );
        } else {
            return $error;
        }

        return new WP_Error( $error->get_error_code(), $message, $data );
    }
}
