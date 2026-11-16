<?php
/**
 * AI image generation request validator.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Checks what the browser asks to generate before it goes to Statute Cloud.
 *
 * Mirrors the limits Statute Cloud applies, so a bad request fails here
 * without a cloud call: one of the styles and aspect ratios, 1 to 4
 * options, the mode (`scene`, the default, or `poster`) and whether to use
 * the description exactly. The description is optional when the context
 * has a title, 3 to 2000 characters when given, and required with `exact`.
 * The post the images are for is optional; when given, the user must be
 * able to edit it, and {@see ImageContextBuilder} adds what the post is
 * about to the fields the browser sent in `context`. With `exact` no
 * context is sent: Statute Cloud draws the description as it is.
 *
 * @since 1.0.0
 */
class ImageGenerateRequest {

    /**
     * Image styles Statute Cloud offers.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const STYLES = array( 'photo', 'illustration', 'flat', '3d', 'watercolour' );

    /**
     * Aspect ratios Statute Cloud offers.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const ASPECT_RATIOS = array( '16:9', '4:3', '1:1', '9:16' );

    /**
     * Shortest prompt, in characters.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const PROMPT_MIN = 3;

    /**
     * Longest prompt, in characters.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const PROMPT_MAX = 2000;

    /**
     * Most options per request.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const COUNT_MAX = 4;

    /**
     * Image modes: a scene with no text, or a designed title poster.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const MODES = array( 'scene', 'poster' );

    /**
     * Context builder.
     *
     * @since 1.0.0
     *
     * @var ImageContextBuilder
     */
    private ImageContextBuilder $contexts;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param ImageContextBuilder $contexts Context builder.
     */
    public function __construct( ImageContextBuilder $contexts ) {
        $this->contexts = $contexts;
    }

    /**
     * Clean a generation request.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $params Request parameters: prompt, style, aspect_ratio, count, mode, exact, context and post_id; all but style and aspect_ratio optional.
     *
     * @return array{prompt: string, style: string, aspect_ratio: string, count: int, mode: string, exact: bool, context: array<string, mixed>, post_id: int}|WP_Error Clean request, `invalid_image_request` (400) or `rest_forbidden` (403) for a post the user cannot edit.
     */
    public function clean( array $params ): array|WP_Error {
        $raw    = isset( $params['prompt'] ) && is_string( $params['prompt'] ) ? trim( $params['prompt'] ) : '';
        $prompt = self::prompt( $raw );
        $style  = $params['style'] ?? '';
        $aspect = $params['aspect_ratio'] ?? '';
        $count  = $params['count'] ?? 1;
        $mode   = $params['mode'] ?? self::MODES[0];
        $exact  = $params['exact'] ?? false;

        if ( ( '' !== $raw && '' === $prompt )
            || ! in_array( $style, self::STYLES, true )
            || ! in_array( $aspect, self::ASPECT_RATIOS, true )
            || ! is_numeric( $count ) || (int) $count < 1 || (int) $count > self::COUNT_MAX
            || ! in_array( $mode, self::MODES, true )
            || ! is_bool( $exact )
            || ( $exact && '' === $prompt )
            || ( isset( $params['context'] ) && ! is_array( $params['context'] ) )
        ) {
            return self::invalid();
        }

        $post_id = self::post_id( $params['post_id'] ?? 0 );
        if ( is_wp_error( $post_id ) ) {
            return $post_id;
        }

        // Use my words exactly skips the brief, so no post text needs to leave the site.
        $client  = array_intersect_key( (array) ( $params['context'] ?? array() ), ImageContextBuilder::CLIENT_FIELDS );
        $context = $exact ? array() : $this->contexts->build( $client, $post_id );
        if ( '' === $prompt && empty( $context['title'] ) ) {
            return self::invalid();
        }

        return array(
            'prompt'       => $prompt,
            'style'        => $style,
            'aspect_ratio' => $aspect,
            'count'        => (int) $count,
            'mode'         => $mode,
            'exact'        => $exact,
            'context'      => $context,
            'post_id'      => $post_id,
        );
    }

    /**
     * The error for a request that cannot be sent.
     *
     * @since 1.0.0
     *
     * @return WP_Error `invalid_image_request` (400).
     */
    private static function invalid(): WP_Error {
        return new WP_Error( 'invalid_image_request', __( 'Describe the image in 3 to 2000 characters, or give the post a title, and pick a style, a shape and 1 to 4 options. Use my words exactly needs a description.', 'statute-seo' ), array( 'status' => 400 ) );
    }

    /**
     * A clean prompt.
     *
     * @since 1.0.0
     *
     * @param mixed $value Raw prompt.
     *
     * @return string Prompt, or an empty string when it is not 3 to 2000 characters.
     */
    public static function prompt( $value ): string {
        $prompt = is_string( $value ) ? sanitize_textarea_field( $value ) : '';
        $length = mb_strlen( $prompt );

        return $length >= self::PROMPT_MIN && $length <= self::PROMPT_MAX ? $prompt : '';
    }

    /**
     * The post an image is for, which the user must be able to edit.
     *
     * @since 1.0.0
     *
     * @param mixed $value Raw post ID; 0 or missing for none.
     *
     * @return int|WP_Error Post ID or 0, or `rest_forbidden` (403) when the user cannot edit the post.
     */
    public static function post_id( $value ): int|WP_Error {
        $post_id = is_numeric( $value ) ? max( 0, (int) $value ) : 0;
        if ( $post_id > 0 && ! current_user_can( 'edit_post', $post_id ) ) {
            return new WP_Error( 'rest_forbidden', __( 'You cannot add images to this post.', 'statute-seo' ), array( 'status' => 403 ) );
        }

        return $post_id;
    }
}
