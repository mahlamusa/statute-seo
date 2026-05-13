<?php
namespace StatuteSeo\Services;

/**
 * Maps AI / webhook SEO audit JSON to Statute SEO criteria format and merges with existing audit.
 */
class AiAuditMapper {

    /**
     * Webhook checklist key => [ section, criterion_id ].
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private static $key_map = array(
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
     * Extract criteria by section from webhook payload (technical_audit or content_audit).
     *
     * @param array<string, mixed> $payload Full JSON body (technical_audit and/or content_audit).
     * @return array<string, array<int, array{id: string, label: string, status: string, message: string}>>
     */
    public static function map_webhook_to_criteria( array $payload ) {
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

        foreach ( self::$key_map as $webhook_key => $section_and_id ) {
            list( $section, $criterion_id ) = $section_and_id;
            if ( ! isset( $source[ $webhook_key ] ) || ! is_array( $source[ $webhook_key ] ) ) {
                continue;
            }
            $item                     = $source[ $webhook_key ];
            $pass                     = ! empty( $item['pass'] );
            $note                     = isset( $item['note'] ) && is_string( $item['note'] ) ? $item['note'] : '';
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
     * Get AI score percent from payload (technical_audit or content_audit).
     *
     * @param array<string, mixed> $payload Full JSON body.
     * @return int|null Score 0-100 or null.
     */
    public static function get_score_from_payload( array $payload ) {
        foreach ( array( 'technical_audit', 'content_audit' ) as $root ) {
            if ( ! empty( $payload[ $root ]['seo_score']['score_percent'] ) ) {
                $score = (int) $payload[ $root ]['seo_score']['score_percent'];
                return max( 0, min( 100, $score ) );
            }
        }
        return null;
    }

    /**
     * Merge AI-mapped criteria into existing audit criteria. AI overwrites only the criteria it provides.
     *
     * @param array<string, array<int, array>> $existing_criteria Section => list of criterion arrays.
     * @param array<string, array<int, array>> $ai_criteria       Same shape from map_webhook_to_criteria().
     * @return array<string, array<int, array>>
     */
    public static function merge_criteria( array $existing_criteria, array $ai_criteria ) {
        $sections = array( 'basic_seo', 'additional', 'title_readability', 'content_readability' );
        $merged   = array();
        foreach ( $sections as $section ) {
            $existing = isset( $existing_criteria[ $section ] ) && is_array( $existing_criteria[ $section ] )
                ? $existing_criteria[ $section ]
                : array();
            $ai_items = isset( $ai_criteria[ $section ] ) && is_array( $ai_criteria[ $section ] )
                ? $ai_criteria[ $section ]
                : array();
            $by_id    = array();
            foreach ( $existing as $c ) {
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
}
