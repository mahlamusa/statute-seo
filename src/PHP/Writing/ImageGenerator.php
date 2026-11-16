<?php
/**
 * AI image generation service.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\ApiUrl;
use StatuteSeo\Cloud\CloudContext;
use StatuteSeo\Cloud\RetryAfter;
use StatuteSeo\Utils\Sanitizer;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Asks Statute Cloud for image options and saves the run to the history.
 *
 * Request, `POST /v1/images/generate` (site token, `Statute-API-Version: 1`):
 * `{ prompt?, style, aspect_ratio, count, mode, exact, context?, house_style?,
 * language? }`. The context comes from {@see ImageContextBuilder}, the house
 * style from {@see ImageHouseStyle} and the language, for the alt text and
 * the poster text, from {@see PostLanguage}. Statute Cloud first writes a
 * visual brief from them (skipped with `exact`) and answers once the images
 * exist (usually 40 to 60 seconds; the site waits up to 95) with `{ run_id,
 * images: [{ id, url, mime, width, height, bytes, alt, text_check }],
 * expires_at, requested, generated, refused, failed, credits_charged,
 * credit_balance, prompt_used, mode, poster_text }`. `prompt_used` is the
 * brief the images were made from, which the author may edit and send back
 * with `exact`; `text_check` says whether a poster shows its text.
 * Each `url` is signed, on the API host and valid for 15 minutes; nothing is
 * downloaded here. The browser shows the options and sends the one the user
 * picks to {@see ImageSideloader}.
 *
 * Errors the image tools act on get their own codes: `image_refused` (change
 * the prompt; the credits were released), `image_failed` (try again), `image_timeout` (took too long; try again),
 * `provider_unavailable` and `rate_limited` (which says when to try again
 * when Statute Cloud sends `Retry-After`). A Statute Cloud without the
 * images endpoint answers 404, which becomes 501 `images_unavailable`.
 * Credits, connection and plan errors pass through for {@see CloudErrorMapper}.
 *
 * The history keeps the prompt, style, shape, count, mode, exact and the
 * prompt used, the alt texts and the credits charged; never the post
 * context, the image URLs or bytes.
 *
 * @since 1.0.0
 */
class ImageGenerator {

    /**
     * Error code for a Statute Cloud that does not offer AI images yet.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const UNAVAILABLE = 'images_unavailable';

    /**
     * Results of the poster text check: the poster shows its text, may be misspelt, or was not checked.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const TEXT_CHECKS = array( 'match', 'mismatch', 'skipped' );

    /**
     * Statute Cloud API client.
     *
     * @since 1.0.0
     *
     * @var ApiClient
     */
    private ApiClient $api;

    /**
     * Run sanitizer.
     *
     * @since 1.0.0
     *
     * @var RunSanitizer
     */
    private RunSanitizer $sanitizer;

    /**
     * History repository.
     *
     * @since 1.0.0
     *
     * @var HistoryRepository
     */
    private HistoryRepository $history;

    /**
     * House style reader.
     *
     * @since 1.0.0
     *
     * @var ImageHouseStyle
     */
    private ImageHouseStyle $house_style;

    /**
     * Post language resolver.
     *
     * @since 1.0.0
     *
     * @var PostLanguage
     */
    private PostLanguage $language;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param ApiClient         $api         Statute Cloud API client.
     * @param RunSanitizer      $sanitizer   Run sanitizer.
     * @param HistoryRepository $history     History repository.
     * @param ImageHouseStyle   $house_style House style reader.
     * @param PostLanguage      $language    Post language resolver.
     */
    public function __construct( ApiClient $api, RunSanitizer $sanitizer, HistoryRepository $history, ImageHouseStyle $house_style, PostLanguage $language ) {
        $this->api         = $api;
        $this->sanitizer   = $sanitizer;
        $this->history     = $history;
        $this->house_style = $house_style;
        $this->language    = $language;
    }

