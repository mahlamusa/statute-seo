<?php
/**
 * Statute Cloud audit job handler.
 *
 * @package StatuteSeo\Cloud\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\Jobs;

defined( 'ABSPATH' ) || exit;

/**
 * Handles completed AI audit job callbacks from Statute Cloud.
 *
 * Receives the webhook payload, maps the cloud checklist keys to the canonical
 * Statute SEO criterion IDs, merges with any existing on-site audit data stored
 * in _statute_seo_audit_data, and saves the result.
 *
 * The mapping table is a direct port of the deleted AiAuditMapper class; the
 * logic lives here inline (no aliases or wrapper classes).
 *
 * @since 1.0.0
 */
final class AuditJobHandler {

    /**
     * Cloud webhook checklist key → [section, criterion_id] mapping.
     *
     * @since 1.0.0
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const KEY_MAP = array(
        'focus_keyword_in_seo_title'          => array( 'basic_seo', 'focus_keyword_in_title' ),
        'focus_keyword_in_meta_description'   => array( 'basic_seo', 'focus_keyword_in_meta_description' ),
        'focus_keyword_in_url'                => array( 'basic_seo', 'focus_keyword_in_url' ),
        'focus_keyword_at_beginning_of_title' => array( 'title_readability', 'focus_keyword_beginning_title' ),
        'title_has_sentiment'                 => array( 'title_readability', 'title_sentiment' ),
        'title_contains_power_word'           => array( 'title_readability', 'title_power_word' ),
        'title_contains_number'               => array( 'title_readability', 'title_contains_number' ),
        'content_uses_rich_media'             => array( 'content_readability', 'rich_media' ),
        'content_uses_short_paragraphs'       => array( 'content_readability', 'short_paragraphs' ),
    );

    /**
     * Handle a completed AI audit webhook payload.
     *
     * Maps the cloud checklist to criteria, merges with existing on-site audit
     * data, and writes back to post meta. A payload without a numeric score
     * leaves the stored score as it is, so a post with no score stays
     * unscored instead of showing 0.
     *
     * @since 1.0.0
     *
     * @param int                  $post_id The post being audited.
     * @param array<string, mixed> $payload Decoded webhook JSON body.
     *
     * @return void
     */
    public static function handle( int $post_id, array $payload ): void {
        if ( ! get_post( $post_id ) ) {
            return;
        }

        $ai_criteria = self::map_to_criteria( $payload );
        if ( empty( $ai_criteria ) ) {
            return;
        }

        $raw        = get_post_meta( $post_id, '_statute_seo_audit_data', true );
        $audit_data = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : $raw;
        $audit_data = is_array( $audit_data ) ? $audit_data : array();

        $existing        = is_array( $audit_data['criteria'] ?? null ) ? $audit_data['criteria'] : array();
        $merged_criteria = self::merge_criteria( $existing, $ai_criteria );

        $score = self::extract_score( $payload );
        if ( null !== $score ) {
            $audit_data['score'] = $score;
        }
        $audit_data['criteria']   = $merged_criteria;
        $audit_data['audited_at'] = isset( $audit_data['audited_at'] ) ? $audit_data['audited_at'] : time();

        // Stored as slashed JSON like the other audit writers, since the meta is a
        // string and update_post_meta() unslashes what it is given.
        update_post_meta( $post_id, '_statute_seo_audit_data', wp_slash( wp_json_encode( $audit_data ) ) );
        if ( null !== $score ) {
            update_post_meta( $post_id, '_statute_seo_score', $score );
        }
    }

    /**
     * Extract AI-mapped criteria from the webhook payload.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $payload Raw webhook payload.
     *
     * @return array<string, array<int, array<string, string>>> Section-keyed criteria.
     */
    private static function map_to_criteria( array $payload ): array {
        $source = null;
        if ( ! empty( $payload['technical_audit']['seo_checklist'] ) && is_array( $payload['technical_audit']['seo_checklist'] ) ) {
            $source = $payload['technical_audit']['seo_checklist'];
        } elseif ( ! empty( $payload['content_audit']['seo_checklist'] ) && is_array( $payload['content_audit']['seo_checklist'] ) ) {
            $source = $payload['content_audit']['seo_checklist'];
        }

        if ( null === $source ) {
            return array();
        }

        $by_section = array(
            'basic_seo'           => array(),
            'title_readability'   => array(),
            'content_readability' => array(),
        );

        foreach ( self::KEY_MAP as $webhook_key => $section_and_id ) {
            list( $section, $criterion_id ) = $section_and_id;
            if ( ! isset( $source[ $webhook_key ] ) || ! is_array( $source[ $webhook_key ] ) ) {
                continue;
            }
            $item = $source[ $webhook_key ];
            $pass = ! empty( $item['pass'] );
            $note = isset( $item['note'] ) && is_string( $item['note'] ) ? $item['note'] : '';

            $by_section[ $section ][] = array(
                'id'      => $criterion_id,
                'label'   => $note,
                'status'  => $pass ? 'pass' : 'fail',
                'message' => $note,
            );
        }

        return $by_section;
    }

    /**
     * Merge AI criteria over existing on-site audit criteria by criterion ID.
     *
     * AI-provided criteria overwrite same-ID entries from on-site audit.
     * Sections not present in the AI payload are left untouched.
     *
     * @since 1.0.0
     *
     * @param array<string, array<int, array<string, string>>> $existing On-site criteria by section.
     * @param array<string, array<int, array<string, string>>> $ai       AI criteria by section.
     *
     * @return array<string, array<int, array<string, string>>> Merged criteria.
     */
    private static function merge_criteria( array $existing, array $ai ): array {
        $sections = array( 'basic_seo', 'additional', 'title_readability', 'content_readability', 'technical', 'media', 'links' );
        $merged   = array();

        foreach ( $sections as $section ) {
            $base_items = isset( $existing[ $section ] ) ? (array) $existing[ $section ] : array();
            $ai_items   = isset( $ai[ $section ] ) ? (array) $ai[ $section ] : array();

            $by_id = array();
            foreach ( $base_items as $c ) {
                $id           = isset( $c['id'] ) ? $c['id'] : '';
                $by_id[ $id ] = $c;
            }
            foreach ( $ai_items as $c ) {
                $id           = isset( $c['id'] ) ? $c['id'] : '';
                $by_id[ $id ] = $c;
            }

            $merged[ $section ] = array_values( $by_id );
        }

        return $merged;
    }

    /**
     * Extract a score percent from the webhook payload.
     *
     * Returns null when no numeric score is present, so the caller writes no score.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $payload Raw webhook payload.
     *
     * @return int|null Score between 0 and 100, or null when the payload has none.
     */
    private static function extract_score( array $payload ): ?int {
        foreach ( array( 'technical_audit', 'content_audit' ) as $root ) {
            $percent = $payload[ $root ]['seo_score']['score_percent'] ?? null;
            if ( is_numeric( $percent ) ) {
                return max( 0, min( 100, (int) $percent ) );
            }
        }
        return null;
    }
}
