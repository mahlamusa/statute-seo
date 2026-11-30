<?php
/**
 * Worst-case credit estimates of the AI fix abilities.
 *
 * @package StatuteSeo\Abilities\CloudAi
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\CloudAi;

use StatuteSeo\ImageAlt\ImageAltService;

defined( 'ABSPATH' ) || exit;

/**
 * The most credits a bulk titles and descriptions, bulk Optimize or alt text
 * call could cost, from the prices in the Statute Cloud context.
 *
 * Each estimate is the per-item price times the items the call names, so the
 * real charge can only be lower: posts or images the run skips are not
 * charged. A price the context does not report gives null, which the credit
 * guard answers with `pricing_unavailable`; no price is guessed.
 *
 * @since 1.0.0
 */
final class AiFixEstimates {

    /**
     * Statute Cloud action of bulk titles and descriptions, priced per post.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const META_ACTION = 'generate_meta';

    /**
     * Statute Cloud action of Optimize.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const OPTIMIZE_ACTION = 'optimize';

    /**
     * Statute Cloud action of AI alt text, priced per image.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ALT_TEXT_ACTION = 'image_alt';

    /**
     * Titles and descriptions: the per-post price times the posts.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input   Input with `post_ids`.
     * @param array<string, mixed> $context Statute Cloud context.
     *
     * @return int|null Credits, or null when the price is unknown.
     */
    public static function titles_descriptions( array $input, array $context ): ?int {
        $price = $context['pricing']['actions'][ self::META_ACTION ] ?? null;

        return is_int( $price ) ? $price * count( self::ids( $input['post_ids'] ?? array() ) ) : null;
    }

    /**
     * Optimize: the most one post can cost (`pricing.optimize.max`) times the posts.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input   Input with `post_ids`.
     * @param array<string, mixed> $context Statute Cloud context.
     *
     * @return int|null Credits, or null when the price is unknown.
     */
    public static function optimize( array $input, array $context ): ?int {
        $max = $context['pricing']['optimize']['max'] ?? null;

        return is_int( $max ) ? $max * count( self::ids( $input['post_ids'] ?? array() ) ) : null;
    }

    /**
     * Alt text: the per-image price times the images that have no alt text.
     *
     * Images that already have alt text are skipped by the run at no cost.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input   Input with `attachment_ids`.
     * @param array<string, mixed> $context Statute Cloud context.
     *
     * @return int|null Credits, or null when the price is unknown.
     */
    public static function alt_text( array $input, array $context ): ?int {
        $price = $context['pricing']['actions'][ self::ALT_TEXT_ACTION ] ?? null;

        return is_int( $price ) ? $price * count( self::without_alt( $input['attachment_ids'] ?? array() ) ) : null;
    }

    /**
     * The images of a list that have no alt text.
     *
     * @since 1.0.0
     *
     * @param mixed $attachment_ids Attachment IDs.
     *
     * @return int[] IDs without alt text, once each, in order.
     */
    public static function without_alt( $attachment_ids ): array {
        return array_values(
            array_filter(
                self::ids( $attachment_ids ),
                static function ( int $id ): bool {
                    return ! ImageAltService::has_alt( $id );
                }
            )
        );
    }

    /**
     * Positive IDs from an input list, once each, in order.
     *
     * @since 1.0.0
     *
     * @param mixed $ids IDs from the input.
     *
     * @return int[] IDs.
     */
    public static function ids( $ids ): array {
        return array_values( array_unique( array_filter( array_map( 'intval', is_array( $ids ) ? $ids : array() ) ) ) );
    }
}