    /**
     * Generate image options.
     *
     * Credits are spent on Statute Cloud, so the cached balance is forgotten.
     *
     * @since 1.0.0
     *
     * @param array{prompt: string, style: string, aspect_ratio: string, count: int, mode: string, exact: bool, context: array<string, mixed>, post_id: int} $request Clean request from {@see ImageGenerateRequest::clean()}.
     * @param int                                                                                                                                            $user_id User who generates.
     *
     * @return array<string, mixed>|WP_Error `{ run_id, images, expires_at, requested, generated, refused, failed, credits_charged, credit_balance, prompt_used, mode, poster_text, history_id }`, or the error.
     */
    public function generate( array $request, int $user_id ): array|WP_Error {
        $response = $this->api->generate_images( $this->body( $request ) );
        CloudContext::forget();
        if ( is_wp_error( $response ) ) {
            return $this->error( $response );
        }

        $images      = $this->images( $response['images'] ?? array() );
        $run_id      = isset( $response['run_id'] ) && is_string( $response['run_id'] ) ? $response['run_id'] : '';
        $credits     = $this->number( $response['credits_charged'] ?? null );
        $prompt_used = isset( $response['prompt_used'] ) && is_string( $response['prompt_used'] ) ? Sanitizer::truncate( sanitize_textarea_field( $response['prompt_used'] ), ImageGenerateRequest::PROMPT_MAX ) : '';
        $mode        = isset( $response['mode'] ) && in_array( $response['mode'], ImageGenerateRequest::MODES, true ) ? $response['mode'] : $request['mode'];

        $history_id = $this->history->save(
            $this->sanitizer->clean(
                array(
                    'cloud_run_id' => $run_id,
                    'kind'         => 'image',
                    'tool'         => 'image',
                    'post_id'      => $request['post_id'],
                    'input'        => array(
                        'prompt'       => $request['prompt'],
                        'style'        => $request['style'],
                        'aspect_ratio' => $request['aspect_ratio'],
                        'count'        => $request['count'],
                        'mode'         => $request['mode'],
                        'exact'        => $request['exact'],
                        'prompt_used'  => $prompt_used,
                    ),
                    'output'       => implode( "\n", array_column( $images, 'alt' ) ),
                    'credits'      => $credits ?? 0,
                    'status'       => 'done',
                ),
                $user_id
            )
        );

        // Saved first: Statute Cloud charged for what it made, even when none of it can be shown here.
        if ( array() === $images ) {
            return new WP_Error( 'image_failed', __( 'Statute Cloud did not return any usable images. Try again.', 'statute-seo' ), array( 'status' => 502 ) );
        }

        return array(
            'run_id'          => $run_id,
            'images'          => $images,
            'expires_at'      => isset( $response['expires_at'] ) && is_string( $response['expires_at'] ) ? $response['expires_at'] : '',
            'requested'       => $this->number( $response['requested'] ?? null ) ?? $request['count'],
            'generated'       => $this->number( $response['generated'] ?? null ) ?? count( $images ),
            'refused'         => $this->number( $response['refused'] ?? null ) ?? 0,
            'failed'          => $this->number( $response['failed'] ?? null ) ?? 0,
            'credits_charged' => $credits,
            'credit_balance'  => $this->number( $response['credit_balance'] ?? null ),
            'prompt_used'     => $prompt_used,
            'mode'            => $mode,
            'poster_text'     => isset( $response['poster_text'] ) && is_string( $response['poster_text'] ) && '' !== $response['poster_text'] ? sanitize_text_field( $response['poster_text'] ) : null,
            'history_id'      => $history_id,
        );
    }

    /**
     * The request body for Statute Cloud.
     *
     * Empty optional fields are left out, and a language Statute Cloud would
     * refuse is left to its default.
     *
     * @since 1.0.0
     *
     * @param array{prompt: string, style: string, aspect_ratio: string, count: int, mode: string, exact: bool, context: array<string, mixed>, post_id: int} $request Clean request.
     *
     * @return array<string, mixed> Body.
     */
    private function body( array $request ): array {
        $language = $this->language->code( $request['post_id'] );

        return array_filter(
            array(
                'prompt'       => $request['prompt'],
                'style'        => $request['style'],
                'aspect_ratio' => $request['aspect_ratio'],
                'count'        => $request['count'],
                'mode'         => $request['mode'],
                'exact'        => $request['exact'],
                'context'      => $request['context'],
                'house_style'  => $this->house_style->payload(),
                'language'     => 1 === preg_match( '/^[a-z]{2,3}$/', $language ) ? $language : '',
            ),
            static function ( $value ) {
                return '' !== $value && array() !== $value;
            }
        );
    }

