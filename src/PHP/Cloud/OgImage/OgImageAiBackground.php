<?php
/**
 * AI background image for a post's social image.
 *
 * @package StatuteSeo\Cloud\OgImage
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\OgImage;

use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\ApiUrl;
use StatuteSeo\Cloud\CloudContext;
use StatuteSeo\Writing\ImageSideloader;
use StatuteSeo\Writing\PostLanguage;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Makes one AI scene image from the post and keeps it as the post's social image background.
 *
 * Runs only when the author clicks "Make a background image": it costs the
 * AI image price (2 credits). Statute Cloud writes a visual brief from the
 * post context (title, focus keyword, excerpt, post type) and makes a 16:9
 * scene without text (`POST /v1/images/generate`, mode `scene`); the alt text
 * is in the post language. The image is added to the Media Library and kept
 * as `_statute_seo_social_background` ({@see OgImageBackground}), so every
 * later render reuses it for free. Statute Cloud crops it to 1.91:1 when it
 * draws the social image.
 *
 * @since 1.0.0
 */
final class OgImageAiBackground {

    /**
     * Longest excerpt sent as context, in characters.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const MAX_EXCERPT = 600;

    /**
     * Words taken from the content when the post has no excerpt.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const EXCERPT_WORDS = 80;

    /**
     * Seconds a post's background request blocks another one, longer than the image wait.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const LOCK_SECONDS = 150;

    /**
     * Statute Cloud API client.
     *
     * @since 1.0.0
     *
     * @var ApiClient
     */
    private ApiClient $api;

    /**
     * Media Library sideloader of generated images.
     *
     * @since 1.0.0
     *
     * @var ImageSideloader
     */
    private ImageSideloader $sideloader;

    /**
     * Per-post background choice.
     *
     * @since 1.0.0
     *
     * @var OgImageBackground
     */
    private OgImageBackground $background;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param ApiClient         $api        Statute Cloud API client.
     * @param ImageSideloader   $sideloader Media Library sideloader of generated images.
     * @param OgImageBackground $background Per-post background choice.
     */
    public function __construct( ApiClient $api, ImageSideloader $sideloader, OgImageBackground $background ) {
        $this->api        = $api;
        $this->sideloader = $sideloader;
        $this->background = $background;
    }

    /**
     * Make the AI background of a post, keep it and choose it.
     *
     * Credits are spent on Statute Cloud, so the cached balance is forgotten.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array{attachment_id: int, url: string}|WP_Error The new background, or the error.
     */
    public function make( int $post_id ): array|WP_Error {
        $post = get_post( $post_id );
        if ( ! $post instanceof WP_Post ) {
            return new WP_Error( 'og_image_no_post', __( 'Post not found.', 'statute-seo' ), array( 'status' => 404 ) );
        }
        $title = OgImageRequestBuilder::plain( (string) $post->post_title );
        if ( '' === $title ) {
            return new WP_Error( 'og_image_no_title', __( 'Give the post a title and save it before making a background image.', 'statute-seo' ), array( 'status' => 422 ) );
        }

        // A second click while the first image is made would pay twice.
        $lock = 'statute_seo_og_background_' . $post_id;
        if ( get_transient( $lock ) ) {
            return new WP_Error( 'og_background_busy', __( 'A background image for this post is already being made. Wait for it to finish.', 'statute-seo' ), array( 'status' => 409 ) );
        }
        set_transient( $lock, 1, self::LOCK_SECONDS );
        try {
            return $this->generate( $post, $title );
        } finally {
            delete_transient( $lock );
        }
    }

