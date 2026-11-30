<?php
/**
 * Reads and saves the SEO fields of a post.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

use StatuteSeo\Audit\AuditEngine;
use StatuteSeo\Audit\AuditMetaStore;
use StatuteSeo\Frontend\TwitterCardType;
use StatuteSeo\Meta\PrimaryTerm;
use StatuteSeo\Meta\RobotsDirectives;

defined( 'ABSPATH' ) || exit;

/**
 * The SEO fields the drawer edits on a post, read and saved by meta key.
 *
 * Used by the drawer's post settings route and by the post SEO abilities
 * for AI agents, so both clean values the same way and both store a fresh
 * score after a save.
 *
 * @since 1.0.0
 */
class PostSeoFields {

    /**
     * SEO meta keys the drawer reads and writes for posts.
     *
     * Matches the post-meta keys registered in the meta fields class.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const EDITABLE_KEYS = array(
        '_statute_seo_title',
        '_statute_seo_meta_description',
        '_statute_seo_focus_keywords',
        '_statute_seo_pillar_content',
        '_statute_seo_canonical_url',
        '_statute_seo_robots',
        '_statute_seo_schema_type',
        '_statute_seo_facebook_title',
        '_statute_seo_facebook_description',
        '_statute_seo_facebook_image',
        '_statute_seo_facebook_image_id',
        '_statute_seo_twitter_title',
        '_statute_seo_twitter_description',
        '_statute_seo_twitter_image',
        '_statute_seo_twitter_image_id',
        '_statute_seo_twitter_card_type',
        PrimaryTerm::CATEGORY_META_KEY,
    );

    /**
     * The stored value of every editable field.
     *
     * The robots directives come back as a clean list and the primary
     * category as a term ID.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array<string, mixed> Values by meta key.
     */
    public function read( int $post_id ): array {
        $fields = array();
        foreach ( self::EDITABLE_KEYS as $key ) {
            $fields[ $key ] = get_post_meta( $post_id, $key, true );
        }
        $fields[ RobotsDirectives::META_KEY ]     = RobotsDirectives::normalize( $fields[ RobotsDirectives::META_KEY ] );
        $fields[ PrimaryTerm::CATEGORY_META_KEY ] = absint( $fields[ PrimaryTerm::CATEGORY_META_KEY ] );

        return $fields;
    }

    /**
     * Save the given fields, then audit the post again and store the result.
     *
     * Only editable keys present in `$fields` are saved; others are ignored.
     * Storing the audit right away keeps the score the posts list, the
     * Dashboard and every other reader shows in step with the edit, instead
     * of waiting for a queued audit.
     *
     * @since 1.0.0
     *
     * @param int                  $post_id Post ID of a post that exists.
     * @param array<string, mixed> $fields  Values by meta key.
     *
     * @return int|null The new score, or null when the audit could not run.
     */
    public function save( int $post_id, array $fields ): ?int {
        foreach ( self::EDITABLE_KEYS as $key ) {
            if ( ! array_key_exists( $key, $fields ) ) {
                continue;
            }
            update_post_meta( $post_id, $key, wp_slash( $this->sanitize_field( $key, $fields[ $key ] ) ) );
        }

        $audit = ( new AuditEngine() )->run_quick_audit( $post_id );
        if ( empty( $audit['error'] ) ) {
            AuditMetaStore::save( $post_id, $audit );
        }

        return isset( $audit['score'] ) ? (int) $audit['score'] : null;
    }

    /**
     * Sanitize a single editable meta value according to its key.
     *
     * @since 1.0.0
     *
     * @param string $key   Meta key from {@see self::EDITABLE_KEYS}.
     * @param mixed  $value Raw value.
     *
     * @return mixed Sanitized value ready for update_post_meta().
     */
    private function sanitize_field( string $key, $value ) {
        if ( RobotsDirectives::META_KEY === $key ) {
            return array_map( 'sanitize_text_field', RobotsDirectives::normalize( $value ) );
        }

        if ( '_statute_seo_focus_keywords' === $key ) {
            return is_array( $value )
                ? array_values( array_map( 'sanitize_text_field', $value ) )
                : sanitize_text_field( (string) $value );
        }

        if ( TwitterCardType::META_KEY === $key ) {
            return TwitterCardType::sanitize( $value );
        }

        if ( str_ends_with( $key, '_image_id' ) || PrimaryTerm::CATEGORY_META_KEY === $key ) {
            return absint( $value );
        }

        if ( in_array( $key, array( '_statute_seo_canonical_url', '_statute_seo_facebook_image', '_statute_seo_twitter_image' ), true ) ) {
            return esc_url_raw( (string) $value );
        }

        if ( str_contains( $key, '_description' ) ) {
            return sanitize_textarea_field( (string) $value );
        }

        return sanitize_text_field( (string) $value );
    }
}
