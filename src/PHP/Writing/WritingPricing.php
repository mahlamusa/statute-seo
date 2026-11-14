<?php
/**
 * Writing credit pricing.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the `writing` block of the price list Statute Cloud reports.
 *
 * Writing is billed by words generated, per quality tier, so the block is
 * `pricing.writing`: `tiers.standard` and `tiers.premium`, each with
 * `words_per_credit`, `input_words_per_credit` and `minimum_credits`, plus
 * the flat `research_credits`, `image_credits` and `voice_learn_credits`.
 * It is part of both `GET /v1/account` and the public `GET /v1/pricing`. A
 * Statute Cloud that does not report it yet gives null, and the editor shows
 * no estimate instead of failing.
 *
 * @since 1.0.0
 */
final class WritingPricing {

    /**
     * Keys every tier must report.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const TIER_KEYS = array( 'words_per_credit', 'input_words_per_credit', 'minimum_credits' );

    /**
     * Flat prices, in credits.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const FLAT_KEYS = array( 'research_credits', 'image_credits', 'voice_learn_credits' );

    /**
     * Writing pricing from an account or price list response.
     *
     * @since 1.0.0
     *
     * @param mixed $response Decoded response, or the error the request returned.
     *
     * @return array{tiers: array<string, array<string, int>>, research_credits: int|null, image_credits: int|null, voice_learn_credits: int|null}|null Pricing, or null when the response does not report the standard and premium tiers.
     */
    public static function from_response( $response ): ?array {
        if ( ! is_array( $response ) || ! isset( $response['pricing']['writing']['tiers'] ) || ! is_array( $response['pricing']['writing']['tiers'] ) ) {
            return null;
        }

        $writing = $response['pricing']['writing'];
        $tiers   = array();
        foreach ( WritingRunRequest::TIERS as $tier ) {
            $prices = $writing['tiers'][ $tier ] ?? null;
            if ( ! is_array( $prices ) ) {
                return null;
            }
            foreach ( self::TIER_KEYS as $key ) {
                if ( ! isset( $prices[ $key ] ) || ! is_numeric( $prices[ $key ] ) || (int) $prices[ $key ] < 1 ) {
                    return null;
                }
                $tiers[ $tier ][ $key ] = (int) $prices[ $key ];
            }
        }

        $flat = array();
        foreach ( self::FLAT_KEYS as $key ) {
            $flat[ $key ] = isset( $writing[ $key ] ) && is_numeric( $writing[ $key ] ) ? max( 0, (int) $writing[ $key ] ) : null;
        }

        return array( 'tiers' => $tiers ) + $flat;
    }
}
