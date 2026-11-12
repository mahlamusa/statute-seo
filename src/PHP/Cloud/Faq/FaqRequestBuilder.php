<?php
/**
 * FAQ generator request builder.
 *
 * @package StatuteSeo\Cloud\Faq
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\Faq;

use StatuteSeo\Audit\AuditContext;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the Statute Cloud FAQ job body from a post.
 *
 * Sends the post's rendered text with the HTML stripped (the same text the
 * on-page audit reads), its title and its primary focus keyword.
 *
 * @since 1.0.0
 */
class FaqRequestBuilder {

    /**
     * Longest focus keyword the cloud accepts, in characters.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const MAX_FOCUS_KEYWORD = 200;

    /**
     * Build the job body for a post.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post Post to generate the FAQ for.
     *
     * @return array{post_id: int, content: string, title: string, focus_keyword?: string} Job body; `content` is empty when the post has no text.
     */
    public function build( WP_Post $post ): array {
        $context = new AuditContext( $post );

        return self::body( (int) $post->ID, $context->content_text, (string) $post->post_title, $context->focus );
    }

    /**
     * Shape the job body from plain values.
     *
     * @since 1.0.0
     *
     * @param int    $post_id Post ID.
     * @param string $content Rendered post text without HTML.
     * @param string $title   Post title.
     * @param string $focus   Primary focus keyword, or an empty string.
     *
     * @return array{post_id: int, content: string, title: string, focus_keyword?: string} Job body; the focus keyword is left out when empty.
     */
    public static function body( int $post_id, string $content, string $title, string $focus ): array {
        $body = array(
            'post_id' => $post_id,
            'content' => trim( $content ),
            'title'   => trim( $title ),
        );

        $focus = trim( $focus );
        if ( '' !== $focus ) {
            $body['focus_keyword'] = mb_substr( $focus, 0, self::MAX_FOCUS_KEYWORD );
        }

        return $body;
    }

    /**
     * Fingerprint of a job body.
     *
     * Two requests with the same fingerprint would get the same FAQ, so a
     * running job for it is reused instead of paying for a second one.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $body Job body from build() or body().
     *
     * @return string 64-character hex SHA-256 hash.
     */
    public static function hash( array $body ): string {
        return hash( 'sha256', (string) wp_json_encode( $body ) );
    }
}
