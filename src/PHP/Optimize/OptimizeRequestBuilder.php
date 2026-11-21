<?php
/**
 * Optimize request payload builder.
 *
 * @package StatuteSeo\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize;

use StatuteSeo\Cloud\ProtectedPostRefusal;
use StatuteSeo\Optimize\Blocks\ContentBlocks;
use StatuteSeo\Utils\Sanitizer;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the per-post optimize request Statute Cloud expects.
 *
 * Shared by single and bulk optimize so both send the same shape: the post's
 * SEO fields and site language, the failing AI-fixable metric IDs, its indexed
 * blocks and — only when internal links fail — the published posts it may
 * link to. Posts with nothing to send or over Statute Cloud's size limits are
 * refused locally, because one invalid post rejects a whole bulk batch.
 *
 * @since 1.0.0
 */
final class OptimizeRequestBuilder {

    /**
     * Maximum focus keywords sent.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const MAX_KEYWORDS = 5;

    /**
     * Maximum total block text Statute Cloud accepts for one post.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_CONTENT_CHARS = 40000;

    /**
     * Maximum number of blocks Statute Cloud accepts for one post.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_BLOCKS = 1000;

    /**
     * Longest image source Statute Cloud accepts.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const MAX_SRC_LENGTH = 2048;

    /**
     * Longest image alt text Statute Cloud accepts.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const MAX_ALT_LENGTH = 1000;

    /**
     * Failing metric selector.
     *
     * @since 1.0.0
     *
     * @var FailingMetricsSelector
     */
    private FailingMetricsSelector $selector;

    /**
     * Content block reader.
     *
     * @since 1.0.0
     *
     * @var ContentBlocks
     */
    private ContentBlocks $blocks;

    /**
     * Internal-link candidate provider.
     *
     * @since 1.0.0
     *
     * @var SitePostsProvider
     */
    private SitePostsProvider $site_posts;

    /**
     * Constructor.
     *
     * @since 1.0.0
     */
    public function __construct() {
        $this->selector   = new FailingMetricsSelector();
        $this->blocks     = new ContentBlocks();
        $this->site_posts = new SitePostsProvider();
    }

    /**
     * Build the optimize request for one post.
     *
     * @since 1.0.0
     *
     * @param WP_Post              $post   Post to optimize.
     * @param array<string, mixed> $audit  Audit result for the post: a fresh one, or the stored one for bulk optimize.
     * @param string[]             $groups Scope groups the user chose.
     *
     * @return array<string, mixed>|WP_Error Request payload, or an error coded ProtectedPostRefusal::CODE,
     *                                       OptimizeService::NOTHING_TO_OPTIMIZE or OptimizeService::CONTENT_TOO_LONG.
     */
    public function build( WP_Post $post, array $audit, array $groups ): array|WP_Error {
        $refusal = ProtectedPostRefusal::for_post( $post );
        if ( null !== $refusal ) {
            return $refusal;
        }

        $language = self::site_language();
        $metrics  = $this->selector->select(
            $audit,
            $language,
            FailingMetricsSelector::content_has_images( (string) $post->post_content ),
            $groups
        );
        if ( empty( $metrics ) ) {
            return new WP_Error(
                OptimizeService::NOTHING_TO_OPTIMIZE,
                __( 'Nothing to optimize: this post already passes every check the AI can fix.', 'statute-seo' )
            );
        }

        $payload = array(
            'post_id'          => (int) $post->ID,
            'post_type'        => (string) $post->post_type,
            'url'              => (string) get_permalink( $post ),
            'title'            => (string) $post->post_title,
            'seo_title'        => (string) get_post_meta( $post->ID, '_statute_seo_title', true ),
            'meta_description' => (string) get_post_meta( $post->ID, '_statute_seo_meta_description', true ),
            'focus_keywords'   => Sanitizer::string_list( get_post_meta( $post->ID, '_statute_seo_focus_keywords', true ), self::MAX_KEYWORDS ),
            'language'         => $language,
            'metrics'          => $metrics,
            'blocks'           => self::fit_field_limits( $this->blocks->describe( (string) $post->post_content ) ),
        );

        if ( in_array( 'internal_links', $metrics, true ) ) {
            $payload['site_posts'] = $this->site_posts->list( (int) $post->ID );
        }

        if ( self::exceeds_limits( $payload ) ) {
            return new WP_Error(
                OptimizeService::CONTENT_TOO_LONG,
                __( 'This post is too long to optimize with AI.', 'statute-seo' )
            );
        }

        return $payload;
    }

    /**
     * Two-letter site language code, as the audit criteria use it.
     *
     * @since 1.0.0
     *
     * @return string Language code, e.g. en.
     */
    public static function site_language(): string {
        return substr( (string) get_locale(), 0, 2 );
    }

    /**
     * Whether a request exceeds what Statute Cloud accepts for one post.
     *
     * Counts the text Connect counts towards its cap: block text, image alt
     * text and the titles of the link candidates. Blocks are never truncated
     * (their indexes must match the post), so a longer post is not sent.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $payload Request payload (blocks and optional site_posts).
     *
     * @return bool True when the post is too long.
     */
    public static function exceeds_limits( array $payload ): bool {
        $blocks = isset( $payload['blocks'] ) && is_array( $payload['blocks'] ) ? $payload['blocks'] : array();
        if ( count( $blocks ) > self::MAX_BLOCKS ) {
            return true;
        }

        $chars = 0;
        foreach ( $blocks as $block ) {
            $chars += mb_strlen( (string) ( $block['text'] ?? '' ), 'UTF-8' ) + mb_strlen( (string) ( $block['alt'] ?? '' ), 'UTF-8' );
        }
        foreach ( (array) ( $payload['site_posts'] ?? array() ) as $site_post ) {
            $chars += mb_strlen( (string) ( $site_post['title'] ?? '' ), 'UTF-8' );
        }
        return $chars > self::MAX_CONTENT_CHARS;
    }

    /**
     * Keep image fields within Statute Cloud's field limits.
     *
     * A source longer than the limit (an inline data URI) is sent empty and a
     * long alt text is shortened, so one image cannot get a whole bulk batch
     * rejected.
     *
     * @since 1.0.0
     *
     * @param array<int, array<string, mixed>> $blocks Block descriptors.
     *
     * @return array<int, array<string, mixed>> Block descriptors within the limits.
     */
    public static function fit_field_limits( array $blocks ): array {
        foreach ( $blocks as $i => $block ) {
            if ( 'image' !== ( $block['type'] ?? '' ) ) {
                continue;
            }
            if ( strlen( (string) $block['src'] ) > self::MAX_SRC_LENGTH ) {
                $blocks[ $i ]['src'] = '';
            }
            $blocks[ $i ]['alt'] = mb_substr( (string) $block['alt'], 0, self::MAX_ALT_LENGTH, 'UTF-8' );
        }
        return $blocks;
    }
}
