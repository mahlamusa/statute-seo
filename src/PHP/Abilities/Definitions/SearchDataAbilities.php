<?php
/**
 * The search data abilities: Search Console and rank tracking.
 *
 * @package StatuteSeo\Abilities\Definitions
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\Definitions;

use StatuteSeo\Abilities\AbilityDefinition;
use StatuteSeo\Abilities\AbilityProvider;
use StatuteSeo\Abilities\SearchData\RankCheckEstimate;
use StatuteSeo\Abilities\SearchData\RankTrackingAbilityService;
use StatuteSeo\Abilities\SearchData\SearchConsoleReport;
use StatuteSeo\Abilities\Support\CloudRequirement;
use StatuteSeo\Abilities\Support\JobRegistry;
use StatuteSeo\Cloud\CloudContext;
use StatuteSeo\Cloud\RankingsClient;
use StatuteSeo\Jobs\GscSyncJob;
use StatuteSeo\Plugin;
use StatuteSeo\Services\DrawerAccess;
use StatuteSeo\Services\GscService;
use StatuteSeo\Services\RankTracking\KeywordAccess;
use StatuteSeo\Services\RankTracking\RankTrackingService;
use StatuteSeo\Services\RankTracking\RankTrackingStore;
use StatuteSeo\Services\SearchConsoleAccess;

defined( 'ABSPATH' ) || exit;

/**
 * Describes `statute-seo/get-search-performance`,
 * `statute-seo/get-index-coverage`, `statute-seo/get-rankings` and
 * `statute-seo/track-keywords`.
 *
 * Permissions are those of the matching REST routes: the Search Console
 * reads need the Settings capability or manage_options
 * ({@see SearchConsoleAccess}); rank tracking needs the Content Optimizer
 * capability or manage_options, and adding keywords for a post also needs
 * `edit_post` on it ({@see KeywordAccess::can_add()}). No module gates them.
 * Each needs the site connected to Statute Cloud. Tracking keywords spends
 * credits on the daily rank checks, so it needs `max_credits` and is
 * refused, with nothing added, when the 30-day estimate
 * ({@see RankCheckEstimate}) is over the budget, the site ceiling or the
 * balance, or when the keywords would go over the plan's keyword limit.
 *
 * The services are built on the first call, so listing the abilities builds
 * nothing.
 *
 * @since 1.0.0
 */
class SearchDataAbilities implements AbilityProvider {

    /**
     * Most keywords one track call names.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_KEYWORDS = 100;

    /**
     * Search Console reports, or null until the first call builds them.
     *
     * @since 1.0.0
     *
     * @var SearchConsoleReport|null
     */
    private ?SearchConsoleReport $search_console;

    /**
     * Rank tracking, or null until the first call builds it.
     *
     * @since 1.0.0
     *
     * @var RankTrackingAbilityService|null
     */
    private ?RankTrackingAbilityService $rankings;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param SearchConsoleReport|null        $search_console Search Console reports; built on the first call when null.
     * @param RankTrackingAbilityService|null $rankings       Rank tracking; built on the first call when null.
     */
    public function __construct( ?SearchConsoleReport $search_console = null, ?RankTrackingAbilityService $rankings = null ) {
        $this->search_console = $search_console;
        $this->rankings       = $rankings;
    }

    /**
     * The abilities.
     *
     * @since 1.0.0
     *
     * @param JobRegistry $jobs Job registry (unused: these abilities start no job).
     *
     * @return AbilityDefinition[] Definitions.
     */
    public function definitions( JobRegistry $jobs ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Provider signature.
        return array(
            $this->search_performance(),
            $this->index_coverage(),
            $this->get_rankings(),
            $this->track_keywords(),
        );
    }

