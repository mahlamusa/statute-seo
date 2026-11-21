<?php
/**
 * Builds the per-post request for a bulk titles and descriptions batch.
 *
 * @package StatuteSeo\BulkMeta
 * @since   1.0.0
 */

namespace StatuteSeo\BulkMeta;

use StatuteSeo\Frontend\ProtectedPost;
use StatuteSeo\Utils\Sanitizer;
use StatuteSeo\Writing\VoicePreferences;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a post into one entry of the Statute Cloud generate-meta batch.
 *
 * Sends the post's plain text, title, focus keywords and the AI tone and
 * language preferences. A password protected post has no text to send, so
 * it is skipped. The content is cut to {@see self::MAX_CONTENT}
 * characters: a title and description only need the gist, and it keeps a
 * 50-post batch request small.
 *
 * @since 1.0.0
 */
class BulkMetaRequestBuilder {

    /**
     * Characters of post text sent per post.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_CONTENT = 20000;

    /**
     * Batch entry for a post.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post Post.
     *
     * @return array{post_id: int, content_hash: string, context: array<string, mixed>}|null Entry, or null when the post has no text to
     *                                                                                      work from or is password protected.
     */
    public function build( WP_Post $post ): ?array {
        $content = $this->plain_text( ProtectedPost::content( $post ) );
        if ( '' === $content ) {
            return null;
        }

        $context = array(
            'content'        => $content,
            'title'          => Sanitizer::truncate( wp_strip_all_tags( (string) $post->post_title ), 255 ),
            'focus_keywords' => Sanitizer::cloud_focus_keywords( get_post_meta( (int) $post->ID, '_statute_seo_focus_keywords', true ) ),
            'tone'           => VoicePreferences::tone(),
            'language'       => VoicePreferences::LANGUAGE_AUTO,
        );

        return array(
            'post_id'      => (int) $post->ID,
            'content_hash' => hash( 'sha256', wp_json_encode( $context ) ),
            'context'      => $context,
        );
    }

    /**
     * Post content as plain text with collapsed whitespace, cut to MAX_CONTENT.
     *
     * @since 1.0.0
     *
     * @param string $content Raw post content.
     *
     * @return string Plain text.
     */
    private function plain_text( string $content ): string {
        $text = wp_strip_all_tags( strip_shortcodes( str_replace( array( '<', '>' ), array( ' <', '> ' ), $content ) ) );
        $text = trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( $text, ENT_QUOTES, 'UTF-8' ) ) );
        return Sanitizer::truncate( $text, self::MAX_CONTENT );
    }
}
