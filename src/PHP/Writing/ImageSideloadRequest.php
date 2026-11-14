<?php
/**
 * AI image sideload request validator.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use StatuteSeo\Utils\Sanitizer;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Checks the one generated image the user chose before it is downloaded.
 *
 * The browser sends the option it picked: its signed URL, the alt text (as
 * generated or as the user edited it), an optional title, the prompt it was
 * made from and the post it is for. The URL is only checked for shape here;
 * {@see ImageSideloader} refuses any host but Statute Cloud's before it
 * downloads.
 *
 * @since 1.0.0
 */
class ImageSideloadRequest {

    /**
     * Longest alt text, in characters.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const ALT_MAX = 125;

    /**
     * Longest title, in characters.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const TITLE_MAX = 120;

    /**
     * Longest title made from the prompt when the user gives none, in characters.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const PROMPT_TITLE_MAX = 60;

    /**
     * Longest signed URL, in characters.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const URL_MAX = 2048;

    /**
     * Clean a sideload request.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $params Request parameters: url, alt, optional title, prompt and optional post_id.
     *
     * @return array{url: string, alt: string, title: string, prompt: string, post_id: int}|WP_Error Clean request, `invalid_image` (400) or `rest_forbidden` (403) for a post the user cannot edit.
     */
    public function clean( array $params ): array|WP_Error {
        $url    = isset( $params['url'] ) && is_string( $params['url'] ) && strlen( $params['url'] ) <= self::URL_MAX ? $params['url'] : '';
        $prompt = ImageGenerateRequest::prompt( $params['prompt'] ?? '' );
        if ( '' === $url || '' === $prompt ) {
            return new WP_Error( 'invalid_image', __( 'Pick one of the generated images to add.', 'statute-seo' ), array( 'status' => 400 ) );
        }

        $post_id = ImageGenerateRequest::post_id( $params['post_id'] ?? 0 );
        if ( is_wp_error( $post_id ) ) {
            return $post_id;
        }

        $title = $this->text( $params['title'] ?? '', self::TITLE_MAX );

        return array(
            'url'     => $url,
            'alt'     => $this->text( $params['alt'] ?? '', self::ALT_MAX ),
            'title'   => '' !== $title ? $title : Sanitizer::truncate_words( sanitize_text_field( $prompt ), self::PROMPT_TITLE_MAX ),
            'prompt'  => $prompt,
            'post_id' => $post_id,
        );
    }

    /**
     * A single line of text, cut to a length.
     *
     * @since 1.0.0
     *
     * @param mixed $value Raw value.
     * @param int   $max   Longest value, in characters.
     *
     * @return string Text, or an empty string.
     */
    private function text( $value, int $max ): string {
        return is_string( $value ) ? Sanitizer::truncate( sanitize_text_field( $value ), $max ) : '';
    }
}