    /**
     * `get-search-performance`.
     *
     * @since 1.0.0
     *
     * @return AbilityDefinition Definition.
     */
    private function search_performance(): AbilityDefinition {
        $number = array( 'type' => 'number' );

        return new AbilityDefinition(
            'statute-seo/get-search-performance',
            __( 'Get Search Console performance', 'statute-seo' ),
            __( 'Reads Google Search Console clicks, impressions, CTR (0 to 1) and average position for the last 7, 28, 90 or 180 days up to today, grouped by search query, page or date, or as site totals (one row without keys). Rows come in Google\'s order, most clicks first for queries and pages, and the data is cached for a few hours, as on the Search Console page. Fails with not_connected and a connect URL while the site is not connected to Statute Cloud, or while Search Console is not connected or has no property chosen for the site.', 'statute-seo' ),
            array(
                'type'       => 'object',
                'properties' => array(
                    'days'      => array(
                        'type'        => 'integer',
                        'enum'        => GscSyncJob::PRESET_DAYS,
                        'default'     => 28,
                        'description' => __( 'Days back from today: 7, 28, 90 or 180. Defaults to 28.', 'statute-seo' ),
                    ),
                    'dimension' => array(
                        'type'        => 'string',
                        'enum'        => SearchConsoleReport::DIMENSIONS,
                        'default'     => 'query',
                        'description' => __( 'Group rows by query, page or date, or totals for one row with the site totals. Defaults to query.', 'statute-seo' ),
                    ),
                    'row_limit' => array(
                        'type'        => 'integer',
                        'minimum'     => 1,
                        'maximum'     => SearchConsoleReport::MAX_ROWS,
                        'default'     => 10,
                        'description' => __( 'Most rows to return, 1 to 100. Defaults to 10.', 'statute-seo' ),
                    ),
                ),
            ),
            array(
                'type'       => 'object',
                'required'   => array( 'start_date', 'end_date', 'dimension', 'rows' ),
                'properties' => array(
                    'start_date' => array( 'type' => 'string' ),
                    'end_date'   => array( 'type' => 'string' ),
                    'dimension'  => array(
                        'type' => 'string',
                        'enum' => SearchConsoleReport::DIMENSIONS,
                    ),
                    'rows'       => array(
                        'type'  => 'array',
                        'items' => array(
                            'type'       => 'object',
                            'required'   => array( 'keys', 'clicks', 'impressions', 'ctr', 'position' ),
                            'properties' => array(
                                'keys'        => array(
                                    'type'        => 'array',
                                    'items'       => array( 'type' => 'string' ),
                                    'description' => __( 'The query, page URL or date of the row; empty for totals.', 'statute-seo' ),
                                ),
                                'clicks'      => $number,
                                'impressions' => $number,
                                'ctr'         => $number,
                                'position'    => $number,
                            ),
                        ),
                    ),
                ),
            ),
            AbilityDefinition::READ,
            array( SearchConsoleAccess::class, 'can_read' ),
            function ( array $input ) {
                return $this->search_console()->performance( $input );
            }
        );
    }

    /**
     * `get-index-coverage`.
     *
     * @since 1.0.0
     *
     * @return AbilityDefinition Definition.
     */
    private function index_coverage(): AbilityDefinition {
        $count  = array( 'type' => 'integer' );
        $string = array( 'type' => array( 'string', 'null' ) );

        return new AbilityDefinition(
            'statute-seo/get-index-coverage',
            __( 'Get Search Console index coverage', 'statute-seo' ),
            __( 'Reads the Google Search Console index coverage of a sample of the site\'s URLs, refreshed daily: how many are indexed, have errors, have warnings or are excluded, and the URLs with errors. Fails with not_connected and a connect URL while the site is not connected to Statute Cloud, or while Search Console is not connected or has no property chosen for the site.', 'statute-seo' ),
            array(
                'type'       => 'object',
                'properties' => array(),
            ),
            array(
                'type'       => 'object',
                'required'   => array( 'indexed', 'error', 'warning', 'excluded', 'errors' ),
                'properties' => array(
                    'indexed'  => $count,
                    'error'    => $count,
                    'warning'  => $count,
                    'excluded' => $count,
                    'errors'   => array(
                        'type'  => 'array',
                        'items' => array(
                            'type'       => 'object',
                            'required'   => array( 'url', 'error_type', 'reason', 'last_crawl' ),
                            'properties' => array(
                                'url'        => array( 'type' => 'string' ),
                                'error_type' => $string,
                                'reason'     => $string,
                                'last_crawl' => $string,
                            ),
                        ),
                    ),
                ),
            ),
            AbilityDefinition::READ,
            array( SearchConsoleAccess::class, 'can_read' ),
            function () {
                return $this->search_console()->coverage();
            }
        );
    }

