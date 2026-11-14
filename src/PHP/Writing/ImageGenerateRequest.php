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
 * without a cloud call: a prompt of 3 to 2000 characters, one of the styles
 * and aspect ratios, and 1 to 4 options. The post the images are for is
 * optional; when given, the user must be able to edit it.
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
     * Clean a generation request.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $params Request parameters: prompt, style, aspect_ratio, count and optional post_id.
     *
     * @return array{prompt: string, style: string, aspect_ratio: string, count: int, post_id: int}|WP_Error Clean request, `invalid_image_request` (400) or `rest_forbidden` (403) for a post the user cannot edit.
     */
    public function clean( array $params ): array|WP_Error {
        $prompt = self::prompt( $params['prompt'] ?? '' );
        $style  = $params['style'] ?? '';
        $aspect = $params['aspect_ratio'] ?? '';
        $count  = $params['count'] ?? 0;

        if ( '' === $prompt
            || ! in_array( $style, self::STYLES, true )
            || ! in_array( $aspect, self::ASPECT_RATIOS, true )
            || ! is_numeric( $count ) || (int) $count < 1 || (int) $count > self::COUNT_MAX
        ) {
            return new WP_Error( 'invalid_image_request', __( 'Describe the image in 3 to 2000 characters and pick a style, a shape and 1 to 4 options.', 'statute-seo' ), array( 'status' => 400 ) );
        }

        $post_id = self::post_id( $params['post_id'] ?? 0 );
        if ( is_wp_error( $post_id ) ) {
            return $post_id;
        }

        return array(
            'prompt'       => $prompt,
            'style'        => $style,
            'aspect_ratio' => $aspect,
            'count'        => (int) $count,
            'post_id'      => $post_id,
        );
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
