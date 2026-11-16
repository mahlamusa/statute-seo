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
 * Renders a post's branded social image again, and settles its queued renders.
 *
 * Renders are free. Statute Cloud answers at once: with the image when it
 * rendered the same inputs before, otherwise with a queued job whose result
 * arrives by the `og_image` webhook ({@see self::complete_job()}) or from a
 * status poll ({@see self::check()}), whichever comes first; the job claim
 * lets only one of them settle it.
 *
 * Asks for the re-render of the automatic re-render ({@see self::generate()}),
 * with the post's saved background and template. It is saved into the Media
 * Library at once and replaces the post's Facebook and Twitter images only
 * where they hold a generated social image ({@see OgImageFields}); an image
 * the owner set is kept.
 *
 * Also settles every queued `og_image` job of a post, the previews of
 * OgImagePreviewService included: one job can be both the preview and the
 * re-render, because Statute Cloud answers an identical request with the
 * same job.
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
     * Per-post template choice.
     *
     * @since 1.0.0
     *
     * @var OgImageTemplate
     */
    private OgImageTemplate $template;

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
     * @param OgImageTemplate       $template   Per-post template choice.
     */
    public function __construct( ApiClient $api, OgImageRequestBuilder $builder, OgImageDefaults $defaults, OgImageMediaImporter $importer, OgImageBackground $background, OgImageFields $fields, OgImageTemplate $template ) {
        $this->api        = $api;
        $this->builder    = $builder;
        $this->defaults   = $defaults;
        $this->importer   = $importer;
        $this->background = $background;
        $this->fields     = $fields;
        $this->template   = $template;
    }

    /**
     * The service wired to the plugin API client.
     *
     * @since 1.0.0
     *
     * @return self Service.
     */
    public static function make(): self {
        $defaults = new OgImageDefaults();

        return new self(
            Plugin::get_instance()->get_cloud_api(),
            new OgImageRequestBuilder(),
            $defaults,
            new OgImageMediaImporter(),
            new OgImageBackground(),
            new OgImageFields(),
            new OgImageTemplate( $defaults )
        );
    }

    /**
     * Render the social image of a post again with its saved background and template, and use it.
     *
     * Used by the automatic re-render, which only runs for a post whose
     * Facebook or Twitter image is a generated social image.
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
            return self::no_post();
        }

        $body = $this->body( $post );
        if ( '' === $body['title'] ) {
            return self::no_title();
        }
        $hash = self::hash( $body );

        $result = $this->api->og_image_generate( $body );
        if ( is_wp_error( $result ) ) {
            $error = OgImageErrors::explain( $result );
            if ( self::is_permanent( $result ) ) {
                OgImageStatus::failed( $post_id, $error->get_error_message(), $hash );
            }
            return $error;
        }

        if ( isset( $result['url'] ) && is_string( $result['url'] ) ) {
            return $this->finish( $post, $hash, $result['url'] );
        }

        $job_id = self::job_id( $result );
        if ( '' === $job_id ) {
            return self::no_image();
        }

        // Recorded before the pending job, so a webhook that arrives at once finds the render it belongs to.
        OgImageStatus::queued( $post_id, $job_id, $hash );

        return self::track( $post_id, $job_id, $result );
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
        $this->poll( $status['job_id'], $post_id );

        return OgImageStatus::get( $post_id );
    }

    /**
     * Ask Statute Cloud for the status of a queued job and settle it when it is done.
     *
     * Skipped while a result webhook of the same job is being applied.
     *
     * @since 1.0.0
     *
     * @param string $job_id  Job ID.
     * @param int    $post_id Post ID.
     *
     * @return void
     */
    public function poll( string $job_id, int $post_id ): void {
        $claim = JobClaim::claim( $job_id );
        if ( null === $claim ) {
            return;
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
    }

    /**
     * Record a finished render: show a preview, or save the image of a re-render.
     *
     * Called by the `og_image` webhook and by a status poll. Statute Cloud
     * answers an identical request with the same job, so one job can finish
     * both the preview and the re-render of a post. A job that is neither the
     * post's queued preview nor its queued re-render changes nothing.
     *
     * @since 1.0.0
     *
     * @param string $job_id  Job ID.
     * @param int    $post_id Post ID.
     * @param string $url     Image URL Statute Cloud returned.
     *
     * @return bool False when the image of a re-render could not be saved.
     */
    public function complete_job( string $job_id, int $post_id, string $url ): bool {
        $preview = OgImagePreview::get( $post_id );
        if ( null !== $preview && OgImagePreview::QUEUED === $preview['status'] && $job_id === $preview['job_id'] ) {
            PendingJobs::delete( $job_id );
            if ( self::is_https( $url ) ) {
                OgImagePreview::ready( $post_id, $url, $preview['hash'], $preview['background'], $preview['template'], $preview['image_id'] );
            } else {
                OgImagePreview::failed( $post_id, self::no_image()->get_error_message() );
            }
        }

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
     * A job that is neither the post's queued preview nor its queued re-render changes nothing.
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
        $message = OgImageErrors::message( $code );
        $message = '' !== $message ? $message : OgImageErrors::message( 'render_failed' );

        $preview = OgImagePreview::get( $post_id );
        if ( null !== $preview && OgImagePreview::QUEUED === $preview['status'] && $job_id === $preview['job_id'] ) {
            PendingJobs::delete( $job_id );
            OgImagePreview::failed( $post_id, $message );
        }

        $status = OgImageStatus::get( $post_id );
        if ( null === $status || OgImageStatus::QUEUED !== $status['status'] || $job_id !== $status['job_id'] ) {
            return;
        }
        PendingJobs::delete( $job_id );

        OgImageStatus::failed(
            $post_id,
            $message,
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
     * Record a queued job as pending and answer with it.
     *
     * @since 1.0.0
     *
     * @param int                  $post_id Post ID.
     * @param string               $job_id  Job ID.
     * @param array<string, mixed> $result  Statute Cloud answer.
     *
     * @return array{status: string, job_id: string, eta_seconds: int} The queued render.
     */
    public static function track( int $post_id, string $job_id, array $result ): array {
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
     * The render request of a post, with its saved background and template.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post Post.
     *
     * @return array<string, mixed> Request body.
     */
    private function body( WP_Post $post ): array {
        $post_id  = (int) $post->ID;
        $image_id = $this->background->attachment_id( $post_id, $this->background->choice( $post_id ) );

        return $this->builder->build( $post, $this->defaults->get(), $image_id, $this->template->choice( $post_id, $image_id > 0 ) );
    }

    /**
     * The job ID of a queued render.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $result Statute Cloud answer.
     *
     * @return string Job ID, or an empty string when there is none.
     */
    public static function job_id( array $result ): string {
        return isset( $result['job_id'] ) && is_string( $result['job_id'] ) ? $result['job_id'] : '';
    }

    /**
     * Whether a cloud error refuses the request for good.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Cloud error.
     *
     * @return bool True for a code in OgImageErrors::PERMANENT.
     */
    private static function is_permanent( WP_Error $error ): bool {
        $data = $error->get_error_data();

        return in_array( is_array( $data ) ? (string) ( $data['code'] ?? '' ) : '', OgImageErrors::PERMANENT, true );
    }

    /**
     * Whether an image URL is https, the only kind the panel shows and the importer downloads.
     *
     * @since 1.0.0
     *
     * @param string $url Image URL.
     *
     * @return bool True for an https URL.
     */
    public static function is_https( string $url ): bool {
        return 1 === preg_match( '#^https://#i', $url );
    }

    /**
     * Error for a post that does not exist.
     *
     * @since 1.0.0
     *
     * @return WP_Error 404 error.
     */
    public static function no_post(): WP_Error {
        return new WP_Error( 'og_image_no_post', __( 'Post not found.', 'statute-seo' ), array( 'status' => 404 ) );
    }

    /**
     * Error for a post without a title.
     *
     * @since 1.0.0
     *
     * @return WP_Error 422 error.
     */
    public static function no_title(): WP_Error {
        return new WP_Error( 'og_image_no_title', __( 'Give the post a title and save it before creating a social image.', 'statute-seo' ), array( 'status' => 422 ) );
    }

    /**
     * Error for an answer without an image or a job.
     *
     * @since 1.0.0
     *
     * @return WP_Error 502 error.
     */
    public static function no_image(): WP_Error {
        return new WP_Error( 'og_image_invalid_response', __( 'Statute Cloud did not return an image.', 'statute-seo' ), array( 'status' => 502 ) );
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
    public static function hash( array $body ): string {
        return md5( (string) wp_json_encode( $body ) );
    }
}