    /**
     * The options with a usable ID and a signed image download URL on the API host.
     *
     * @since 1.0.0
     *
     * @param mixed $images Raw `images` list.
     *
     * @return array<int, array{id: string, url: string, mime: string, width: int, height: int, alt: string, text_check: string|null}> Options; `text_check` is null for a scene.
     */
    private function images( $images ): array {
        $base  = $this->api->get_base_url();
        $clean = array();
        foreach ( is_array( $images ) ? $images : array() as $image ) {
            if ( ! is_array( $image ) || ! isset( $image['id'], $image['url'] ) || ! is_string( $image['id'] ) || ! is_string( $image['url'] ) || ! ApiUrl::is_image_download( $image['url'], $base ) ) {
                continue;
            }
            $clean[] = array(
                'id'         => $image['id'],
                'url'        => $image['url'],
                'mime'       => isset( $image['mime'] ) && is_string( $image['mime'] ) ? $image['mime'] : '',
                'width'      => $this->number( $image['width'] ?? null ) ?? 0,
                'height'     => $this->number( $image['height'] ?? null ) ?? 0,
                'alt'        => isset( $image['alt'] ) && is_string( $image['alt'] ) ? Sanitizer::truncate( sanitize_text_field( $image['alt'] ), ImageSideloadRequest::ALT_MAX ) : '',
                'text_check' => isset( $image['text_check'] ) && in_array( $image['text_check'], self::TEXT_CHECKS, true ) ? $image['text_check'] : null,
            );
        }

        return array_slice( $clean, 0, ImageGenerateRequest::COUNT_MAX );
    }

    /**
     * Give the image errors their own codes and messages.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error from the API client.
     *
     * @return WP_Error The error to answer with.
     */
    private function error( WP_Error $error ): WP_Error {
        $data   = $error->get_error_data();
        $data   = is_array( $data ) ? $data : array();
        $status = (int) ( $data['status'] ?? 0 );
        $code   = (string) ( $data['code'] ?? '' );

        if ( 404 === $status && 'image_not_found' !== $code ) {
            return new WP_Error( self::UNAVAILABLE, __( 'AI images are not available on Statute Cloud yet.', 'statute-seo' ), array( 'status' => 501 ) );
        }

        $messages    = array(
            'image_refused'        => __( 'This prompt cannot be made into an image, for example because it names a real person or a brand. Change the prompt and try again. No credits were charged.', 'statute-seo' ),
            'image_failed'         => __( 'The images could not be made this time. Try again.', 'statute-seo' ),
            'image_timeout'        => __( 'The image took too long to make. Try again. No credits were charged.', 'statute-seo' ),
            'provider_unavailable' => __( 'The image service is busy. Try again in a few minutes.', 'statute-seo' ),
            'rate_limited'         => __( 'Too many images were requested in a short time. Wait a minute and try again.', 'statute-seo' ),
        );
        $retry_after = RetryAfter::seconds( $error );
        if ( 'rate_limited' === $code && $retry_after > 0 ) {
            $messages[ $code ] = __( 'Too many images were requested in a short time.', 'statute-seo' ) . ' ' . RetryAfter::sentence( $retry_after );
        }
        if ( isset( $messages[ $code ] ) ) {
            return new WP_Error( $code, $messages[ $code ], array( 'status' => $status > 0 ? $status : 502 ) );
        }

        return $error;
    }

    /**
     * A non-negative whole number.
     *
     * @since 1.0.0
     *
     * @param mixed $value Raw value.
     *
     * @return int|null The number, or null when the value is not numeric.
     */
    private function number( $value ): ?int {
        return is_numeric( $value ) ? max( 0, (int) $value ) : null;
    }
}