    /**
     * Ask Statute Cloud for the background image and keep it.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post  Post.
     * @param string  $title Plain post title.
     *
     * @return array{attachment_id: int, url: string}|WP_Error The new background, or the error.
     */
    private function generate( WP_Post $post, string $title ): array|WP_Error {
        $post_id  = (int) $post->ID;
        $response = $this->api->generate_images(
            array(
                'context'      => $this->context( $post, $title ),
                'mode'         => 'scene',
                'style'        => 'photo',
                'aspect_ratio' => '16:9',
                'count'        => 1,
                'language'     => ( new PostLanguage() )->code( $post_id ),
            )
        );
        CloudContext::forget();
        if ( is_wp_error( $response ) ) {
            return $this->explain( $response );
        }

        $image = $this->first_image( $response['images'] ?? array() );
        if ( null === $image ) {
            return new WP_Error( 'image_failed', __( 'Statute Cloud did not return a background image. Try again.', 'statute-seo' ), array( 'status' => 502 ) );
        }

        $attachment_id = $this->sideloader->sideload(
            array(
                'url'     => $image['url'],
                'alt'     => $image['alt'],
                /* translators: %s: post title */
                'title'   => sprintf( __( 'Social image background: %s', 'statute-seo' ), $title ),
                'prompt'  => isset( $response['prompt_used'] ) && is_string( $response['prompt_used'] ) ? sanitize_textarea_field( $response['prompt_used'] ) : $title,
                'post_id' => $post_id,
            )
        );
        if ( is_wp_error( $attachment_id ) ) {
            return $attachment_id;
        }
        $this->background->keep_ai( $post_id, $attachment_id );

        return array(
            'attachment_id' => $attachment_id,
            'url'           => (string) wp_get_attachment_image_url( $attachment_id, 'medium' ),
        );
    }

    /**
     * The post context Statute Cloud writes the visual brief from.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post  Post.
     * @param string  $title Plain post title.
     *
     * @return array<string, string> Context; empty fields are left out.
     */
    private function context( WP_Post $post, string $title ): array {
        $keywords = get_post_meta( (int) $post->ID, '_statute_seo_focus_keywords', true );
        $excerpt  = '' !== trim( (string) $post->post_excerpt )
            ? (string) $post->post_excerpt
            : wp_trim_words( strip_shortcodes( (string) $post->post_content ), self::EXCERPT_WORDS, '' );

        return array_filter(
            array(
                'title'         => $title,
                'focus_keyword' => is_array( $keywords ) && isset( $keywords[0] ) && is_string( $keywords[0] ) ? OgImageRequestBuilder::plain( $keywords[0] ) : '',
                'excerpt'       => mb_substr( OgImageRequestBuilder::plain( $excerpt ), 0, self::MAX_EXCERPT ),
                'post_type'     => (string) $post->post_type,
            )
        );
    }

    /**
     * The first image with a signed download URL on the API host.
     *
     * @since 1.0.0
     *
     * @param mixed $images Raw `images` list.
     *
     * @return array{url: string, alt: string}|null The image, or null when none is usable.
     */
    private function first_image( $images ): ?array {
        foreach ( is_array( $images ) ? $images : array() as $image ) {
            if ( is_array( $image ) && isset( $image['url'] ) && is_string( $image['url'] ) && ApiUrl::is_image_download( $image['url'], $this->api->get_base_url() ) ) {
                return array(
                    'url' => $image['url'],
                    'alt' => isset( $image['alt'] ) && is_string( $image['alt'] ) ? sanitize_text_field( $image['alt'] ) : '',
                );
            }
        }

        return null;
    }

    /**
     * Give the image errors a message that says what to do.
     *
     * Credits, connection and plan errors pass through for CloudErrorMapper.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error from the API client.
     *
     * @return WP_Error The error to answer with.
     */
    private function explain( WP_Error $error ): WP_Error {
        $data     = $error->get_error_data();
        $data     = is_array( $data ) ? $data : array();
        $code     = (string) ( $data['code'] ?? '' );
        $messages = array(
            'image_refused'        => __( 'This post cannot be made into a background image. Choose the featured image or the plain background. No credits were charged.', 'statute-seo' ),
            'image_failed'         => __( 'The background image could not be made this time. Try again.', 'statute-seo' ),
            'image_timeout'        => __( 'The background image took too long to make. Try again. No credits were charged.', 'statute-seo' ),
            'provider_unavailable' => __( 'The image service is busy. Try again in a few minutes.', 'statute-seo' ),
        );
        if ( isset( $messages[ $code ] ) ) {
            return new WP_Error( $code, $messages[ $code ], $data );
        }

        return $error;
    }
}
