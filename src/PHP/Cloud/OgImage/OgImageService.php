<?php
/**
 * Social image generation.
 *
 * @package StatuteSeo\Cloud\OgImage
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\OgImage;

use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\JobClaim;
use StatuteSeo\Cloud\PendingJobs;
use StatuteSeo\Plugin;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Asks Statute Cloud for a post's branded social image and saves it into the Media Library.
 *
 * Renders are free. Statute Cloud answers at once: with the image when it
 * rendered the same inputs before, otherwise with a queued job whose result
 * arrives by the `og_image` webhook ({@see self::complete_job()}) or from a
 * status poll ({@see self::check()}), whichever comes first; the job claim
 * lets only one of them import the image.
 *
 * A finished image replaces the post's Facebook and Twitter images only
 * where they hold a generated social image ({@see OgImageFields}); an image
 * the owner set is kept, and the generator offers to set the new one.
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
     * Status: Statute Cloud is rendering the image.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const QUEUED = 'queued';

    /**
     * Job type of a queued render, shared with WebhookReceiver.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const JOB_TYPE = 'og_image';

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
     * Per-post background choice.
     *
     * @since 1.0.0
     *
     * @var OgImageBackground
     */
    private OgImageBackground $background;

    /**
     * The post's Facebook and Twitter image fields.
     *
     * @since 1.0.0
     *
     * @var OgImageFields
     */
    private OgImageFields $fields;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param ApiClient             $api        Statute Cloud API client.
     * @param OgImageRequestBuilder $builder    Request builder.
     * @param OgImageDefaults       $defaults   Site defaults.
     * @param OgImageMediaImporter  $importer   Media Library importer.
     * @param OgImageBackground     $background Per-post background choice.
     * @param OgImageFields         $fields     The post's Facebook and Twitter image fields.
     */
    public function __construct( ApiClient $api, OgImageRequestBuilder $builder, OgImageDefaults $defaults, OgImageMediaImporter $importer, OgImageBackground $background, OgImageFields $fields ) {
        $this->api        = $api;
        $this->builder    = $builder;
        $this->defaults   = $defaults;
        $this->importer   = $importer;
        $this->background = $background;
        $this->fields     = $fields;
    }

    /**
     * The service wired to the plugin API client.
     *
     * @since 1.0.0
     *
     * @return self Service.
     */
    public static function make(): self {
        return new self(
            Plugin::get_instance()->get_cloud_api(),
            new OgImageRequestBuilder(),
            new OgImageDefaults(),
            new OgImageMediaImporter(),
            new OgImageBackground(),
            new OgImageFields()
        );
    }

    /**
     * Ask for the social image of a post, over the background chosen for it.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array<string, mixed>|WP_Error `{status: ready, attachment_id, url, width, height, applied}` for an image
     *         Statute Cloud had, `{status: queued, job_id, eta_seconds}` for a queued render, or an error
     *         (cloud errors keep their status for CloudErrorMapper).
     */
    public function generate( int $post_id ): array|WP_Error {
        $post = get_post( $post_id );
        if ( ! $post instanceof WP_Post ) {
            return new WP_Error( 'og_image_no_post', __( 'Post not found.', 'statute-seo' ), array( 'status' => 404 ) );
        }

        $body = $this->body( $post );
        if ( '' === $body['title'] ) {
            return new WP_Error( 'og_image_no_title', __( 'Give the post a title and save it before creating a social image.', 'statute-seo' ), array( 'status' => 422 ) );
        }
        $hash = self::hash( $body );

        $result = $this->api->og_image_generate( $body );
        if ( is_wp_error( $result ) ) {
            $error = OgImageErrors::explain( $result );
            $data  = $result->get_error_data();
            $code  = is_array( $data ) ? (string) ( $data['code'] ?? '' ) : '';
            if ( in_array( $code, OgImageErrors::PERMANENT, true ) ) {
                OgImageStatus::failed( $post_id, $error->get_error_message(), $hash );
            }
            return $error;
        }

        if ( isset( $result['url'] ) && is_string( $result['url'] ) ) {
            return $this->finish( $post, $hash, $result['url'] );
        }

        $job_id = isset( $result['job_id'] ) && is_string( $result['job_id'] ) ? $result['job_id'] : '';
        if ( '' === $job_id ) {
            return new WP_Error( 'og_image_invalid_response', __( 'Statute Cloud did not return an image.', 'statute-seo' ), array( 'status' => 502 ) );
        }

        // Recorded before the pending job, so a webhook that arrives at once finds the render it belongs to.
        OgImageStatus::queued( $post_id, $job_id, $hash );
        PendingJobs::add(
            $job_id,
            array(
                'post_id' => $post_id,
                'type'    => self::JOB_TYPE,
            )
        );

        return array(
            'status'      => self::QUEUED,
            'job_id'      => $job_id,
            'eta_seconds' => isset( $result['eta_seconds'] ) ? max( 0, (int) $result['eta_seconds'] ) : 0,
        );
    }

    /**
     * Whether anything the social image of a post draws changed since its last render.
     *
     * Covers the title, the background image, the template, the brand
     * colours and logo, and the site name. A request that is queued, or that
     * Statute Cloud refused for good, does not count as a change, so it is
     * not sent again.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return bool True when a render would differ from the last one; false for a post without a title.
     */
    public function changed( int $post_id ): bool {
        $post = get_post( $post_id );
        if ( ! $post instanceof WP_Post ) {
            return false;
        }
        $body = $this->body( $post );
        if ( '' === $body['title'] ) {
            return false;
        }
        $hash   = self::hash( $body );
        $status = OgImageStatus::get( $post_id );

        return OgImageStatus::rendered_hash( $post_id ) !== $hash && ( null === $status || $status['hash'] !== $hash );
    }

    /**
     * Ask Statute Cloud how a queued render of a post is doing, and save the image once it is done.
     *
     * Skipped while a result webhook of the same job is being applied.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array{status: string, job_id: string, hash: string, message: string, attachment_id: int, url: string, at: int}|null The latest render, or null when none ran.
     */
    public function check( int $post_id ): ?array {
        $status = OgImageStatus::get( $post_id );
        if ( null === $status || OgImageStatus::QUEUED !== $status['status'] ) {
            return $status;
        }

        $job_id = $status['job_id'];
        $claim  = JobClaim::claim( $job_id );
        if ( null === $claim ) {
            return $status;
        }
        try {
            $job = $this->api->og_image_job( $job_id );
            if ( is_wp_error( $job ) ) {
                $data = $job->get_error_data();
                if ( is_array( $data ) && 404 === (int) ( $data['status'] ?? 0 ) ) {
                    $this->fail_job( $job_id, $post_id, 'job_failed' );
                }
            } elseif ( 'completed' === ( $job['status'] ?? '' ) ) {
                $this->complete_job( $job_id, $post_id, (string) ( $job['result']['url'] ?? '' ) );
            } elseif ( in_array( $job['status'] ?? '', array( 'failed', 'cancelled' ), true ) ) {
                $this->fail_job( $job_id, $post_id, is_string( $job['error_code'] ?? null ) ? $job['error_code'] : '' );
            }
        } finally {
            JobClaim::release( $job_id, $claim );
        }

        return OgImageStatus::get( $post_id );
    }

    /**
     * Save the image of a finished render.
     *
     * Called by the `og_image` webhook and by a status poll. A job that is
     * not the post's latest queued render changes nothing.
     *
     * @since 1.0.0
     *
     * @param string $job_id  Job ID.
     * @param int    $post_id Post ID.
     * @param string $url     Image URL Statute Cloud returned.
     *
     * @return bool False when the image could not be saved.
     */
    public function complete_job( string $job_id, int $post_id, string $url ): bool {
        $status = OgImageStatus::get( $post_id );
        $post   = get_post( $post_id );
        if ( null === $status || OgImageStatus::QUEUED !== $status['status'] || $job_id !== $status['job_id'] || ! $post instanceof WP_Post ) {
            return true;
        }
        PendingJobs::delete( $job_id );

        $result = $this->finish( $post, $status['hash'], $url );
        if ( is_wp_error( $result ) ) {
            OgImageStatus::failed( $post_id, $result->get_error_message(), '' );
            return false;
        }

        return true;
    }

    /**
     * Record a failed render.
     *
     * A job that is not the post's latest queued render changes nothing.
     *
     * @since 1.0.0
     *
     * @param string $job_id  Job ID.
     * @param int    $post_id Post ID.
     * @param string $code    Statute Cloud error code.
     *
     * @return void
     */
    public function fail_job( string $job_id, int $post_id, string $code ): void {
        $status = OgImageStatus::get( $post_id );
        if ( null === $status || OgImageStatus::QUEUED !== $status['status'] || $job_id !== $status['job_id'] ) {
            return;
        }
        PendingJobs::delete( $job_id );

        $message = OgImageErrors::message( $code );
        OgImageStatus::failed(
            $post_id,
            '' !== $message ? $message : OgImageErrors::message( 'render_failed' ),
            in_array( $code, OgImageErrors::PERMANENT, true ) ? $status['hash'] : ''
        );
    }

    /**
     * Import a rendered image, record it and put it in the fields that hold a generated image.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post Post.
     * @param string  $hash Hash of the render request.
     * @param string  $url  Image URL Statute Cloud returned.
     *
     * @return array<string, mixed>|WP_Error `{status: ready, attachment_id, url, width, height, applied}`, or the import error.
     */
    private function finish( WP_Post $post, string $hash, string $url ): array|WP_Error {
        $image = $this->importer->import( $url, $post );
        if ( is_wp_error( $image ) ) {
            return $image;
        }
        OgImageStatus::completed( (int) $post->ID, $hash, $image );

        return array_merge(
            array( 'status' => self::READY ),
            $image,
            array( 'applied' => $this->fields->replace_generated( (int) $post->ID, $image['attachment_id'], $image['url'] ) )
        );
    }

    /**
     * The render request of a post.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post Post.
     *
     * @return array<string, mixed> Request body.
     */
    private function body( WP_Post $post ): array {
        $choice = $this->background->choice( (int) $post->ID );

        return $this->builder->build( $post, $this->defaults->get(), $this->background->attachment_id( (int) $post->ID, $choice ) );
    }

    /**
     * Hash of a render request.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $body Request body.
     *
     * @return string Hash.
     */
    private static function hash( array $body ): string {
        return md5( (string) wp_json_encode( $body ) );
    }
}
