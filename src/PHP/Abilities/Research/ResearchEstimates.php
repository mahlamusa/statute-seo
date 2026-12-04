<?php
/**
 * Worst-case credit estimates of the research abilities.
 *
 * @package StatuteSeo\Abilities\Research
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\Research;

use Closure;
use StatuteSeo\Services\KeywordResearch\KeywordResearchService;

defined( 'ABSPATH' ) || exit;

/**
 * The most credits a keyword research, content brief, FAQ, internal link
 * suggestion or cloud audit call could cost, from the prices in the Statute
 * Cloud context.
 *
 * Each of these is one Statute Cloud job at a flat price (`pricing.actions`):
 * Statute Cloud reserves that price when it accepts the job and never keeps
 * more. Keyword research is charged the flat price of its source whatever
 * the limit, since Statute Cloud returns the same list of up to
 * {@see self::MAX_LIMIT} keywords and the limit only trims it. A price the
 * context does not report gives null, which the credit guard answers with
 * `pricing_unavailable`; no price is guessed.
 *
 * @since 1.0.0
 */
final class ResearchEstimates {

    /**
     * Statute Cloud action of AI keyword research.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const KEYWORD_RESEARCH = 'keyword_research';

    /**
     * Statute Cloud action of live keyword ideas, which a plan gates.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const KEYWORD_IDEAS = 'dataforseo_keyword_ideas';

    /**
     * Statute Cloud action of the content brief.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CONTENT_BRIEF = 'content_brief';

    /**
     * Statute Cloud action of the FAQ generator.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const FAQ = 'faq';

    /**
     * Statute Cloud action of internal link suggestions.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const INTERNAL_LINKS = 'internal_links';

    /**
     * Statute Cloud action of the cloud audit.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CLOUD_AUDIT = 'cloud_audit';

    /**
     * Keywords a keyword research call returns when it names no limit.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const DEFAULT_LIMIT = 50;

    /**
     * Most keywords a keyword research call returns: the keywords one Statute Cloud run returns.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_LIMIT = 50;

    /**
     * The Statute Cloud action of a keyword research source.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input Input with `source`.
     *
     * @return string `dataforseo_keyword_ideas` for live data, else `keyword_research`.
     */
    public static function keyword_action( array $input ): string {
        return KeywordResearchService::SOURCE_DATAFORSEO === ( $input['source'] ?? '' ) ? self::KEYWORD_IDEAS : self::KEYWORD_RESEARCH;
    }

    /**
     * The keyword limit of a keyword research call.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input Input with `limit`.
     *
     * @return int Keywords, from 1 to {@see self::MAX_LIMIT}.
     */
    public static function keyword_limit( array $input ): int {
        $limit = isset( $input['limit'] ) && is_numeric( $input['limit'] ) ? (int) $input['limit'] : self::DEFAULT_LIMIT;

        return max( 1, min( self::MAX_LIMIT, $limit ) );
    }

    /**
     * Keyword research: the flat price of the source, whatever the limit.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input   Input with `source`.
     * @param array<string, mixed> $context Statute Cloud context.
     *
     * @return int|null Credits, or null when the price is unknown.
     */
    public static function keyword_research( array $input, array $context ): ?int {
        return self::flat( self::keyword_action( $input ), $context );
    }

    /**
     * The estimator of an action at a flat price: the content brief, the FAQ
     * generator, internal link suggestions and the cloud audit.
     *
     * @since 1.0.0
     *
     * @param string $action Statute Cloud action.
     *
     * @return Closure Estimator given the input and the Statute Cloud context; returns the credits, or null when the price is unknown.
     */
    public static function flat_price( string $action ): Closure {
        return static function ( array $input, array $context ) use ( $action ): ?int {
            return self::flat( $action, $context );
        };
    }

    /**
     * The flat price of an action.
     *
     * @since 1.0.0
     *
     * @param string               $action  Statute Cloud action.
     * @param array<string, mixed> $context Statute Cloud context.
     *
     * @return int|null Credits, or null when the price is unknown.
     */
    private static function flat( string $action, array $context ): ?int {
        $price = $context['pricing']['actions'][ $action ] ?? null;

        return is_int( $price ) ? $price : null;
    }
}
