<?php
/**
 * Tracked keywords store.
 *
 * @package StatuteSeo\Services\RankTracking
 * @since   1.0.0
 */

namespace StatuteSeo\Services\RankTracking;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps the site's tracked keywords in an option.
 *
 * This list is the one the rank tracking tool reads its positions for; the
 * rank tracking panel replaces it with the list Statute Cloud tracks each time
 * it loads, keeping keywords added while that list was read
 * ({@see TrackedKeywordsSync}). Keywords are stored the way Statute
 * Cloud stores them (trimmed and lower case), so they match the keys of its
 * positions response. Each keyword remembers the post it was added for (0
 * when added by hand), when, and the DataForSEO location and language it is
 * checked for.
 *
 * Shape: `{ keyword: { post_id, added_at, location_code, language_code } }`.
 *
 * @since 1.0.0
 */
final class RankTrackingStore {

    /**
     * Option holding the tracked keywords.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const OPTION = 'statute_seo_rank_tracking';

    /**
     * Longest keyword Statute Cloud tracks, in characters.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const KEYWORD_MAX_LENGTH = 255;

    /**
     * Sanitise a keyword and normalise it the way Statute Cloud does.
     *
     * Tags, line breaks and extra whitespace go first; the sanitised keyword
     * is what is sent, so it still matches the keys of the positions response.
     *
     * @since 1.0.0
     *
     * @param string $keyword Keyword as typed.
     *
     * @return string Sanitised, trimmed, lower case keyword.
     */
    public static function normalise( string $keyword ): string {
        return mb_strtolower( sanitize_text_field( $keyword ) );
    }

    /**
     * Every tracked keyword.
     *
     * @since 1.0.0
     *
     * @return array<int|string, array{post_id: int, added_at: int, location_code: int, language_code: string}> Entries keyed by keyword, oldest first; numeric keywords are integer keys.
     */
    public static function all(): array {
        $stored = get_option( self::OPTION, array() );
        if ( ! is_array( $stored ) ) {
            return array();
        }

        $entries = array();
        foreach ( $stored as $keyword => $entry ) {
            // PHP turns numeric keys such as `404` into integers.
            if ( '' === (string) $keyword || ! is_array( $entry ) ) {
                continue;
            }
            $entries[ $keyword ] = array(
                'post_id'       => isset( $entry['post_id'] ) ? (int) $entry['post_id'] : 0,
                'added_at'      => isset( $entry['added_at'] ) ? (int) $entry['added_at'] : 0,
                'location_code' => isset( $entry['location_code'] ) ? (int) $entry['location_code'] : RankTrackingLocale::location_code( RankTrackingLocale::DEFAULT_COUNTRY ),
                'language_code' => isset( $entry['language_code'] ) ? (string) $entry['language_code'] : RankTrackingLocale::DEFAULT_LANGUAGE,
            );
        }

        return $entries;
    }

    /**
     * Add keywords; a keyword already tracked keeps its entry.
     *
     * @since 1.0.0
     *
     * @param string[] $keywords      Normalised keywords.
     * @param int      $post_id       Post they were added for, 0 for none.
     * @param int      $location_code DataForSEO location code they are checked for.
     * @param string   $language_code Language code they are checked for.
     *
     * @return void
     */
    public static function add( array $keywords, int $post_id, int $location_code, string $language_code ): void {
        $entries = self::all();
        foreach ( $keywords as $keyword ) {
            if ( ! isset( $entries[ $keyword ] ) ) {
                $entries[ $keyword ] = array(
                    'post_id'       => max( 0, $post_id ),
                    'added_at'      => time(),
                    'location_code' => $location_code,
                    'language_code' => $language_code,
                );
            }
        }

        update_option( self::OPTION, $entries, false );
    }

    /**
     * Replace every tracked keyword.
     *
     * @since 1.0.0
     *
     * @param array<int|string, array{post_id: int, added_at: int, location_code: int, language_code: string}> $entries Entries keyed by normalised keyword.
     *
     * @return void
     */
    public static function replace( array $entries ): void {
        update_option( self::OPTION, $entries, false );
    }

    /**
     * Remove a keyword.
     *
     * @since 1.0.0
     *
     * @param string $keyword Normalised keyword.
     *
     * @return void
     */
    public static function remove( string $keyword ): void {
        $entries = self::all();
        unset( $entries[ $keyword ] );
        update_option( self::OPTION, $entries, false );
    }

    /**
     * Forget every tracked keyword.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public static function clear(): void {
        delete_option( self::OPTION );
    }
}
