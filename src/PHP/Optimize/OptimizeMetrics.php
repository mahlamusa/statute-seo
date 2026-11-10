<?php
/**
 * AI-fixable audit metric registry.
 *
 * @package StatuteSeo\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize;

defined( 'ABSPATH' ) || exit;

/**
 * Single source of truth for which audit criterion IDs Statute Cloud can fix
 * and how they group into the optimize scopes a user can pick.
 *
 * The groups together hold exactly the AI-fixable IDs that Connect accepts.
 * Checks the plugin fixes itself (images) and checks left to a person
 * (external links, URL, schema, …) are never listed here, so they are never
 * sent.
 *
 * @since 1.0.0
 */
final class OptimizeMetrics {

    /**
     * Optimize scope groups mapped to the AI-fixable criterion IDs they cover.
     *
     * @since 1.0.0
     *
     * @var array<string, string[]>
     */
    public const GROUPS = array(
        'seo_title'        => array(
            'focus_keyword_in_title',
            'focus_keyword_beginning_title',
            'seo_title_length',
            'title_contains_number',
            'title_power_word',
            'title_sentiment',
        ),
        'meta_description' => array(
            'focus_keyword_in_meta_description',
            'meta_description_length',
        ),
        'focus_keywords'   => array(
            'focus_keyword_set',
        ),
        'body'             => array(
            'focus_keyword_in_content',
            'focus_keyword_beginning_content',
            'keyword_density',
            'content_min_600_words',
            'focus_keyword_in_subheadings',
            'subheading_distribution',
            'short_paragraphs',
            'transition_words',
            'sentence_length',
            'sentence_start_variety',
            'passive_voice',
            'flesch_reading_ease',
            'single_h1',
            'heading_hierarchy',
        ),
        'internal_links'   => array(
            'internal_links',
        ),
        'image_alt'        => array(
            'image_alt_focus_keyword',
            'all_images_have_alt',
        ),
    );

    /**
     * Criterion IDs the audit checks against language-specific word lists.
     *
     * Statute Cloud only gives the AI the English lists so far, so these are
     * only sent for English sites.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const ENGLISH_ONLY = array(
        'title_power_word',
        'title_sentiment',
        'transition_words',
    );

    /**
     * Every AI-fixable criterion ID.
     *
     * @since 1.0.0
     *
     * @return string[] Criterion IDs.
     */
    public static function all(): array {
        return array_merge( ...array_values( self::GROUPS ) );
    }

    /**
     * Whether a criterion can be sent for a site language.
     *
     * @since 1.0.0
     *
     * @param string $id       Criterion ID.
     * @param string $language Two-letter site language code.
     *
     * @return bool True when the AI can fix it in that language.
     */
    public static function supports_language( string $id, string $language ): bool {
        return 'en' === $language || ! in_array( $id, self::ENGLISH_ONLY, true );
    }

    /**
     * Group keys, in display order.
     *
     * @since 1.0.0
     *
     * @return string[] Group keys.
     */
    public static function group_keys(): array {
        return array_keys( self::GROUPS );
    }

    /**
     * Criterion IDs covered by the given groups.
     *
     * Unknown group keys are ignored.
     *
     * @since 1.0.0
     *
     * @param string[] $groups Group keys.
     *
     * @return string[] Criterion IDs.
     */
    public static function ids_for_groups( array $groups ): array {
        $ids = array();
        foreach ( self::sanitize_groups( $groups ) as $group ) {
            $ids = array_merge( $ids, self::GROUPS[ $group ] );
        }
        return $ids;
    }

    /**
     * Group key a criterion ID belongs to.
     *
     * @since 1.0.0
     *
     * @param string $id Criterion ID.
     *
     * @return string|null Group key, or null when the ID is not AI-fixable.
     */
    public static function group_of( string $id ): ?string {
        foreach ( self::GROUPS as $group => $ids ) {
            if ( in_array( $id, $ids, true ) ) {
                return $group;
            }
        }
        return null;
    }

    /**
     * Reduce untrusted input to known group keys.
     *
     * @since 1.0.0
     *
     * @param mixed $groups Raw group list (request input).
     *
     * @return string[] Known, de-duplicated group keys.
     */
    public static function sanitize_groups( $groups ): array {
        if ( ! is_array( $groups ) ) {
            return array();
        }

        $clean = array();
        foreach ( $groups as $group ) {
            $group = is_string( $group ) ? $group : '';
            if ( isset( self::GROUPS[ $group ] ) && ! in_array( $group, $clean, true ) ) {
                $clean[] = $group;
            }
        }
        return $clean;
    }
}