    /**
     * `get-rankings`.
     *
     * @since 1.0.0
     *
     * @return AbilityDefinition Definition.
     */
    private function get_rankings(): AbilityDefinition {
        $position = array( 'type' => array( 'integer', 'null' ) );

        return new AbilityDefinition(
            'statute-seo/get-rankings',
            __( 'Get keyword rankings', 'statute-seo' ),
            __( 'Lists the keywords Statute SEO tracks in Google for this site, with the current and previous position, the change (delta, positive when the keyword moved up), the ranking URL and the daily history, as in the rank tracking panel. Like that panel, each call refreshes the plugin\'s local copy of the tracked-keyword list from Statute Cloud first. Positions come from a daily check, so a new keyword has none yet. data_available is true once the check has answered for any keyword: a current position or any history entry, and a history entry can have a null position for a day the keyword did not rank, so data_available can be true while every current_position is null. count is the number of keywords tracked on this site. When Statute Cloud cannot send positions, the keywords still come back with cloud_error. tracking reports whether the daily check runs: active, limited or paused when the credit balance runs low. Fails with not_connected and the connect URL while the site is not connected to Statute Cloud.', 'statute-seo' ),
            array(
                'type'       => 'object',
                'properties' => array(
                    'days' => array(
                        'type'        => 'integer',
                        'enum'        => RankTrackingService::RANGES,
                        'default'     => RankTrackingService::RANGES[0],
                        'description' => __( 'Days of history: 30 or 90. Defaults to 30.', 'statute-seo' ),
                    ),
                ),
            ),
            array(
                'type'       => 'object',
                'required'   => array( 'keywords', 'count', 'data_available', 'cloud_error', 'tracking', 'locale' ),
                'properties' => array(
                    'keywords'       => array(
                        'type'  => 'array',
                        'items' => array(
                            'type'       => 'object',
                            'required'   => array( 'keyword', 'post_id', 'post_title', 'country', 'language', 'current_position', 'previous_position', 'delta', 'url', 'history', 'can_remove' ),
                            'properties' => array(
                                'keyword'           => array( 'type' => 'string' ),
                                'post_id'           => array(
                                    'type'        => 'integer',
                                    'description' => __( 'The post the keyword was added for, or 0 for none or a post you cannot read.', 'statute-seo' ),
                                ),
                                'post_title'        => array( 'type' => 'string' ),
                                'country'           => array( 'type' => 'string' ),
                                'language'          => array( 'type' => 'string' ),
                                'current_position'  => $position,
                                'previous_position' => $position,
                                'delta'             => $position,
                                'url'               => array( 'type' => 'string' ),
                                'history'           => array(
                                    'type'  => 'array',
                                    'items' => array(
                                        'type'       => 'object',
                                        'required'   => array( 'date', 'position' ),
                                        'properties' => array(
                                            'date'     => array( 'type' => 'string' ),
                                            'position' => $position,
                                        ),
                                    ),
                                ),
                                'can_remove'        => array( 'type' => 'boolean' ),
                            ),
                        ),
                    ),
                    'count'          => array( 'type' => 'integer' ),
                    'data_available' => array( 'type' => 'boolean' ),
                    'cloud_error'    => array( 'type' => array( 'object', 'null' ) ),
                    'tracking'       => array( 'type' => array( 'object', 'null' ) ),
                    'locale'         => array(
                        'type'        => 'object',
                        'required'    => array( 'country', 'language' ),
                        'properties'  => array(
                            'country'  => array( 'type' => 'string' ),
                            'language' => array( 'type' => 'string' ),
                        ),
                        'description' => __( 'The country and language new keywords are checked for.', 'statute-seo' ),
                    ),
                ),
            ),
            AbilityDefinition::READ,
            array( DrawerAccess::class, 'can_optimize' ),
            function ( array $input ) {
                return $this->rankings()->rankings( $input );
            }
        );
    }

