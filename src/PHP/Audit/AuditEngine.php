<?php
namespace StatuteSeo\Audit;

use StatuteSeo\Audit\Criteria\CriterionInterface;
use WP_Post;

/**
 * Per-post audit engine.
 *
 * Builds an AuditContext once per audit, iterates the registered criteria,
 * and produces a result array in the new _statute_seo_audit_data shape:
 *
 *  [
 *      'score'           => 0-100 weighted score,
 *      'criteria'        => [ section => [ {id, label, status, message, weight}, ... ], ... ],
 *      'audited_at'      => unix timestamp,
 *      'engine_version' => '1.0.0',
 *      'score_breakdown' => [
 *          'by_section'   => [ section => 0-100, ... ],
 *          'total_weight' => float,
 *          'earned_weight' => float,
 *      ],
 *  ]
 *
 * Criteria registration is filterable via `statute_seo/audit/criteria` so third
 * parties can add or remove individual criterion classes without rewiring the
 * engine itself.
 *
 * @since 1.0.0
 */
final class AuditEngine {

    /**
     * Engine version, written into every audit-data row.
     *
     * @var string
     */
    public const ENGINE_VERSION = '1.0.0';

    /**
     * Default criterion class names (FQCN, used here only as registry keys; resolved with `use` imports).
     *
     * @var string[]
     */
    private const DEFAULT_CRITERIA = array(
        // Basic SEO.
        Criteria\FocusKeywordInTitle::class,
        Criteria\FocusKeywordInMetaDescription::class,
        Criteria\FocusKeywordInUrl::class,
        Criteria\FocusKeywordBeginningContent::class,
        Criteria\FocusKeywordInContent::class,
        Criteria\ContentMin600Words::class,
        Criteria\SeoTitleLength::class,
        Criteria\MetaDescriptionLength::class,
        // Additional.
        Criteria\FocusKeywordInSubheadings::class,
        Criteria\ImageAltFocusKeyword::class,
        Criteria\KeywordDensity::class,
        Criteria\UrlLength::class,
        Criteria\ExternalLinks::class,
        Criteria\DofollowExternalLinks::class,
        Criteria\InternalLinks::class,
        Criteria\FocusKeywordSet::class,
        // Title readability.
        Criteria\FocusKeywordBeginningTitle::class,
        Criteria\TitleSentiment::class,
        Criteria\TitlePowerWord::class,
        Criteria\TitleContainsNumber::class,
        // Content readability.
        Criteria\ShortParagraphs::class,
        Criteria\RichMedia::class,
        Criteria\TableOfContents::class,
        Criteria\TransitionWords::class,
        Criteria\FleschReadingEase::class,
        Criteria\PassiveVoice::class,
        Criteria\SentenceStartVariety::class,
        Criteria\SentenceLength::class,
        Criteria\SubheadingDistribution::class,
        // Technical.
        Criteria\SchemaJsonldValid::class,
        Criteria\CanonicalSelfReferential::class,
        Criteria\RobotsNotNoindex::class,
        Criteria\HreflangValidOrAbsent::class,
        Criteria\OgImagePresent::class,
        Criteria\TwitterCardPresent::class,
        Criteria\SingleH1::class,
        Criteria\HeadingHierarchy::class,
        // Media.
        Criteria\ImageWeightUnderThreshold::class,
        Criteria\AllImagesHaveAlt::class,
        Criteria\FeaturedImageSet::class,
        // Links.
        Criteria\NoBrokenInternalLinks::class,
        Criteria\NotOrphaned::class,
    );

    /**
     * Score calculator.
     *
     * @var ScoreCalculator
     */
    private ScoreCalculator $scorer;

    /**
     * Constructor.
     *
     * @since 1.0.0
     */
    public function __construct() {
        $this->scorer = new ScoreCalculator();
    }

    /**
     * Run a quick audit for a single post and return the result array.
     *
     * @since 1.0.0 Documented $meta_overrides, which is forwarded to AuditContext.
     *
     * @param int                  $post_id        Post ID to audit.
     * @param array<string, mixed> $meta_overrides Optional. Meta values that
     *                                             stand in for missing per-post
     *                                             meta during scoring. Passed
     *                                             straight to AuditContext.
     *
     * @return array{error?: string, score?: int, criteria?: array, audited_at?: int, engine_version?: string, score_breakdown?: array} Audit result or error.
     */
    public function run_quick_audit( int $post_id, array $meta_overrides = array() ): array {
        $post = get_post( $post_id );
        if ( ! $post instanceof WP_Post ) {
            return array( 'error' => 'Post not found' );
        }

        $context = new AuditContext( $post, $meta_overrides );
        $results = array();
        foreach ( $this->resolve_criteria() as $criterion ) {
            $results[] = $criterion->evaluate( $post, $context );
        }

        $by_section = array();
        foreach ( $results as $result ) {
            $by_section[ $result->section ][] = $result->to_array();
        }

        $score     = $this->scorer->calculate( $results );
        $breakdown = $this->scorer->breakdown( $results );

        return array(
            'score'           => $score,
            'criteria'        => $by_section,
            'audited_at'      => time(),
            'engine_version'  => self::ENGINE_VERSION,
            'score_breakdown' => $breakdown,
        );
    }

    /**
     * Resolve the active criteria, allowing third-party additions/removals via filter.
     *
     * @since 1.0.0
     *
     * @return CriterionInterface[] Instantiated criterion objects.
     */
    private function resolve_criteria(): array {
        /**
         * Filter the list of audit criterion class names.
         *
         * Add or remove fully-qualified class names of CriterionInterface
         * implementations. Each class must have a no-argument constructor.
         *
         * @since 1.0.0
         *
         * @param string[] $classes Default list of criterion class names.
         */
        $classes = (array) apply_filters( 'statute_seo_audit_criteria', self::DEFAULT_CRITERIA );

        $instances = array();
        foreach ( $classes as $class ) {
            if ( is_string( $class ) && class_exists( $class ) ) {
                $instance = new $class();
                if ( $instance instanceof CriterionInterface ) {
                    $instances[] = $instance;
                }
            }
        }
        return $instances;
    }
}
