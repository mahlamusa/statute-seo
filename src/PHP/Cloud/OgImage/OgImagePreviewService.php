<?php
/**
 * Social image previews.
 *
 * @package StatuteSeo\Cloud\OgImage
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\OgImage;

use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Plugin;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Previews a post's social image before the author uses or discards it.
 *
 * A preview is asked for in the Social tab of the SEO panel with a
 * background and template, and shown from its Statute Cloud URL
 * ({@see OgImagePreview}). It changes nothing until the author uses it: then
 * it is saved into the Media Library, set as the Facebook and Twitter image,
 * and its background and template (and a new AI background it is drawn over)
 * become the post's, so the automatic re-render keeps that design. Discarding
 * it drops it and leaves the post as it was.
 *
 * Renders are free. A queued preview's result is settled by OgImageService,
 * which settles every `og_image` job of a post.
 *
 * @since 1.0.0
 */
class OgImagePreviewService {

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
     * Settles queued jobs.
     *
     * @since 1.0.0
     *
     * @var OgImageService
     */
    private OgImageService $jobs;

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
     * @param OgImageService        $jobs       Settles queued jobs.
     */
    public function __construct( ApiClient $api, OgImageRequestBuilder $builder, OgImageDefaults $defaults, OgImageMediaImporter $importer, OgImageBackground $background, OgImageFields $fields, OgImageTemplate $template, OgImageService $jobs ) {
        $this->api        = $api;
        $this->builder    = $builder;
        $this->defaults   = $defaults;
        $this->importer   = $importer;
        $this->background = $background;
        $this->fields     = $fields;
        $this->template   = $template;
        $this->jobs       = $jobs;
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
            new OgImageTemplate( $defaults ),
            OgImageService::make()
        );
    }

    /**
     * Ask for a preview of the social image of a post over a background and with a template.
     *
     * Nothing is saved for the post but the preview itself: not the
     * background or template, not the image in the Media Library, not the
     * Facebook or Twitter image. An AI background preview is drawn over the
     * newest AI background. A template that does not fit the background
     * (`overlay` without a background image) is replaced by the default.
     *
     * @since 1.0.0
     *
     * @param int    $post_id    Post ID.
     * @param string $background One of OgImageBackground::CHOICES.
     * @param string $template   One of OgImageTemplate::CHOICES.
     *
     * @return array<string, mixed>|WP_Error `{status: ready, url, background, template}` for an image Statute Cloud had,
     *         `{status: queued, job_id, eta_seconds}` for a queued render, or an error (cloud errors keep their status
     *         for CloudErrorMapper).
     */
    public function preview( int $post_id, string $background, string $template ): array|WP_Error {
        $post = get_post( $post_id );
        if ( ! $post instanceof WP_Post ) {
            return OgImageService::no_post();
        }

        $image_id = $this->background->preview_attachment_id( $post_id, $background );
        $template = $this->template->resolve( $template, $image_id > 0 );
        $body     = $this->builder->build( $post, $this->defaults->get(), $image_id, $template );
        if ( '' === $body['title'] ) {
            return OgImageService::no_title();
        }
        $hash = OgImageService::hash( $body );

        $result = $this->api->og_image_generate( $body );
        if ( is_wp_error( $result ) ) {
            $error = OgImageErrors::explain( $result );
            OgImagePreview::failed( $post_id, $error->get_error_message() );
            return $error;
        }

        if ( isset( $result['url'] ) && is_string( $result['url'] ) ) {
            if ( ! OgImageService::is_https( $result['url'] ) ) {
                return OgImageService::no_image();
            }
            OgImagePreview::ready( $post_id, $result['url'], $hash, $background, $template, $image_id );
            return array(
                'status'     => OgImageService::READY,
                'url'        => $result['url'],
                'background' => $background,
                'template'   => $template,
            );
        }

        $job_id = OgImageService::job_id( $result );
        if ( '' === $job_id ) {
            return OgImageService::no_image();
        }

        // Recorded before the pending job, so a webhook that arrives at once finds the preview it belongs to.
        OgImagePreview::queued( $post_id, $job_id, $hash, $background, $template, $image_id );

        return OgImageService::track( $post_id, $job_id, $result );
    }

    /**
     * Ask Statute Cloud how a queued preview of a post is doing, and record it once it is done.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array{status: string, job_id: string, hash: string, url: string, background: string, template: string, image_id: int, message: string}|null The preview, or null when there is none.
     */
    public function check( int $post_id ): ?array {
        $preview = OgImagePreview::get( $post_id );
        if ( null === $preview || OgImagePreview::QUEUED !== $preview['status'] ) {
            return $preview;
        }
        $this->jobs->poll( $preview['job_id'], $post_id );

        return OgImagePreview::get( $post_id );
    }

    /**
     * Use the preview of a post: save it into the Media Library and set it as the Facebook and Twitter image.
     *
     * The background, template and AI background it was drawn with become
     * the post's. A preview that cannot be saved (Statute Cloud may no longer
     * have it) is marked failed, so the panel asks for a new one.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array<string, mixed>|WP_Error `{status: ready, attachment_id, url, width, height, applied}`, a 409 error
     *         when no preview is ready, or the import error.
     */
    public function use_preview( int $post_id ): array|WP_Error {
        $post = get_post( $post_id );
        if ( ! $post instanceof WP_Post ) {
            return OgImageService::no_post();
        }
        $preview = OgImagePreview::get( $post_id );
        if ( null === $preview || OgImagePreview::READY !== $preview['status'] ) {
            return new WP_Error( 'og_image_no_preview', __( 'There is no social image to use yet. Create one first.', 'statute-seo' ), array( 'status' => 409 ) );
        }

        $image = $this->importer->import( $preview['url'], $post );
        if ( is_wp_error( $image ) ) {
            $message = __( 'The preview could not be saved into the Media Library; it may no longer be available. Create the social image again.', 'statute-seo' );
            OgImagePreview::failed( $post_id, $message );
            return new WP_Error( $image->get_error_code(), $message, array( 'status' => 502 ) );
        }

        if ( OgImageBackground::AI === $preview['background'] && $preview['image_id'] > 0 ) {
            $this->background->adopt_ai( $post_id, $preview['image_id'] );
        }
        $this->background->choose( $post_id, $preview['background'] );
        $this->template->choose( $post_id, $preview['template'], $preview['image_id'] > 0 );
        OgImageStatus::completed( $post_id, $preview['hash'], $image );
        OgImagePreview::clear( $post_id );

        return array_merge(
            array( 'status' => OgImageService::READY ),
            $image,
            array( 'applied' => $this->fields->set_all( $post_id, $image['attachment_id'], $image['url'] ) )
        );
    }

    /**
     * Drop the preview of a post; a queued one's result is then ignored.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return void
     */
    public function discard( int $post_id ): void {
        OgImagePreview::clear( $post_id );
    }
}