    /**
     * `track-keywords`.
     *
     * @since 1.0.0
     *
     * @return AbilityDefinition Definition.
     */
    private function track_keywords(): AbilityDefinition {
        $keywords = array(
            'type'  => 'array',
            'items' => array( 'type' => 'string' ),
        );

        return ( new AbilityDefinition(
            'statute-seo/track-keywords',
            __( 'Track keywords', 'statute-seo' ),
            __( 'Starts tracking the Google position of keywords for this site (up to 100 entries in keywords, and up to 1000 keywords once split), checked daily for the country and language set in the rank tracking panel (see locale in statute-seo/get-rankings). Keywords are stored in lower case; commas and new lines separate keywords, and keywords already tracked are kept as they are at no cost. Adding charges nothing at once: Statute Cloud charges the rank_check price for every started batch of keywords each day. The cost checked against max_credits, the site limit and the balance is a 30-day estimate, the rank_check price for each batch the new keywords fill times 30 days. That estimate must fit the site limit, Max credits per agent call (50 by default), so one call usually pays for far fewer keywords than keywords accepts. For example, at 1 credit for every 10 keywords a day, a batch costs 30 credits and the default covers one batch of 10 new keywords. Run with dry_run first to see the estimate, and split a longer list over several calls; a call over the site limit fails with credit_ceiling_exceeded and adds nothing. The keywords tracked on this site plus the new ones must stay within the keyword limit of the Statute Cloud plan. Give post_id to add the keywords for a post you can edit. Fails with not_connected and the connect URL while the site is not connected to Statute Cloud.', 'statute-seo' ),
            array(
                'type'       => 'object',
                'required'   => array( 'keywords' ),
                'properties' => array(
                    'keywords' => array(
                        'type'        => 'array',
                        'items'       => array(
                            'type'      => 'string',
                            'minLength' => 1,
                            'maxLength' => RankTrackingStore::KEYWORD_MAX_LENGTH,
                        ),
                        'minItems'    => 1,
                        'maxItems'    => self::MAX_KEYWORDS,
                        'description' => __( 'Keywords to track, up to 255 characters each.', 'statute-seo' ),
                    ),
                    'post_id'  => array(
                        'type'        => 'integer',
                        'minimum'     => 0,
                        'default'     => 0,
                        'description' => __( 'ID of the post the keywords are for, or 0 for none. Defaults to 0.', 'statute-seo' ),
                    ),
                ),
            ),
            array(
                'type'       => 'object',
                'required'   => array( 'keywords', 'added', 'count' ),
                'properties' => array(
                    'keywords' => $keywords + array( 'description' => __( 'The keywords of the call, as tracked now.', 'statute-seo' ) ),
                    'added'    => $keywords + array( 'description' => __( 'The keywords that were not tracked before this call.', 'statute-seo' ) ),
                    'count'    => array(
                        'type'        => 'integer',
                        'description' => __( 'Keywords tracked on this site now.', 'statute-seo' ),
                    ),
                ),
            ),
            AbilityDefinition::WRITE,
            static function ( array $input ): bool {
                return DrawerAccess::can_optimize() && KeywordAccess::can_add( (int) ( $input['post_id'] ?? 0 ) );
            },
            function ( array $input ) {
                return $this->rankings()->track( $input );
            }
        ) )
            ->with_guard(
                function ( array $input ) {
                    return $this->rankings()->limit_refusal( $input );
                }
            )
            ->spends_credits( array( RankCheckEstimate::class, 'estimate' ), RankCheckEstimate::ACTION );
    }

    /**
     * The Search Console reports, built on the first call.
     *
     * @since 1.0.0
     *
     * @return SearchConsoleReport Reports.
     */
    private function search_console(): SearchConsoleReport {
        if ( null === $this->search_console ) {
            $this->search_console = new SearchConsoleReport( new GscService( Plugin::get_instance()->get_cloud_api() ), new CloudRequirement( CloudContext::create() ) );
        }

        return $this->search_console;
    }

    /**
     * The rank tracking service, built on the first call.
     *
     * @since 1.0.0
     *
     * @return RankTrackingAbilityService Service.
     */
    private function rankings(): RankTrackingAbilityService {
        if ( null === $this->rankings ) {
            $this->rankings = new RankTrackingAbilityService( new RankingsClient( Plugin::get_instance()->get_cloud_api() ), new CloudRequirement( CloudContext::create() ) );
        }

        return $this->rankings;
    }
}
